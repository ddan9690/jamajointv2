<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetOtpMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Throwable;

class PasswordResetOtpController extends Controller
{
    public const OTP_EXPIRY_MINUTES = 10;
    public const MAX_OTP_ATTEMPTS = 5;
    public const RESEND_COOLDOWN_SECONDS = 60;
    public const MAX_HOURLY_REQUESTS = 5;
    public const RESET_AUTH_MINUTES = 15;

    public function showForgotForm()
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    public function sendOtp(Request $request)
    {
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => 'Please enter your email address.',
            'email.email' => 'Please enter a valid email address.',
        ]);

        $email = $validated['email'];

        if ($rateError = $this->checkSendRateLimit($email)) {
            return back()->withErrors(['email' => $rateError]);
        }

        $result = $this->issueAndSendOtp($email);
        if ($result === false) {
            return back()->withErrors([
                'email' => 'Unable to send verification code right now. Please try again later.',
            ]);
        }

        $this->hitSendRateLimit($email);

        $request->session()->put('password_reset_email', $email);
        $request->session()->put('password_reset_fallback_expires_at', now()->addMinutes(self::OTP_EXPIRY_MINUTES)->toIso8601String());
        $request->session()->forget(['password_reset_auth', 'password_reset_token']);

        return redirect()
            ->route('password.otp.verify.form')
            ->with('status', 'If an account exists for that email address, a 4-digit verification code has been sent.');
    }

    public function showVerifyForm(Request $request)
    {
        $email = (string) $request->session()->get('password_reset_email', '');
        if ($email === '') {
            return redirect()->route('password.request');
        }

        $user = User::where('email', $email)
            ->where('status', 'active')
            ->first(['id', 'password_reset_otp_expires_at', 'password_reset_otp_attempts']);

        $expiresAt = $user?->password_reset_otp_expires_at?->toIso8601String()
            ?? (string) $request->session()->get('password_reset_fallback_expires_at', '');

        $cooldownSeconds = RateLimiter::availableIn($this->cooldownKey($email));

        return Inertia::render('Auth/VerifyOtp', [
            'email' => $this->maskEmail($email),
            'expiresAt' => $expiresAt !== '' ? $expiresAt : null,
            'cooldownSeconds' => max(0, $cooldownSeconds),
            'status' => session('status'),
        ]);
    }

    public function verifyOtp(Request $request)
    {
        $email = (string) $request->session()->get('password_reset_email', '');
        if ($email === '') {
            return redirect()->route('password.request');
        }

        $validated = $request->validate([
            'otp' => ['required', 'string', 'regex:/^\d{4}$/'],
        ], [
            'otp.required' => 'Please enter the 4-digit verification code.',
            'otp.regex' => 'Verification code must be exactly 4 digits.',
        ]);

        $otpInput = $validated['otp'];

        $outcome = DB::transaction(function () use ($email, $otpInput) {
            $user = User::where('email', $email)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $user || ! $user->password_reset_otp || ! $user->password_reset_otp_expires_at) {
                return ['ok' => false, 'message' => 'Invalid verification code. Please try again.'];
            }

            if ((int) $user->password_reset_otp_attempts >= self::MAX_OTP_ATTEMPTS) {
                $user->update([
                    'password_reset_otp' => null,
                    'password_reset_otp_expires_at' => null,
                ]);

                return ['ok' => false, 'message' => 'Maximum verification attempts exceeded. Please request a new verification code.'];
            }

            if ($user->password_reset_otp_expires_at->isPast()) {
                return ['ok' => false, 'message' => 'Your verification code has expired. Please request a new one.'];
            }

            if (! Hash::check($otpInput, $user->password_reset_otp)) {
                $attempts = ((int) $user->password_reset_otp_attempts) + 1;
                $updates = ['password_reset_otp_attempts' => $attempts];

                if ($attempts >= self::MAX_OTP_ATTEMPTS) {
                    $updates['password_reset_otp'] = null;
                    $updates['password_reset_otp_expires_at'] = null;
                }

                $user->update($updates);

                $message = $attempts >= self::MAX_OTP_ATTEMPTS
                    ? 'Maximum verification attempts exceeded. Please request a new verification code.'
                    : 'Invalid verification code. Please try again.';

                return ['ok' => false, 'message' => $message];
            }

            // Valid OTP: mark verified and invalidate OTP hash immediately to prevent replay
            $user->update([
                'password_reset_otp' => null,
                'password_reset_otp_verified_at' => now(),
            ]);

            return ['ok' => true, 'user_id' => $user->id];
        });

        if (! $outcome['ok']) {
            return back()->withErrors(['otp' => $outcome['message']]);
        }

        $rawToken = Str::random(64);
        $request->session()->put('password_reset_auth', [
            'user_id' => $outcome['user_id'],
            'token_hash' => hash('sha256', $rawToken),
            'expires_at' => now()->addMinutes(self::RESET_AUTH_MINUTES)->timestamp,
        ]);
        $request->session()->put('password_reset_token', $rawToken);

        return redirect()->route('password.reset.form');
    }

    public function resendOtp(Request $request)
    {
        $email = (string) $request->session()->get('password_reset_email', '');
        if ($email === '') {
            return redirect()->route('password.request');
        }

        if ($rateError = $this->checkSendRateLimit($email)) {
            return back()->withErrors(['otp' => $rateError]);
        }

        $result = $this->issueAndSendOtp($email);
        if ($result === false) {
            return back()->withErrors([
                'otp' => 'Unable to send verification code right now. Please try again later.',
            ]);
        }

        $this->hitSendRateLimit($email);

        $request->session()->put('password_reset_fallback_expires_at', now()->addMinutes(self::OTP_EXPIRY_MINUTES)->toIso8601String());
        $request->session()->forget(['password_reset_auth', 'password_reset_token']);

        return back()->with('status', 'A new 4-digit verification code has been sent to your email.');
    }

    public function showResetForm(Request $request)
    {
        $authorizedUser = $this->resolveAuthorizedResetUser($request);
        if (! $authorizedUser) {
            return redirect()->route('password.request')->withErrors([
                'email' => 'Please verify your 4-digit code before resetting your password.',
            ]);
        }

        return Inertia::render('Auth/ResetPassword', [
            'email' => $this->maskEmail($authorizedUser->email),
        ]);
    }

    public function resetPassword(Request $request)
    {
        $authorizedUser = $this->resolveAuthorizedResetUser($request);
        if (! $authorizedUser) {
            return redirect()->route('password.request')->withErrors([
                'email' => 'Your password reset session has expired. Please request a new code.',
            ]);
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ], [
            'password.required' => 'Please enter a new password.',
            'password.confirmed' => 'The password confirmation does not match.',
        ]);

        $resetSucceeded = DB::transaction(function () use ($authorizedUser, $validated) {
            $user = User::whereKey($authorizedUser->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $user || ! $user->password_reset_otp_verified_at) {
                return false;
            }

            if ($user->password_reset_otp_verified_at->copy()->addMinutes(self::RESET_AUTH_MINUTES)->isPast()) {
                return false;
            }

            $user->update([
                'password' => Hash::make($validated['password']),
                'password_reset_otp' => null,
                'password_reset_otp_expires_at' => null,
                'password_reset_otp_attempts' => 0,
                'password_reset_otp_verified_at' => null,
            ]);

            return true;
        });

        if (! $resetSucceeded) {
            $request->session()->forget([
                'password_reset_email',
                'password_reset_fallback_expires_at',
                'password_reset_auth',
                'password_reset_token',
            ]);

            return redirect()->route('password.request')->withErrors([
                'email' => 'Your password reset authorization has expired. Please request a new code.',
            ]);
        }

        $request->session()->forget([
            'password_reset_email',
            'password_reset_fallback_expires_at',
            'password_reset_auth',
            'password_reset_token',
        ]);

        return redirect()
            ->route('login')
            ->with('status', 'Your password has been reset successfully. You can now log in with your new password.');
    }

    private function issueAndSendOtp(string $email): bool
    {
        $user = User::where('email', $email)
            ->where('status', 'active')
            ->first();

        if (! $user) {
            // Do not reveal account existence
            return true;
        }

        $otp = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(self::OTP_EXPIRY_MINUTES);

        $user->update([
            'password_reset_otp' => Hash::make($otp),
            'password_reset_otp_expires_at' => $expiresAt,
            'password_reset_otp_attempts' => 0,
            'password_reset_otp_verified_at' => null,
        ]);

        try {
            Mail::to($user->email)->send(new PasswordResetOtpMail(
                userName: $user->name,
                otp: $otp,
                expiresInMinutes: self::OTP_EXPIRY_MINUTES,
            ));

            return true;
        } catch (Throwable $e) {
            // Never leave an active OTP in DB if delivery failed; never log the OTP value.
            $user->update([
                'password_reset_otp' => null,
                'password_reset_otp_expires_at' => null,
                'password_reset_otp_attempts' => 0,
                'password_reset_otp_verified_at' => null,
            ]);

            Log::error('Password reset OTP email delivery failed.', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function resolveAuthorizedResetUser(Request $request): ?User
    {
        $auth = $request->session()->get('password_reset_auth');
        $rawToken = (string) $request->session()->get('password_reset_token', '');
        $email = (string) $request->session()->get('password_reset_email', '');

        if (! is_array($auth) || $rawToken === '' || $email === '') {
            return null;
        }

        $expectedHash = (string) ($auth['token_hash'] ?? '');
        $expiresAt = (int) ($auth['expires_at'] ?? 0);
        $userId = (int) ($auth['user_id'] ?? 0);

        if ($userId <= 0 || $expectedHash === '' || $expiresAt < now()->timestamp) {
            return null;
        }

        if (! hash_equals($expectedHash, hash('sha256', $rawToken))) {
            return null;
        }

        $user = User::whereKey($userId)
            ->where('email', $email)
            ->where('status', 'active')
            ->first();

        if (! $user || ! $user->password_reset_otp_verified_at) {
            return null;
        }

        if ($user->password_reset_otp_verified_at->copy()->addMinutes(self::RESET_AUTH_MINUTES)->isPast()) {
            return null;
        }

        return $user;
    }

    private function checkSendRateLimit(string $email): ?string
    {
        $cooldownKey = $this->cooldownKey($email);
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);
            return "Please wait {$seconds} seconds before requesting another verification code.";
        }

        $hourlyKey = $this->hourlyKey($email);
        if (RateLimiter::tooManyAttempts($hourlyKey, self::MAX_HOURLY_REQUESTS)) {
            return 'Too many verification code requests. Please try again later.';
        }

        return null;
    }

    private function hitSendRateLimit(string $email): void
    {
        RateLimiter::hit($this->cooldownKey($email), self::RESEND_COOLDOWN_SECONDS);
        RateLimiter::hit($this->hourlyKey($email), 3600);
    }

    private function cooldownKey(string $email): string
    {
        return 'pwd_otp_cooldown:' . sha1($email);
    }

    private function hourlyKey(string $email): string
    {
        return 'pwd_otp_hourly:' . sha1($email);
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return $email;
        }

        [$local, $domain] = $parts;
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));
        $stars = str_repeat('*', max(2, mb_strlen($local) - mb_strlen($visible)));

        return "{$visible}{$stars}@{$domain}";
    }
}
