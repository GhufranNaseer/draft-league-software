<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Participant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ParticipantRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_participant_role_exists_and_admin_can_assign_it_from_user_management(): void
    {
        $this->assertNotNull(Role::where('name', 'participant')->first());

        $admin = User::factory()->create([
            'email' => 'admin-role-check@example.com',
            'is_admin' => true,
        ]);
        $admin->assignRole('admin');

        $usersPage = $this->actingAs($admin)->get(route('admin.users'));
        $usersPage->assertStatus(200);
        $usersPage->assertSee('id="nav-participant-tab"', false);
        $usersPage->assertSee('value="participant"', false);

        $createResponse = $this->actingAs($admin)->post(route('admin.user.create'), [
            'name' => 'Participant Manager',
            'email' => 'pm@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'roles' => ['participant'],
        ]);

        $createResponse->assertRedirect();
        $createdUser = User::where('email', 'pm@example.com')->first();
        $this->assertNotNull($createdUser);
        $this->assertTrue($createdUser->hasRole('participant'));
        $this->assertFalse($createdUser->is_admin);
        $this->assertFalse($createdUser->isAdmin());
        $this->assertTrue($createdUser->canManageParticipants());
    }

    public function test_participant_role_user_redirects_to_participants_and_sees_only_participants_navbar(): void
    {
        $password = 'Secret123!';
        $participantManager = User::factory()->create([
            'name' => 'Participant Coordinator',
            'email' => 'coordinator@example.com',
            'password' => Hash::make($password),
            'is_admin' => false,
        ]);
        $participantManager->assignRole('participant');

        $loginResponse = $this->post(route('login.post'), [
            'email' => $participantManager->email,
            'password' => $password,
        ]);

        $loginResponse->assertRedirect(route('admin.participants'));

        $participantsPage = $this->actingAs($participantManager)->get(route('admin.participants'));
        $participantsPage->assertStatus(200);
        $participantsPage->assertSee('Participants Management');
        $participantsPage->assertSee(route('admin.participants'), false);
        $participantsPage->assertSee('Logout');
        $participantsPage->assertDontSee(route('admin.dashboard'), false);
        $participantsPage->assertDontSee(route('admin.teams'), false);
        $participantsPage->assertDontSee(route('admin.drafting-screen'), false);
        $participantsPage->assertDontSee(route('admin.moderator-screen'), false);
        $participantsPage->assertDontSee(route('admin.users'), false);
        $participantsPage->assertDontSee(route('activities.index'), false);
    }

    public function test_participant_role_user_can_manage_participants_but_is_blocked_from_all_other_routes(): void
    {
        $participantManager = User::factory()->create([
            'email' => 'pm-only@example.com',
            'is_admin' => false,
        ]);
        $participantManager->assignRole('participant');

        $category = Category::firstOrCreate(['name' => 'Gold'], ['sort_order' => 1, 'quantity' => 1]);

        $participant = Participant::create([
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'nick_name' => 'TC',
            'passport_picture' => 'passports/tc.jpg',
            'id_picture' => 'ids/tc.jpg',
            'skill_categories' => ['All Rounder'],
            'city' => 'Karachi',
            'address' => 'Clifton',
            'mobile' => '+92 300 1234567',
            'emergency_contact' => '+92 300 7654321',
            'email' => 'candidate@example.com',
            'dob' => '1999-01-01',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '42101-1234567-1',
            'kit_size' => 'medium',
            'shirt_number' => '18',
            'status' => 'pending',
        ]);

        // Allowed participant routes
        $this->actingAs($participantManager)->get(route('admin.participants'))->assertOk();
        $this->actingAs($participantManager)->get(route('admin.participants.print'))->assertOk();
        $this->actingAs($participantManager)->get(route('admin.participant.view', $participant->id))->assertOk();
        $this->actingAs($participantManager)->get(route('admin.participant.edit', $participant->id))->assertOk();
        $this->actingAs($participantManager)->get(route('admin.export'))->assertOk();

        $this->actingAs($participantManager)
            ->post(route('admin.participant.approve', $participant->id), ['category_id' => $category->id])
            ->assertRedirect();
        $this->assertEquals('approved', $participant->fresh()->status);

        // Forbidden non-participant routes
        $this->actingAs($participantManager)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($participantManager)->get(route('admin.teams'))->assertForbidden();
        $this->actingAs($participantManager)->get(route('admin.categories'))->assertForbidden();
        $this->actingAs($participantManager)->get(route('admin.users'))->assertForbidden();
        $this->actingAs($participantManager)->get(route('admin.drafting-screen'))->assertForbidden();
        $this->actingAs($participantManager)->get(route('admin.moderator-screen'))->assertForbidden();
        $this->actingAs($participantManager)->get(route('activities.index'))->assertForbidden();
        $this->actingAs($participantManager)->get(route('team.dashboard'))->assertForbidden();
        $this->actingAs($participantManager)->get(route('player.profile'))->assertForbidden();
    }

    public function test_team_and_player_roles_still_cannot_access_admin_participants_page(): void
    {
        $teamUser = User::factory()->create(['email' => 'team-blocked@example.com', 'is_admin' => false]);
        $teamUser->assignRole('team');

        $playerUser = User::factory()->create(['email' => 'player-blocked@example.com', 'is_admin' => false]);
        $playerUser->assignRole('player');

        $this->actingAs($teamUser)->get(route('admin.participants'))->assertForbidden();
        $this->actingAs($playerUser)->get(route('admin.participants'))->assertForbidden();
    }
}
