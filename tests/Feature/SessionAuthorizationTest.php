<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_guard_does_not_grant_administrative_privileges(): void
    {
        foreach ([0, 1, 10, 20, 99, 101] as $role) {
            $user = User::factory()->create(['admin' => $role, 'password' => 'set']);
            $this->app['auth']->forgetGuards();
            $this->actingAs($user, 'web')->postJson('/api/admin/invites', [])
                ->assertStatus($role === 99 ? 200 : 403);
            $this->assertFalse($user->managesForum(1));
            foreach (['forum_admin' => [1, 10, 20, 99], 'admin' => [10, 20, 99], 'senior_admin' => [20, 99], 'super_admin' => [99]] as $ability => $roles) {
                $this->assertSame(in_array($role, $roles), $user->allowsAdmin($ability));
            }
        }
    }

    public function test_restricted_pat_and_downgrade_limit_current_permissions(): void
    {
        $user = User::factory()->admin()->create();
        $user->withAccessToken($user->createToken('restricted', ['forum_admin'])->accessToken);
        $this->assertFalse($user->allowsAdmin('admin'));
        $user->withAccessToken($user->createToken('old')->accessToken);
        $user->admin = 0;
        $this->assertFalse($user->allowsAdmin('super_admin'));
        $user->admin = 99;
        $user->password = null;
        $this->assertFalse($user->allowsAdmin('super_admin'));
        foreach (['login', 'mobile/login'] as $url) {
            $user->save();
            $this->browser()->postJson('/api/'.$url, ['binggan' => $user->binggan, 'installation_id' => 'test', 'app_version' => 'test', 'device_name' => 'test'])->assertJsonMissing(['code' => 200]);
        }
    }
}
