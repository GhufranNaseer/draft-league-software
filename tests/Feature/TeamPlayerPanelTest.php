<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DraftPick;
use App\Models\DraftRound;
use App\Models\Participant;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TeamPlayerPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_dashboard_renders_prominent_clock_and_removes_draft_activity(): void
    {
        $role = Role::firstOrCreate(['name' => 'team', 'guard_name' => 'web']);
        $user = User::factory()->create(['email' => 'karachi@example.com', 'name' => 'Karachi Kings']);
        $user->assignRole($role);

        $team = Team::create([
            'name' => 'Karachi Kings',
            'email' => 'karachi@example.com',
            'short_code' => 'KK',
            'captain_name' => 'Shan Masood',
            'league_type' => 'male',
            'max_players' => 15,
        ]);

        $category = Category::create([
            'name' => 'Gold',
            'sort_order' => 1,
            'quantity' => 2,
        ]);

        $participant = Participant::create([
            'first_name' => 'Hasan',
            'last_name' => 'Ali',
            'nick_name' => 'Generator',
            'passport_picture' => 'passports/hasan.jpg',
            'id_picture' => 'ids/hasan.jpg',
            'skill_categories' => ['Bowler', 'Right-Arm Fast'],
            'city' => 'Gujranwala',
            'address' => 'Gujranwala',
            'mobile' => '+92 300 1111111',
            'emergency_contact' => '+92 300 2222222',
            'email' => 'hasan@example.com',
            'dob' => '1994-07-02',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '34101-1234567-1',
            'kit_size' => 'large',
            'shirt_number' => '32',
            'status' => 'approved',
            'team_id' => $team->id,
            'category_id' => $category->id,
            'drafted_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('team.dashboard'));

        $response->assertStatus(200);

        // Verify Team Turn Clock display
        $response->assertSee('Team Turn Clock');
        $response->assertSee('ktplDraftTimerComponent()', false);

        // Verify Draft Activity is completely removed
        $response->assertDontSee('<h5>Draft Activity</h5>', false);
        $response->assertDontSee('Recent Draft Activity');

        // Verify Drafted Players table has Picture, Nickname, Name, Skills, and NO Email/Drafted At
        $response->assertSee('Drafted Players');
        $response->assertSee('Player Picture');
        $response->assertSee('Nickname');
        $response->assertSee('Skills');
        $response->assertSee('Generator');
        $response->assertSee('Hasan Ali');
        $response->assertDontSee('<th>Drafted At</th>', false);
    }

    public function test_check_turn_endpoint_and_active_draft_round_columns(): void
    {
        $role = Role::firstOrCreate(['name' => 'team', 'guard_name' => 'web']);
        $user = User::factory()->create(['email' => 'lahore@example.com', 'name' => 'Lahore Qalandars']);
        $user->assignRole($role);

        $team = Team::create([
            'name' => 'Lahore Qalandars',
            'email' => 'lahore@example.com',
            'short_code' => 'LQ',
            'captain_name' => 'Shaheen Afridi',
            'league_type' => 'male',
            'max_players' => 15,
        ]);

        $category = Category::create([
            'name' => 'Platinum',
            'sort_order' => 1,
            'quantity' => 1,
        ]);

        $participant = Participant::create([
            'first_name' => 'Fakhar',
            'last_name' => 'Zaman',
            'nick_name' => 'Fauji',
            'passport_picture' => 'passports/fakhar.jpg',
            'id_picture' => 'ids/fakhar.jpg',
            'skill_categories' => ['Batsman'],
            'city' => 'Mardan',
            'address' => 'Mardan',
            'mobile' => '+92 300 3333333',
            'emergency_contact' => '+92 300 4444444',
            'email' => 'fakhar@example.com',
            'dob' => '1990-04-10',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '16101-1234567-1',
            'kit_size' => 'xl',
            'shirt_number' => '39',
            'status' => 'approved',
            'category_id' => $category->id,
        ]);

        $round = DraftRound::create([
            'league_type' => 'male',
            'round_number' => 1,
            'category_id' => $category->id,
            'start_team_id' => $team->id,
            'current_team_id' => $team->id,
            'pick_order' => [$team->id],
            'picks_per_team' => 1,
            'turn_time_seconds' => 150,
            'current_pick_number' => 1,
            'total_picks_planned' => 1,
            'current_turn_started_at' => now(),
            'status' => 'active',
        ]);

        // Test check-turn JSON endpoint
        $checkResponse = $this->actingAs($user)->get(route('team.draft.check-turn'));
        $checkResponse->assertStatus(200);
        $checkResponse->assertJson([
            'is_turn' => true,
            'current_team_id' => $team->id,
            'team_id' => $team->id,
            'round_id' => $round->id,
        ]);

        // Test team dashboard active round table
        $response = $this->actingAs($user)->get(route('team.dashboard'));
        $response->assertStatus(200);
        $response->assertSee('Active Draft Round');
        $response->assertSeeInOrder(['Photo', 'Nickname', 'Full Name', 'Skills', 'Category', 'Action']);
        $response->assertSee('Fauji');
        $response->assertSee('Fakhar Zaman');
        $response->assertSee('Batsman');
        $response->assertSee('Platinum');
        $response->assertSee('Pick Player');
    }

    public function test_team_activities_page_shows_available_players_table_with_column_search(): void
    {
        $teamRole = Role::firstOrCreate(['name' => 'team', 'guard_name' => 'web']);

        $user = User::factory()->create([
            'name' => 'Lahore Lions',
            'email' => 'lions-act@example.com',
            'is_admin' => false,
        ]);
        $user->assignRole($teamRole);

        $team = Team::create([
            'name' => 'Lahore Lions',
            'email' => 'lions-act@example.com',
            'league_type' => 'male',
            'max_players' => 11,
        ]);

        $gold = Category::create([
            'name' => 'Gold',
            'sort_order' => 1,
            'quantity' => 1,
        ]);

        $available = Participant::create([
            'first_name' => 'Irfan',
            'last_name' => 'Khan',
            'nick_name' => 'Iffi',
            'passport_picture' => 'passports/irfan.jpg',
            'id_picture' => 'ids/irfan.jpg',
            'skill_categories' => ['Batsman', 'Right-Handed Batsman'],
            'city' => 'Karachi',
            'address' => 'Nazimabad',
            'mobile' => '+92 300 1111111',
            'emergency_contact' => '+92 300 2222222',
            'email' => 'irfan-avail@example.com',
            'dob' => '1998-01-01',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '42101-1234567-1',
            'kit_size' => 'large',
            'shirt_number' => '7',
            'status' => 'approved',
            'category_id' => $gold->id,
        ]);

        // Drafted player should NOT appear in Available Players
        Participant::create([
            'first_name' => 'Already',
            'last_name' => 'Drafted',
            'nick_name' => 'DraftedOne',
            'passport_picture' => 'passports/drafted.jpg',
            'id_picture' => 'ids/drafted.jpg',
            'skill_categories' => ['Bowler'],
            'city' => 'Lahore',
            'address' => 'Model Town',
            'mobile' => '+92 300 3333333',
            'emergency_contact' => '+92 300 4444444',
            'email' => 'drafted-act@example.com',
            'dob' => '1997-01-01',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '35201-1234567-1',
            'kit_size' => 'medium',
            'shirt_number' => '9',
            'status' => 'approved',
            'category_id' => $gold->id,
            'team_id' => $team->id,
            'drafted_at' => now(),
        ]);

        // Pending player should NOT appear in Available Players
        Participant::create([
            'first_name' => 'Pending',
            'last_name' => 'Player',
            'nick_name' => 'Pendy',
            'passport_picture' => 'passports/pending.jpg',
            'id_picture' => 'ids/pending.jpg',
            'skill_categories' => ['All-Rounder'],
            'city' => 'Quetta',
            'address' => 'Jinnah Road',
            'mobile' => '+92 300 5555555',
            'emergency_contact' => '+92 300 6666666',
            'email' => 'pending-act@example.com',
            'dob' => '1999-01-01',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '54400-1234567-1',
            'kit_size' => 'small',
            'shirt_number' => '12',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($user)->get(route('activities.index'));

        $response->assertStatus(200);
        $response->assertSee('Available Players');
        $response->assertSeeInOrder(['ID', 'Photo', 'Nickname', 'Name', 'Skills', 'Status']);
        $response->assertSee('Search ID');
        $response->assertSee('Search Nickname');
        $response->assertSee('Search Name');
        $response->assertSee('Search Skills');
        $response->assertSee('Search Status');
        $response->assertSee(str_pad($available->id, 4, '0', STR_PAD_LEFT));
        $response->assertSee('Iffi');
        $response->assertSee('Irfan Khan');
        $response->assertSee('Batsman / Right-Handed Batsman');
        $response->assertSee('Gold');
        $response->assertDontSee('DraftedOne');
        $response->assertDontSee('Pendy');
    }

    public function test_activities_table_and_csv_format_cross_category_and_same_category_picks(): void
    {
        $teamRole = Role::firstOrCreate(['name' => 'team', 'guard_name' => 'web']);

        $user = User::factory()->create(['email' => 'team-act-cat@example.com']);
        $user->assignRole($teamRole);

        $team = Team::create([
            'name' => 'Karachi Kids',
            'email' => 'team-act-cat@example.com',
            'league_type' => 'male',
            'max_players' => 15,
        ]);

        $platinum = Category::create(['name' => 'Platinum', 'sort_order' => 1, 'quantity' => 1]);
        $gold = Category::create(['name' => 'Gold', 'sort_order' => 2, 'quantity' => 1]);

        $round = DraftRound::create([
            'league_type' => 'male',
            'category_id' => $platinum->id,
            'start_team_id' => $team->id,
            'round_number' => 1,
            'status' => 'active',
            'turn_time_seconds' => 60,
            'picks_per_team' => 2,
            'total_picks_planned' => 2,
            'pick_order' => [$team->id],
            'current_team_id' => $team->id,
            'current_pick_number' => 1,
            'is_paused' => false,
        ]);

        $sameCatPlayer = Participant::create([
            'first_name' => 'Plat',
            'last_name' => 'Player',
            'nick_name' => 'PlatOne',
            'passport_picture' => 'passports/p1.jpg',
            'id_picture' => 'ids/p1.jpg',
            'skill_categories' => ['All Rounder'],
            'city' => 'Karachi',
            'address' => 'Clifton',
            'mobile' => '+92 300 7111111',
            'emergency_contact' => '+92 300 7111112',
            'email' => 'plat-act@example.com',
            'dob' => '1995-01-01',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '42101-7111111-1',
            'kit_size' => 'large',
            'shirt_number' => '1',
            'status' => 'approved',
            'category_id' => $platinum->id,
            'team_id' => $team->id,
            'drafted_at' => now(),
        ]);

        $crossCatPlayer = Participant::create([
            'first_name' => 'Gold',
            'last_name' => 'Player',
            'nick_name' => 'GoldPick',
            'passport_picture' => 'passports/g1.jpg',
            'id_picture' => 'ids/g1.jpg',
            'skill_categories' => ['Right Hand Batsman'],
            'city' => 'Lahore',
            'address' => 'Gulberg',
            'mobile' => '+92 300 8111111',
            'emergency_contact' => '+92 300 8111112',
            'email' => 'gold-act@example.com',
            'dob' => '1996-01-01',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '35201-8111111-1',
            'kit_size' => 'medium',
            'shirt_number' => '2',
            'status' => 'approved',
            'category_id' => $gold->id,
            'team_id' => $team->id,
            'drafted_at' => now(),
        ]);

        DraftPick::create([
            'draft_round_id' => $round->id,
            'team_id' => $team->id,
            'participant_id' => $sameCatPlayer->id,
            'pick_number' => 1,
            'picked_at' => now()->subMinute(),
        ]);

        DraftPick::create([
            'draft_round_id' => $round->id,
            'team_id' => $team->id,
            'participant_id' => $crossCatPlayer->id,
            'pick_number' => 2,
            'picked_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('activities.index'));
        $response->assertStatus(200);
        $response->assertSee('<div><strong>Platinum/Gold</strong></div>', false);
        $response->assertSee('<div><strong>Platinum</strong></div>', false);

        $csvResponse = $this->actingAs($user)->get(route('activities.index', ['export' => 'csv']));
        $csvResponse->assertStatus(200);
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('Platinum/Gold', $csvContent);
    }
}
