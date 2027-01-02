<?php

namespace Tests\Feature;

use App\Models\County;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LiveUserActivityTest extends TestCase
{
    use RefreshDatabase;

    private County $county;
    private School $school;
    private User $superAdmin;
    private User $activeTeacher;
    private User $staleTeacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->county = County::forceCreate(['name' => 'Kisii']);
        $this->school = School::create([
            'county_id' => $this->county->id,
            'name' => 'Alpha High',
            'slug' => 'alpha-high',
            'type' => 'mixed',
        ]);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'county_id' => $this->county->id,
            'school_id' => $this->school->id,
            'phone' => '254700000001',
            'email' => 'super-live@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
            'last_active_at' => now(),
            'last_login_at' => now()->subMinutes(5),
        ]);

        $this->activeTeacher = User::create([
            'name' => 'Active Teacher',
            'county_id' => $this->county->id,
            'school_id' => $this->school->id,
            'phone' => '254700000002',
            'email' => 'active-teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
            'last_active_at' => now()->subSeconds(30),
            'last_login_at' => now()->subHours(2),
        ]);

        $this->staleTeacher = User::create([
            'name' => 'Stale Teacher',
            'county_id' => $this->county->id,
            'school_id' => $this->school->id,
            'phone' => '254700000003',
            'email' => 'stale-teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
            'last_active_at' => now()->subMinutes(10),
            'last_login_at' => now()->subDays(1),
        ]);
    }

    public function test_non_super_admin_cannot_access_online_list(): void
    {
        $this->actingAs($this->activeTeacher)
            ->getJson('/dashboard/online-list')
            ->assertForbidden();
    }

    public function test_super_admin_sees_only_live_users_with_accurate_fields(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/dashboard/online-list');

        $response->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonCount(2, 'users');

        $users = collect($response->json('users'))->keyBy('id');

        $this->assertTrue($users->has($this->superAdmin->id));
        $this->assertTrue($users->has($this->activeTeacher->id));
        $this->assertFalse($users->has($this->staleTeacher->id));

        $this->assertTrue($users[$this->superAdmin->id]['is_self']);
        $this->assertSame('Alpha High', $users[$this->activeTeacher->id]['school']);
        $this->assertSame('teacher', $users[$this->activeTeacher->id]['role']);
    }

    public function test_heartbeat_updates_last_active_at_and_logout_clears_it(): void
    {
        $this->staleTeacher->forceFill(['last_active_at' => now()->subMinutes(10)])->saveQuietly();

        $this->actingAs($this->staleTeacher)
            ->post('/dashboard/heartbeat')
            ->assertNoContent();

        $this->staleTeacher->refresh();
        $this->assertTrue($this->staleTeacher->last_active_at->gte(now()->subSeconds(10)));

        $this->actingAs($this->staleTeacher)
            ->post('/logout')
            ->assertRedirect('/login');

        $this->staleTeacher->refresh();
        $this->assertNull($this->staleTeacher->last_active_at);
    }

    public function test_users_index_displays_accurate_online_and_engagement_status(): void
    {
        $this->actingAs($this->superAdmin)
            ->get('/users?sort=last_active_at&direction=desc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Users/Index')
                ->has('users.data', 3)
                ->where('users.data.0.is_online', true)
                ->where('users.data.0.last_active_human', 'Online')
                ->where('users.data.2.id', $this->staleTeacher->id)
                ->where('users.data.2.is_online', false)
            );
    }
}
