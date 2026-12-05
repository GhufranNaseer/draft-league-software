<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ModeratorRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_moderator_role_exists_and_admin_can_assign_it_from_user_management(): void
    {
        $this->assertNotNull(Role::where('name', 'moderator')->first());

        $admin = User::factory()->create([
            'email' => 'admin-moderator-role@example.com',
            'is_admin' => true,
        ]);
        $admin->assignRole('admin');

        $usersPage = $this->actingAs($admin)->get(route('admin.users'));
        $usersPage->assertStatus(200);
        $usersPage->assertSee('id="nav-moderator-tab"', false);
        $usersPage->assertSee('value="moderator"', false);

        $createResponse = $this->actingAs($admin)->post(route('admin.user.create'), [
            'name' => 'Draft Moderator',
            'email' => 'moderator@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'roles' => ['moderator'],
        ]);

        $createResponse->assertRedirect();
        $createdUser = User::where('email', 'moderator@example.com')->first();
        $this->assertNotNull($createdUser);
        $this->assertTrue($createdUser->hasRole('moderator'));
        $this->assertFalse($createdUser->is_admin);
        $this->assertFalse($createdUser->isAdmin());
        $this->assertTrue($createdUser->canViewModeratorScreen());
    }

    public function test_moderator_role_user_redirects_to_moderator_screen_and_sees_only_that_portal(): void
    {
        $password = 'Secret123!';
        $moderator = User::factory()->create([
            'name' => 'Live Moderator',
            'email' => 'live-moderator@example.com',
            'password' => Hash::make($password),
            'is_admin' => false,
        ]);
        $moderator->assignRole('moderator');

        $loginResponse = $this->post(route('login.post'), [
            'email' => $moderator->email,
            'password' => $password,
        ]);

        $loginResponse->assertRedirect(route('admin.moderator-screen'));

        $screen = $this->actingAs($moderator)->get(route('admin.moderator-screen'));
        $screen->assertOk();
        $screen->assertSee('MODERATOR SCREEN', false);
        $screen->assertSee('Logout');
        $screen->assertDontSee('Admin Panel', false);

        $state = $this->actingAs($moderator)->getJson(route('admin.moderator-screen.state'));
        $state->assertOk();
    }

    public function test_moderator_role_user_is_blocked_from_every_other_area(): void
    {
        $moderator = User::factory()->create([
            'email' => 'moderator-only@example.com',
            'is_admin' => false,
        ]);
        $moderator->assignRole('moderator');

        $this->actingAs($moderator)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($moderator)->get(route('admin.participants'))->assertForbidden();
        $this->actingAs($moderator)->get(route('admin.teams'))->assertForbidden();
        $this->actingAs($moderator)->get(route('admin.categories'))->assertForbidden();
        $this->actingAs($moderator)->get(route('admin.users'))->assertForbidden();
        $this->actingAs($moderator)->get(route('admin.settings'))->assertForbidden();
        $this->actingAs($moderator)->get(route('admin.drafting-screen'))->assertForbidden();
        $this->actingAs($moderator)->get(route('activities.index'))->assertForbidden();
        $this->actingAs($moderator)->get(route('team.dashboard'))->assertForbidden();
        $this->actingAs($moderator)->get(route('player.profile'))->assertForbidden();
    }
}
