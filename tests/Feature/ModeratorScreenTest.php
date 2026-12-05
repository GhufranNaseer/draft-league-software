<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DraftRound;
use App\Models\Participant;
use App\Models\Team;
use App\Models\User;
use App\Services\DraftService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ModeratorScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function createAdminUser(): User
    {
        $admin = User::factory()->create([
            'email' => 'moderator-admin@example.com',
            'is_admin' => true,
        ]);
        $admin->assignRole('admin');

        return $admin;
    }

    /**
     * @return array{0: DraftRound, 1: Team, 2: Team, 3: Participant, 4: Participant}
     */
    private function createDraftSetup(): array
    {
        $category = Category::create([
            'name' => 'Platinum Category',
            'order_column' => 1,
            'is_default' => true,
        ]);

        $teamA = Team::create([
            'name' => 'Karachi Kings',
            'email' => 'teama-moderator@example.com',
            'league_type' => 'male',
            'max_players' => 15,
        ]);

        $teamB = Team::create([
            'name' => 'Lahore Qalandars',
            'email' => 'teamb-moderator@example.com',
            'league_type' => 'male',
            'max_players' => 15,
        ]);

        $round = DraftRound::create([
            'category_id' => $category->id,
            'round_number' => 1,
            'status' => 'active',
            'league_type' => 'male',
            'picks_per_team' => 1,
            'start_team_id' => $teamA->id,
            'current_team_id' => $teamA->id,
            'pick_order' => [$teamA->id, $teamB->id],
            'current_pick_number' => 1,
            'total_picks_planned' => 2,
            'turn_time_seconds' => 60,
            'current_turn_started_at' => Carbon::now(),
            'is_paused' => false,
            'remaining_turn_seconds' => null,
        ]);

        $participantA = Participant::create([
            'first_name' => 'Babar',
            'last_name' => 'Azam',
            'nick_name' => 'Bobby',
            'category_id' => $category->id,
            'email' => 'babar.moderator@example.com',
            'mobile' => '03001234567',
            'emergency_contact' => '03007654321',
            'city' => 'Lahore',
            'address' => 'Gulberg',
            'dob' => '1994-10-15',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '3520112345671',
            'kit_size' => 'L',
            'shirt_number' => '56',
            'passport_picture' => 'participants/passports/babar.jpg',
            'id_picture' => 'participants/ids/babar.jpg',
            'skill_categories' => ['Right Hand Batsman', 'Top Order'],
            'status' => 'approved',
            'team_id' => null,
        ]);

        $participantB = Participant::create([
            'first_name' => 'Shaheen',
            'last_name' => 'Afridi',
            'nick_name' => 'Eagle',
            'category_id' => $category->id,
            'email' => 'shaheen.moderator@example.com',
            'mobile' => '03009876543',
            'emergency_contact' => '03007654321',
            'city' => 'Peshawar',
            'address' => 'Hayatabad',
            'dob' => '2000-04-06',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '1730112345672',
            'kit_size' => 'XL',
            'shirt_number' => '10',
            'passport_picture' => 'participants/passports/shaheen.jpg',
            'id_picture' => 'participants/ids/shaheen.jpg',
            'skill_categories' => ['Left-Arm Fast'],
            'status' => 'approved',
            'team_id' => null,
        ]);

        return [$round, $teamA, $teamB, $participantA, $participantB];
    }

    public function test_guest_cannot_access_moderator_screen(): void
    {
        $this->get(route('admin.moderator-screen'))->assertRedirect(route('login'));
    }

    public function test_non_admin_cannot_access_moderator_screen(): void
    {
        $teamUser = User::factory()->create([
            'email' => 'moderator-team@example.com',
            'is_admin' => false,
        ]);
        $teamUser->assignRole('team');

        $response = $this->actingAs($teamUser)->get(route('admin.moderator-screen'));

        $this->assertTrue(in_array($response->status(), [302, 403], true));
    }

    public function test_admin_sees_empty_screen_before_the_draft_starts(): void
    {
        $admin = $this->createAdminUser();

        $response = $this->actingAs($admin)->get(route('admin.moderator-screen', ['league' => 'male']));

        $response->assertOk();
        $response->assertViewIs('admin.moderator-screen');
        $response->assertSee('DRAFT NOT STARTED');
        $response->assertSee('data-started="0"', false);
        $response->assertSee('Moderator Screen');

        $state = $this->actingAs($admin)->getJson(route('admin.moderator-screen.state', ['league' => 'male']));
        $state->assertOk();
        $state->assertJsonPath('started', false);
        $state->assertJsonPath('currentPick', null);
        $state->assertJsonPath('onTheClock', null);
    }

    public function test_live_round_shows_next_team_before_any_pick(): void
    {
        $admin = $this->createAdminUser();
        $this->createDraftSetup();

        $page = $this->actingAs($admin)->get(route('admin.moderator-screen', ['league' => 'male']));
        $page->assertOk();
        $page->assertSee('data-started="1"', false);
        $page->assertSee('Karachi Kings');
        $page->assertSee('Lahore Qalandars');

        $state = $this->actingAs($admin)->getJson(route('admin.moderator-screen.state', ['league' => 'male']));
        $state->assertOk();
        $state->assertJsonPath('started', true);
        $state->assertJsonPath('currentPick', null);
        $state->assertJsonPath('onTheClock.teamName', 'Karachi Kings');
        $state->assertJsonPath('onTheClock.pickNumber', 1);
        $state->assertJsonPath('stats.roundNumber', 1);
        $state->assertJsonPath('stats.categoryName', 'Platinum Category');
        $state->assertJsonPath('stats.picksCompleted', 0);
        $state->assertJsonPath('stats.picksRemaining', 2);
        $state->assertJsonPath('upcoming.0.teamName', 'Lahore Qalandars');
        $state->assertJsonPath('upcoming.0.pickNumber', 2);
    }

    public function test_state_advances_to_the_drafted_player_and_the_next_team(): void
    {
        $admin = $this->createAdminUser();
        [$round, $teamA, $teamB, $participantA, $participantB] = $this->createDraftSetup();
        $draftService = app(DraftService::class);

        $draftService->pick($round, $participantA, $teamA->id);

        $afterFirst = $this->actingAs($admin)->getJson(route('admin.moderator-screen.state', ['league' => 'male']));
        $afterFirst->assertOk();
        $afterFirst->assertJsonPath('started', true);
        $afterFirst->assertJsonPath('currentPick.player.fullName', 'Babar Azam');
        $afterFirst->assertJsonPath('currentPick.teamName', 'Karachi Kings');
        $afterFirst->assertJsonPath('currentPick.pickNumber', 1);
        $afterFirst->assertJsonPath('onTheClock.teamName', 'Lahore Qalandars');
        $afterFirst->assertJsonPath('onTheClock.pickNumber', 2);
        $afterFirst->assertJsonPath('onTheClock.statusLabel', 'PAUSED');
        $afterFirst->assertJsonPath('stats.picksCompleted', 1);
        $afterFirst->assertJsonPath('stats.picksRemaining', 1);
        $afterFirst->assertJsonPath('recentPicks.0.playerName', 'Babar Azam');

        $page = $this->actingAs($admin)->get(route('admin.moderator-screen', ['league' => 'male']));
        $page->assertOk();
        $page->assertSee('data-started="1"', false);
        $page->assertSee('Babar Azam');
        $page->assertSee('Lahore Qalandars');

        $draftService->resume($round->fresh());
        $draftService->pick($round->fresh(), $participantB, $teamB->id);

        $afterLast = $this->actingAs($admin)->getJson(route('admin.moderator-screen.state', ['league' => 'male']));
        $afterLast->assertOk();
        $afterLast->assertJsonPath('started', false);
        $afterLast->assertJsonPath('currentPick', null);
        $afterLast->assertJsonPath('onTheClock', null);
    }
}
