<?php

namespace Tests\Feature;

use App\Mail\PasswordResetOtpMail;
use App\Models\County;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthEmailOtpTest extends TestCase
{
    use RefreshDatabase;

    private User $activeUser;
    private User $inactiveUser;

    protected function setUp(): void
    {
        parent::setUp();

        $county = County::forceCreate(['name' => 'Nairobi']);
        $school = School::create(['county_id' => $county->id, 'name' => 'Demo High', 'slug' => 'demo-high', 'type' => 'mixed']);

        $this->activeUser = User::create([
            'name' => 'Jane Doe',
            'county_id' => $county->id,
            'school_id' => $school->id,
            'phone' => '254712345678',
            'email' => 'jane@example.com',
            'password' => 'OldPassword123',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->inactiveUser = User::create([
            'name' => 'Inactive User',
            'county_id' => $county->id,
            'school_id' => $school->id,
            'phone' => '254799999999',
            'email' => 'inactive@example.com',
            'password' => 'SecretPass123',
            'role' => 'teacher',
            'status' => 'inactive',
        ]);
    }

    public function test_users_table_has_otp_columns_and_user_model_hides_otp_hash(): void
    {
        $this->assertTrue(Schema::hasColumns('users', [
            'password_reset_otp',
            'password_reset_otp_expires_at',
            'password_reset_otp_attempts',
            'password_reset_otp_verified_at',
        ]));

        $this->activeUser->update([
            'password_reset_otp' => Hash::make('0421'),
            'password_reset_otp_expires_at' => now()->addMinutes(10),
        ]);

        $serialized = $this->activeUser->fresh()->toArray();
        $this->assertArrayNotHasKey('password_reset_otp', $serialized);
        $this->assertArrayNotHasKey('password', $serialized);
        $this->assertSame(0, $this->activeUser->fresh()->password_reset_otp_attempts);
    }

    public function test_login_uses_email_and_password_with_uniform_error_message(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));

        // Empty fields validation
        $this->post('/login', [])->assertSessionHasErrors(['email', 'password']);

        // Invalid email format
        $this->post('/login', ['email' => 'not-an-email', 'password' => 'OldPassword123'])
            ->assertSessionHasErrors(['email']);

        // Non-existent email -> generic message
        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'OldPassword123'])
            ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
        $this->assertGuest();

        // Wrong password -> exact same generic message
        $this->post('/login', ['email' => 'jane@example.com', 'password' => 'WrongPassword'])
            ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
        $this->assertGuest();

        // Inactive account -> exact same generic message
        $this->post('/login', ['email' => 'inactive@example.com', 'password' => 'SecretPass123'])
            ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
        $this->assertGuest();

        // Valid login (mixed case & whitespace trimmed)
        $this->post('/login', ['email' => '  JANE@Example.com ', 'password' => 'OldPassword123', 'remember' => true])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($this->activeUser);
    }

    public function test_forgot_password_sends_4_digit_hashed_otp_with_10_minute_expiry_and_generic_response(): void
    {
        Mail::fake();

        // Unknown email still gets generic response & no mail sent
        $unknown = $this->post('/forgot-password', ['email' => 'unknown@example.com']);
        $unknown->assertRedirect('/verify-otp')->assertSessionHas('status');
        Mail::assertNothingSent();

        // Active user gets 4-digit OTP email
        $res = $this->post('/forgot-password', ['email' => 'jane@example.com']);
        $res->assertRedirect('/verify-otp')->assertSessionHas('status');

        $capturedOtp = null;
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$capturedOtp) {
            $capturedOtp = $mail->otp;
            $rendered = $mail->render();

            $this->assertSame('Password Reset Verification Code', $mail->envelope()->subject);
            $this->assertMatchesRegularExpression('/^\d{4}$/', $mail->otp);
            $this->assertSame(10, $mail->expiresInMinutes);
            $this->assertStringContainsString($mail->otp, $rendered);
            $this->assertStringContainsString('10 minutes', $rendered);
            $this->assertStringContainsString('user-select: all', $rendered);

            return $mail->hasTo('jane@example.com');
        });

        $user = $this->activeUser->fresh();
        $this->assertNotNull($user->password_reset_otp);
        $this->assertNotSame($capturedOtp, $user->password_reset_otp);
        $this->assertTrue(Hash::check($capturedOtp, $user->password_reset_otp));
        $this->assertSame(0, $user->password_reset_otp_attempts);
        $this->assertNull($user->password_reset_otp_verified_at);

        $diffSeconds = abs(now()->addMinutes(10)->diffInSeconds($user->password_reset_otp_expires_at, false));
        $this->assertLessThanOrEqual(5, $diffSeconds);
    }

    public function test_mail_failure_clears_otp_and_returns_safe_error(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP connection refused'));

        $res = $this->post('/forgot-password', ['email' => 'jane@example.com']);
        $res->assertSessionHasErrors(['email']);
        $this->assertStringNotContainsString('SMTP', session('errors')->first('email'));

        $user = $this->activeUser->fresh();
        $this->assertNull($user->password_reset_otp);
        $this->assertNull($user->password_reset_otp_expires_at);
    }

    public function test_otp_verification_attempts_limit_expiry_resend_and_full_password_reset(): void
    {
        Mail::fake();

        // Cannot visit /reset-password without verifying OTP
        $this->get('/reset-password')->assertRedirect('/forgot-password');
        $this->post('/reset-password', ['password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])
            ->assertRedirect('/forgot-password');

        // Request OTP
        $this->post('/forgot-password', ['email' => 'jane@example.com'])->assertRedirect('/verify-otp');

        $firstOtp = null;
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$firstOtp) {
            $firstOtp = $mail->otp;
            return true;
        });

        // 5 incorrect attempts invalidate the OTP
        $wrongOtp = $firstOtp === '0000' ? '9999' : '0000';
        for ($i = 1; $i <= 4; $i++) {
            $this->post('/verify-otp', ['otp' => $wrongOtp])
                ->assertSessionHasErrors(['otp' => 'Invalid verification code. Please try again.']);
            $this->assertSame($i, $this->activeUser->fresh()->password_reset_otp_attempts);
        }

        // 5th wrong attempt invalidates OTP
        $this->post('/verify-otp', ['otp' => $wrongOtp])
            ->assertSessionHasErrors(['otp' => 'Maximum verification attempts exceeded. Please request a new verification code.']);
        $this->assertNull($this->activeUser->fresh()->password_reset_otp);

        // Even the real firstOtp now fails (invalidated)
        $this->post('/verify-otp', ['otp' => $firstOtp])->assertSessionHasErrors(['otp']);

        // Resend before 60s cooldown is blocked
        $this->post('/resend-otp')->assertSessionHasErrors(['otp']);

        // Advance past 60s cooldown & resend
        $this->travel(61)->seconds();
        $this->post('/resend-otp')->assertSessionHas('status');

        $secondOtp = null;
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$secondOtp) {
            $secondOtp = $mail->otp;
            return true;
        });

        $this->assertSame(0, $this->activeUser->fresh()->password_reset_otp_attempts);

        // Expired OTP is rejected
        $this->activeUser->update(['password_reset_otp_expires_at' => now()->subSecond()]);
        $this->post('/verify-otp', ['otp' => $secondOtp])
            ->assertSessionHasErrors(['otp' => 'Your verification code has expired. Please request a new one.']);

        // Restore valid expiry and verify with leading-zero-safe exact OTP
        $this->activeUser->update([
            'password_reset_otp' => Hash::make('0042'),
            'password_reset_otp_expires_at' => now()->addMinutes(10),
            'password_reset_otp_attempts' => 0,
        ]);

        $this->post('/verify-otp', ['otp' => '0042'])->assertRedirect('/reset-password');
        $this->assertNotNull($this->activeUser->fresh()->password_reset_otp_verified_at);
        $this->assertNull($this->activeUser->fresh()->password_reset_otp);

        // Replay of used OTP fails
        $this->post('/verify-otp', ['otp' => '0042'])->assertSessionHasErrors(['otp']);

        // Weak password & mismatch rejected
        $this->post('/reset-password', ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors(['password']);
        $this->post('/reset-password', ['password' => 'NewPassword123', 'password_confirmation' => 'Mismatch123'])
            ->assertSessionHasErrors(['password']);

        // Successful reset
        $this->post('/reset-password', ['password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Your password has been reset successfully. You can now log in with your new password.');

        $fresh = $this->activeUser->fresh();
        $this->assertNull($fresh->password_reset_otp);
        $this->assertNull($fresh->password_reset_otp_expires_at);
        $this->assertSame(0, $fresh->password_reset_otp_attempts);
        $this->assertNull($fresh->password_reset_otp_verified_at);

        // Cannot reuse reset page after password changed
        $this->get('/reset-password')->assertRedirect('/forgot-password');

        // Old password fails, new password succeeds
        $this->post('/login', ['email' => 'jane@example.com', 'password' => 'OldPassword123'])
            ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
        $this->post('/login', ['email' => 'jane@example.com', 'password' => 'NewPassword123'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($this->activeUser);
    }

    public function test_hourly_otp_request_rate_limit_is_enforced(): void
    {
        Mail::fake();
        $email = 'ratelimit@example.com';
        RateLimiter::clear('pwd_otp_cooldown:' . sha1($email));
        RateLimiter::clear('pwd_otp_hourly:' . sha1($email));

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/forgot-password', ['email' => $email])->assertRedirect('/verify-otp');
            $this->travel(61)->seconds();
        }

        // 6th request within 60 minutes is blocked
        $this->post('/forgot-password', ['email' => $email])
            ->assertSessionHasErrors(['email' => 'Too many verification code requests. Please try again later.']);
    }
}
