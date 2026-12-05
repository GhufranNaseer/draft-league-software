<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DraftRound;
use App\Models\LeagueRoundConfig;
use App\Models\Participant;
use App\Models\Team;
use App\Models\User;
use App\Services\ParticipantSpreadsheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminParticipantsGridTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_participants_grid_displays_4_digit_id_and_selection_button(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'player', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $category = Category::firstOrCreate(['name' => 'Gold']);

        $participant = Participant::create([
            'first_name' => 'Babar',
            'last_name' => 'Azam',
            'nick_name' => 'King',
            'passport_picture' => 'passports/test.jpg',
            'id_picture' => 'ids/test.jpg',
            'skill_categories' => ['Batsman', 'Right-Handed Batsman'],
            'city' => 'Lahore',
            'address' => 'Gaddafi Stadium',
            'mobile' => '+92 300 1234567',
            'emergency_contact' => '+92 300 7654321',
            'email' => 'babar@example.com',
            'dob' => '1994-10-15',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '35201-1234567-1',
            'kit_size' => 'large',
            'shirt_number' => '56',
            'status' => 'pending',
            'category_id' => $category->id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.participants'));

        $response->assertStatus(200);
        $expectedId = str_pad($participant->id, 4, '0', STR_PAD_LEFT);
        $response->assertSee($expectedId);
        $response->assertDontSee('#'.$expectedId);
        $response->assertSee('Babar Azam');
        $response->assertSee('King');
        $response->assertSeeInOrder(['Name', 'Skills', 'City', 'Status']);
        $response->assertSee('Batsman / Right-Handed Batsman');
        $response->assertSee('Lahore');
        $response->assertSee('Selection');
        $response->assertSee('selectionModal');
        $response->assertSee('Select Player Category');
        $response->assertSee('Gold');
    }

    public function test_admin_can_approve_participant_with_category_from_modal(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'player', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $gold = Category::firstOrCreate(['name' => 'Gold']);
        $silver = Category::firstOrCreate(['name' => 'Silver']);

        $participant = Participant::create([
            'first_name' => 'Shaheen',
            'last_name' => 'Afridi',
            'nick_name' => 'Eagle',
            'passport_picture' => 'passports/shaheen.jpg',
            'id_picture' => 'ids/shaheen.jpg',
            'skill_categories' => ['Bowler', 'Left-Arm Fast'],
            'city' => 'Peshawar',
            'address' => 'Hayatabad',
            'mobile' => '+92 300 9999999',
            'emergency_contact' => '+92 300 8888888',
            'email' => 'shaheen@example.com',
            'dob' => '2000-04-06',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '17301-1234567-1',
            'kit_size' => 'xl',
            'shirt_number' => '10',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->post("/admin/participants/{$participant->id}/approve", [
            'category_id' => $silver->id,
        ]);

        $response->assertRedirect();
        $participant->refresh();

        $this->assertEquals('approved', $participant->status);
        $this->assertEquals($silver->id, $participant->category_id);
    }

    public function test_category_composition_format_and_ordering(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $category = Category::create([
            'name' => 'Gold',
            'sort_order' => 1,
            'round_number' => 1,
            'quantity' => 2,
        ]);

        $this->assertEquals('Gold – Round 1 – Pick 2', $category->composition);

        $response = $this->actingAs($admin)->get(route('admin.teams', ['tab' => 'categories']));
        $response->assertStatus(200);
        $response->assertSee('Gold – Round 1 – Pick 2');
        $response->assertSee('#1');
    }

    public function test_admin_can_create_and_update_category_with_order_and_quantity(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $response = $this->actingAs($admin)->post(route('admin.category.create'), [
            'name' => 'Platinum',
            'sort_order' => 2,
            'round_number' => 2,
            'quantity' => 3,
            'description' => 'Top tier players',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('categories', [
            'name' => 'Platinum',
            'sort_order' => 2,
            'round_number' => 2,
            'quantity' => 3,
        ]);

        $category = Category::where('name', 'Platinum')->firstOrFail();
        $this->assertEquals('Platinum – Round 2 – Pick 3', $category->composition);

        $updateResponse = $this->actingAs($admin)->patch("/admin/categories/{$category->id}", [
            'name' => 'Diamond',
            'sort_order' => 3,
            'round_number' => 3,
            'quantity' => 4,
            'description' => 'Diamond tier',
        ]);

        $updateResponse->assertRedirect();
        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Diamond',
            'sort_order' => 3,
            'round_number' => 3,
            'quantity' => 4,
        ]);
    }

    public function test_admin_participants_search_filters_by_name_nickname_skills_and_category(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $gold = Category::firstOrCreate(['name' => 'Gold']);
        $silver = Category::firstOrCreate(['name' => 'Silver']);

        $babar = Participant::create([
            'first_name' => 'Babar',
            'last_name' => 'Azam',
            'nick_name' => 'King',
            'passport_picture' => 'passports/babar.jpg',
            'id_picture' => 'ids/babar.jpg',
            'skill_categories' => ['Batsman', 'Right-Handed Batsman'],
            'city' => 'Lahore',
            'address' => 'Gaddafi Stadium',
            'mobile' => '+92 300 1234567',
            'emergency_contact' => '+92 300 7654321',
            'email' => 'babar-search@example.com',
            'dob' => '1994-10-15',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '35201-1234567-1',
            'kit_size' => 'large',
            'shirt_number' => '56',
            'status' => 'approved',
            'category_id' => $gold->id,
        ]);

        Participant::create([
            'first_name' => 'Shaheen',
            'last_name' => 'Afridi',
            'nick_name' => 'Eagle',
            'passport_picture' => 'passports/shaheen.jpg',
            'id_picture' => 'ids/shaheen.jpg',
            'skill_categories' => ['Bowler', 'Left-Arm Fast'],
            'city' => 'Peshawar',
            'address' => 'Hayatabad',
            'mobile' => '+92 300 9999999',
            'emergency_contact' => '+92 300 8888888',
            'email' => 'shaheen-search@example.com',
            'dob' => '2000-04-06',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '17301-1234567-1',
            'kit_size' => 'xl',
            'shirt_number' => '10',
            'status' => 'pending',
            'category_id' => $silver->id,
        ]);

        // Empty status and league_type should not break search
        $byFullName = $this->actingAs($admin)->get(route('admin.participants', [
            'search' => 'Babar Azam',
            'league_type' => '',
            'status' => '',
        ]));
        $byFullName->assertStatus(200);
        $byFullName->assertSee('Babar Azam');
        $byFullName->assertDontSee('Shaheen Afridi');

        $byNickname = $this->actingAs($admin)->get(route('admin.participants', [
            'search' => 'Eagle',
            'league_type' => '',
            'status' => '',
        ]));
        $byNickname->assertStatus(200);
        $byNickname->assertSee('Shaheen Afridi');
        $byNickname->assertDontSee('Babar Azam');

        $bySkill = $this->actingAs($admin)->get(route('admin.participants', [
            'search' => 'Left-Arm Fast',
            'league_type' => '',
            'status' => '',
        ]));
        $bySkill->assertStatus(200);
        $bySkill->assertSee('Shaheen Afridi');
        $bySkill->assertDontSee('Babar Azam');

        $byCategory = $this->actingAs($admin)->get(route('admin.participants', [
            'search' => 'Gold',
            'league_type' => '',
            'status' => '',
        ]));
        $byCategory->assertStatus(200);
        $byCategory->assertSee('Babar Azam');
        $byCategory->assertDontSee('Shaheen Afridi');

        $byId = $this->actingAs($admin)->get(route('admin.participants', [
            'search' => str_pad($babar->id, 4, '0', STR_PAD_LEFT),
            'league_type' => '',
            'status' => '',
        ]));
        $byId->assertStatus(200);
        $byId->assertSee('Babar Azam');
        $byId->assertDontSee('Shaheen Afridi');
    }

    public function test_admin_participants_print_view_renders_only_requested_columns_and_respects_filters(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $gold = Category::firstOrCreate(['name' => 'Gold']);

        Team::create([
            'name' => 'Karachi',
            'email' => 'karachi-print@example.com',
            'league_type' => 'male',
            'max_players' => 11,
            'logo' => 'teams/karachi-logo.png',
        ]);

        Team::create([
            'name' => 'No Logo Team',
            'email' => 'nologo-print@example.com',
            'league_type' => 'male',
            'max_players' => 11,
            'logo' => null,
        ]);

        $babar = Participant::create([
            'first_name' => 'Babar',
            'last_name' => 'Azam',
            'nick_name' => 'King',
            'passport_picture' => 'passports/babar.jpg',
            'id_picture' => 'ids/babar.jpg',
            'skill_categories' => ['Batsman', 'Right-Handed Batsman'],
            'city' => 'Lahore',
            'address' => 'Gaddafi Stadium',
            'mobile' => '+92 300 1234567',
            'emergency_contact' => '+92 300 7654321',
            'email' => 'babar-print@example.com',
            'dob' => '1994-10-15',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '35201-1234567-1',
            'kit_size' => 'large',
            'shirt_number' => '56',
            'status' => 'approved',
            'category_id' => $gold->id,
        ]);

        Participant::create([
            'first_name' => 'Shaheen',
            'last_name' => 'Afridi',
            'nick_name' => 'Eagle',
            'passport_picture' => 'passports/shaheen.jpg',
            'id_picture' => 'ids/shaheen.jpg',
            'skill_categories' => ['Bowler', 'Left-Arm Fast'],
            'city' => 'Peshawar',
            'address' => 'Hayatabad',
            'mobile' => '+92 300 9999999',
            'emergency_contact' => '+92 300 8888888',
            'email' => 'shaheen-print@example.com',
            'dob' => '2000-04-06',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '17301-1234567-1',
            'kit_size' => 'xl',
            'shirt_number' => '10',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.participants.print', [
            'status' => 'approved',
            'category_id' => $gold->id,
        ]));

        $response->assertStatus(200);
        $response->assertSee('PTPL Draft '.now()->format('Y'));
        $response->assertSee('Gold Players List');
        $response->assertSee('Player Statistics:');
        $response->assertSee('teams/karachi-logo.png');
        $response->assertDontSee('No Logo Team');
        $response->assertSeeInOrder(['PID', 'Name', 'Nick Name', 'Skill Category', 'City', 'Category']);
        $expectedPrintId = str_pad($babar->id, 4, '0', STR_PAD_LEFT);
        $response->assertSee('PID-'.$expectedPrintId);
        $response->assertDontSee('#'.$expectedPrintId);
        $response->assertSee('Babar Azam');
        $response->assertSee('King');
        $response->assertSee('Batsman, Right-Handed Batsman');
        $response->assertSee('Lahore');
        $response->assertSee('Gold');
        $response->assertDontSee('Shaheen Afridi');
        $response->assertDontSee('passports/babar.jpg');
        $response->assertDontSee('<th>Photo</th>', false);
        $response->assertDontSee('<th>Action</th>', false);
    }

    public function test_admin_can_view_and_update_participant_pictures_from_edit_page(): void
    {
        Storage::fake('public');

        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $oldPassport = UploadedFile::fake()->image('old-passport.jpg')->store('passports', 'public');
        $oldId = UploadedFile::fake()->image('old-id.jpg')->store('ids', 'public');

        $participant = Participant::create([
            'first_name' => 'Fakhar',
            'last_name' => 'Zaman',
            'nick_name' => 'Fakhar',
            'passport_picture' => $oldPassport,
            'id_picture' => $oldId,
            'skill_categories' => ['Batsman', 'Left-Handed Batsman'],
            'city' => 'Mardan',
            'address' => 'Katlang',
            'mobile' => '+92 300 1112233',
            'emergency_contact' => '+92 300 4445566',
            'email' => 'fakhar-edit@example.com',
            'dob' => '1990-04-10',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '16101-1234567-1',
            'kit_size' => 'large',
            'shirt_number' => '39',
            'status' => 'pending',
        ]);

        $editResponse = $this->actingAs($admin)->get(route('admin.participant.edit', $participant->id));
        $editResponse->assertStatus(200);
        $editResponse->assertSee('enctype="multipart/form-data"', false);
        $editResponse->assertSee($oldPassport);
        $editResponse->assertSee($oldId);

        // Updating without new files preserves existing pictures
        $this->actingAs($admin)->patch(route('admin.participant.update', $participant->id), [
            'first_name' => 'Fakhar',
            'last_name' => 'Zaman',
            'nick_name' => 'FZ39',
            'email' => 'fakhar-edit@example.com',
            'dob' => '1990-04-10',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'city' => 'Mardan',
            'address' => 'Katlang',
            'kit_size' => 'large',
            'shirt_number' => '39',
        ])->assertRedirect();

        $participant->refresh();
        $this->assertEquals($oldPassport, $participant->passport_picture);
        $this->assertEquals($oldId, $participant->id_picture);
        $this->assertEquals('FZ39', $participant->nick_name);

        // Updating with new files replaces old pictures
        $newPassport = UploadedFile::fake()->image('new-passport.png');
        $newId = UploadedFile::fake()->image('new-id.png');

        $this->actingAs($admin)->patch(route('admin.participant.update', $participant->id), [
            'first_name' => 'Fakhar',
            'last_name' => 'Zaman',
            'nick_name' => 'FZ39',
            'email' => 'fakhar-edit@example.com',
            'dob' => '1990-04-10',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'city' => 'Mardan',
            'address' => 'Katlang',
            'kit_size' => 'large',
            'shirt_number' => '39',
            'passport_picture' => $newPassport,
            'id_picture' => $newId,
        ])->assertRedirect();

        $participant->refresh();
        $this->assertNotEquals($oldPassport, $participant->passport_picture);
        $this->assertNotEquals($oldId, $participant->id_picture);
        Storage::disk('public')->assertMissing($oldPassport);
        Storage::disk('public')->assertMissing($oldId);
        Storage::disk('public')->assertExists($participant->passport_picture);
        Storage::disk('public')->assertExists($participant->id_picture);
    }

    public function test_admin_participants_category_filter_dropdown_lists_dynamic_categories_and_filters_with_search(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $gold = Category::create(['name' => 'Gold', 'sort_order' => 1, 'round_number' => 1, 'quantity' => 2]);
        $silver = Category::create(['name' => 'Silver', 'sort_order' => 2, 'round_number' => 2, 'quantity' => 2]);
        $platinum = Category::create(['name' => 'Platinum', 'sort_order' => 3, 'round_number' => 3, 'quantity' => 2]);

        Participant::create([
            'first_name' => 'Babar',
            'last_name' => 'Azam',
            'nick_name' => 'King',
            'passport_picture' => 'passports/babar-cat.jpg',
            'id_picture' => 'ids/babar-cat.jpg',
            'skill_categories' => ['Batsman', 'Right-Handed Batsman'],
            'city' => 'Lahore',
            'address' => 'Gaddafi',
            'mobile' => '+92 300 1234567',
            'emergency_contact' => '+92 300 7654321',
            'email' => 'babar-cat@example.com',
            'dob' => '1994-10-15',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '35201-1234567-1',
            'kit_size' => 'large',
            'shirt_number' => '56',
            'status' => 'approved',
            'category_id' => $gold->id,
        ]);

        Participant::create([
            'first_name' => 'Rizwan',
            'last_name' => 'Khan',
            'nick_name' => 'Rizzi',
            'passport_picture' => 'passports/rizwan-cat.jpg',
            'id_picture' => 'ids/rizwan-cat.jpg',
            'skill_categories' => ['Wicketkeeper', 'Wicketkeeper'],
            'city' => 'Peshawar',
            'address' => 'Hayatabad',
            'mobile' => '+92 300 2223344',
            'emergency_contact' => '+92 300 5556677',
            'email' => 'rizwan-cat@example.com',
            'dob' => '1992-06-01',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '17301-1112223-1',
            'kit_size' => 'medium',
            'shirt_number' => '16',
            'status' => 'approved',
            'category_id' => $platinum->id,
        ]);

        Participant::create([
            'first_name' => 'Saim',
            'last_name' => 'Ayub',
            'nick_name' => 'Saim',
            'passport_picture' => 'passports/saim-cat.jpg',
            'id_picture' => 'ids/saim-cat.jpg',
            'skill_categories' => ['Batsman', 'Left-Handed Batsman'],
            'city' => 'Karachi',
            'address' => 'Nazimabad',
            'mobile' => '+92 300 8889900',
            'emergency_contact' => '+92 300 7776655',
            'email' => 'saim-cat@example.com',
            'dob' => '2002-05-24',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '42101-1112223-1',
            'kit_size' => 'large',
            'shirt_number' => '63',
            'status' => 'pending',
            'category_id' => null,
        ]);

        // Dropdown lists all categories dynamically
        $indexResponse = $this->actingAs($admin)->get(route('admin.participants'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Filter by Category');
        $indexResponse->assertSeeInOrder(['All Categories', 'Gold', 'Silver', 'Platinum', 'No Category']);

        // Filter by Platinum category only
        $platinumResponse = $this->actingAs($admin)->get(route('admin.participants', [
            'category_id' => $platinum->id,
            'search' => '',
            'status' => '',
            'league_type' => '',
        ]));
        $platinumResponse->assertStatus(200);
        $platinumResponse->assertSee('Rizwan Khan');
        $platinumResponse->assertDontSee('Babar Azam');
        $platinumResponse->assertDontSee('Saim Ayub');

        // Combine category dropdown + search query
        $combinedResponse = $this->actingAs($admin)->get(route('admin.participants', [
            'category_id' => $gold->id,
            'search' => 'Lahore',
        ]));
        $combinedResponse->assertStatus(200);
        $combinedResponse->assertSee('Babar Azam');
        $combinedResponse->assertDontSee('Rizwan Khan');

        // Filter by uncategorized
        $uncategorizedResponse = $this->actingAs($admin)->get(route('admin.participants', [
            'category_id' => 'uncategorized',
        ]));
        $uncategorizedResponse->assertStatus(200);
        $uncategorizedResponse->assertSee('Saim Ayub');
        $uncategorizedResponse->assertDontSee('Babar Azam');
        $uncategorizedResponse->assertDontSee('Rizwan Khan');

        // Print PDF respects category filter too
        $printResponse = $this->actingAs($admin)->get(route('admin.participants.print', [
            'category_id' => $silver->id,
        ]));
        $printResponse->assertStatus(200);
        $printResponse->assertDontSee('Babar Azam');
        $printResponse->assertDontSee('Rizwan Khan');
    }

    public function test_primary_category_dropdown_disables_other_categories_until_order_and_round_quantity_complete(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $platinum = Category::create([
            'name' => 'Platinum',
            'sort_order' => 1,
            'round_number' => 2,
            'quantity' => 2,
        ]);
        $gold = Category::create([
            'name' => 'Gold',
            'sort_order' => 2,
            'round_number' => 1,
            'quantity' => 1,
        ]);
        $silver = Category::create([
            'name' => 'Silver',
            'sort_order' => 3,
            'round_number' => 1,
            'quantity' => 1,
        ]);

        $teamA = Team::create([
            'name' => 'Lahore Qalandars',
            'email' => 'lq@example.com',
            'league_type' => 'male',
            'max_players' => 5,
        ]);
        $teamB = Team::create([
            'name' => 'Karachi Kings',
            'email' => 'kk@example.com',
            'league_type' => 'male',
            'max_players' => 5,
        ]);

        for ($r = 1; $r <= 4; $r++) {
            LeagueRoundConfig::create([
                'league_type' => 'male',
                'round_number' => $r,
                'team_pick_order' => [$teamA->id, $teamB->id],
            ]);
        }

        // Round 1: Categories UI shows Round Quantity label; only Platinum is enabled in Primary Category
        $page1 = $this->actingAs($admin)->get(route('admin.teams', ['tab' => 'draft', 'league' => 'male']));
        $page1->assertStatus(200);
        $page1->assertSee('Round Quantity');
        $page1->assertDontSee('Round Number');
        $page1->assertSee('Platinum – Round 2 – Pick 2 (Round 1 of 2)', false);

        $html1 = $page1->getContent();
        $this->assertMatchesRegularExpression('/<option\s+value="'.$platinum->id.'"\s+selected\s*>/i', $html1);
        $this->assertMatchesRegularExpression('/<option\s+value="'.$gold->id.'"\s+disabled/i', $html1);
        $this->assertMatchesRegularExpression('/<option\s+value="'.$silver->id.'"\s+disabled/i', $html1);

        // Server rejects starting Gold before Platinum completes 2 rounds
        $blockedStart = $this->actingAs($admin)->post(route('admin.draft.round.start'), [
            'league_type' => 'male',
            'category_id' => $gold->id,
            'picks_per_team' => 1,
            'turn_time_seconds' => 60,
        ]);
        $blockedStart->assertSessionHas('error');
        $this->assertEquals(0, DraftRound::count());

        // Start & complete Platinum Round 1 (1/2 completed)
        $this->actingAs($admin)->post(route('admin.draft.round.start'), [
            'league_type' => 'male',
            'category_id' => $platinum->id,
            'picks_per_team' => 2,
            'turn_time_seconds' => 60,
        ])->assertSessionHasNoErrors();

        $round1 = DraftRound::firstOrFail();
        $round1->update(['status' => 'completed', 'completed_at' => now()]);

        // Round 2: Platinum is STILL active (Round 2 of 2); Gold & Silver remain disabled
        $page2 = $this->actingAs($admin)->get(route('admin.teams', ['tab' => 'draft', 'league' => 'male']));
        $html2 = $page2->getContent();
        $page2->assertSee('Platinum – Round 2 – Pick 2 (Round 2 of 2)', false);
        $this->assertMatchesRegularExpression('/<option\s+value="'.$platinum->id.'"\s+selected\s*>/i', $html2);
        $this->assertMatchesRegularExpression('/<option\s+value="'.$gold->id.'"\s+disabled/i', $html2);
        $this->assertMatchesRegularExpression('/<option\s+value="'.$silver->id.'"\s+disabled/i', $html2);

        $this->actingAs($admin)->post(route('admin.draft.round.start'), [
            'league_type' => 'male',
            'category_id' => $gold->id,
            'picks_per_team' => 1,
            'turn_time_seconds' => 60,
        ])->assertSessionHas('error');

        // Start & complete Platinum Round 2 (2/2 completed)
        $this->actingAs($admin)->post(route('admin.draft.round.start'), [
            'league_type' => 'male',
            'category_id' => $platinum->id,
            'picks_per_team' => 2,
            'turn_time_seconds' => 60,
        ])->assertSessionHasNoErrors();

        $round2 = DraftRound::latest('id')->firstOrFail();
        $round2->update(['status' => 'completed', 'completed_at' => now()]);

        // Round 3: Platinum is now Completed & disabled; Gold is now unlocked & selected; Silver still disabled
        $page3 = $this->actingAs($admin)->get(route('admin.teams', ['tab' => 'draft', 'league' => 'male']));
        $html3 = $page3->getContent();
        $this->assertMatchesRegularExpression('/<option\s+value="'.$platinum->id.'"\s+disabled/i', $html3);
        $this->assertMatchesRegularExpression('/<option\s+value="'.$gold->id.'"\s+selected\s*>/i', $html3);
        $this->assertMatchesRegularExpression('/<option\s+value="'.$silver->id.'"\s+disabled/i', $html3);

        // Now starting Gold succeeds
        $this->actingAs($admin)->post(route('admin.draft.round.start'), [
            'league_type' => 'male',
            'category_id' => $gold->id,
            'picks_per_team' => 1,
            'turn_time_seconds' => 60,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('draft_rounds', [
            'league_type' => 'male',
            'round_number' => 3,
            'category_id' => $gold->id,
            'status' => 'active',
        ]);
    }

    public function test_league_setup_table_displays_category_column_mapped_by_order_and_round_quantity(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        Category::create([
            'name' => 'Gold',
            'sort_order' => 1,
            'round_number' => 4,
            'quantity' => 1,
        ]);
        Category::create([
            'name' => 'Platinum',
            'sort_order' => 2,
            'round_number' => 3,
            'quantity' => 1,
        ]);

        $teamA = Team::create([
            'name' => 'Karachi Kidz',
            'email' => 'kkidz@example.com',
            'league_type' => 'male',
            'max_players' => 8,
        ]);
        $teamB = Team::create([
            'name' => 'Lahore Sultan',
            'email' => 'lsultan@example.com',
            'league_type' => 'male',
            'max_players' => 8,
        ]);

        for ($r = 1; $r <= 8; $r++) {
            LeagueRoundConfig::create([
                'league_type' => 'male',
                'round_number' => $r,
                'team_pick_order' => [$teamA->id, $teamB->id],
            ]);
        }

        $response = $this->actingAs($admin)->get(route('admin.teams', ['tab' => 'league-setup', 'league' => 'male']));
        $response->assertStatus(200);
        $response->assertSeeInOrder(['Round', 'Category', 'Pick Order', 'Type', 'Status', 'Action']);
        $response->assertSeeInOrder([
            'Round 1', 'Gold', '(1/4)',
            'Round 2', 'Gold', '(2/4)',
            'Round 3', 'Gold', '(3/4)',
            'Round 4', 'Gold', '(4/4)',
            'Round 5', 'Platinum', '(1/3)',
            'Round 6', 'Platinum', '(2/3)',
            'Round 7', 'Platinum', '(3/3)',
            'Round 8', 'Unassigned',
        ]);

        $response->assertSee('Export PDF');

        $printResponse = $this->actingAs($admin)->get(route('admin.league.setup.print', ['league' => 'male']));
        $printResponse->assertStatus(200);
        $printResponse->assertSee('Printed on:');
        $printResponse->assertSeeInOrder(['Round', 'Category', 'Pick Order']);
        $printResponse->assertSeeInOrder([
            'Round 1', 'Gold', '(1/4)', '1. Karachi Kidz', '2. Lahore Sultan',
            'Round 5', 'Platinum', '(1/3)',
        ]);
        $printResponse->assertDontSee('<th>Type</th>', false);
        $printResponse->assertDontSee('<th>Status</th>', false);
        $printResponse->assertDontSee('<th>Action</th>', false);
    }

    public function test_participant_ids_renumber_sequentially_without_gaps_after_deletion(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $created = [];
        for ($i = 1; $i <= 4; $i++) {
            $created[$i] = Participant::create([
                'first_name' => 'Player'.$i,
                'last_name' => 'Test',
                'nick_name' => 'Nick'.$i,
                'passport_picture' => "passports/p{$i}.jpg",
                'id_picture' => "ids/p{$i}.jpg",
                'skill_categories' => ['Batsman'],
                'city' => 'Karachi',
                'address' => 'Street '.$i,
                'mobile' => '+92 300 123456'.$i,
                'emergency_contact' => '+92 300 765432'.$i,
                'email' => "seq{$i}@example.com",
                'dob' => '1998-01-01',
                'nationality' => 'Pakistan',
                'league_type' => 'male',
                'identity' => "42101-123456{$i}-1",
                'kit_size' => 'large',
                'shirt_number' => (string) $i,
                'status' => 'approved',
            ]);
        }

        // Delete the 3rd participant (0003)
        $this->actingAs($admin)
            ->delete(route('admin.participant.delete', $created[3]->id))
            ->assertRedirect();

        // Remaining 3 participants (DB IDs 1, 2, 4) should render sequentially as 0001, 0002, 0003
        $gridResponse = $this->actingAs($admin)->get(route('admin.participants'));
        $gridResponse->assertStatus(200);
        $gridResponse->assertSeeInOrder(['0001', 'Player1 Test', '0002', 'Player2 Test', '0003', 'Player4 Test']);
        $gridResponse->assertDontSee('Player3 Test');
        $gridResponse->assertDontSee('0004');

        // Searching "0003" should locate Player4 Test
        $searchResponse = $this->actingAs($admin)->get(route('admin.participants', ['search' => '0003']));
        $searchResponse->assertStatus(200);
        $searchResponse->assertSee('Player4 Test');
        $searchResponse->assertDontSee('Player2 Test');

        // Print PDF should also render 0001, 0002, 0003 without gap
        $printResponse = $this->actingAs($admin)->get(route('admin.participants.print'));
        $printResponse->assertStatus(200);
        $printResponse->assertSeeInOrder(['0001', 'Player1 Test', '0002', 'Player2 Test', '0003', 'Player4 Test']);
        $printResponse->assertDontSee('0004');
    }

    public function test_admin_can_import_participants_from_excel_and_csv_as_pending_with_tshirt_and_blank_cnic(): void
    {
        Storage::fake('public');

        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        // UI shows Import Excel button and modal
        $indexResponse = $this->actingAs($admin)->get(route('admin.participants'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Import Excel');
        $indexResponse->assertSee('importParticipantsModal');

        // Sample template downloads cleanly
        $templateResponse = $this->actingAs($admin)->get(route('admin.participants.import.template'));
        $templateResponse->assertStatus(200);

        // Import using generated .xlsx file
        $service = app(ParticipantSpreadsheetService::class);
        $xlsxPath = $service->createSampleXlsx();
        $xlsxUpload = new UploadedFile($xlsxPath, 'players.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $importXlsxResponse = $this->actingAs($admin)->post(route('admin.participants.import'), [
            'file' => $xlsxUpload,
            'default_league_type' => 'male',
        ]);
        @unlink($xlsxPath);

        $importXlsxResponse->assertRedirect();
        $importXlsxResponse->assertSessionHas('success');

        $importedFromXlsx = Participant::where('email', 'aliraza.sample@example.com')->first();
        $this->assertNotNull($importedFromXlsx);
        $this->assertEquals('Ali', $importedFromXlsx->first_name);
        $this->assertEquals('Raza', $importedFromXlsx->last_name);
        $this->assertEquals('AliR', $importedFromXlsx->nick_name);
        $this->assertEquals(['Batsman', 'Right-Handed Batsman'], $importedFromXlsx->skill_categories);
        $this->assertEquals('pending', $importedFromXlsx->status);
        $this->assertEquals('', $importedFromXlsx->identity);
        $this->assertEquals('', $importedFromXlsx->id_picture);
        $this->assertEquals(ParticipantSpreadsheetService::DEFAULT_PROFILE_STORAGE_PATH, $importedFromXlsx->passport_picture);
        Storage::disk('public')->assertExists(ParticipantSpreadsheetService::DEFAULT_PROFILE_STORAGE_PATH);

        // Import using .csv file with duplicate email + new player with Full Name only
        $csvContent = implode("\n", [
            'Name,Nickname,Skills,Mobile,Email,City',
            'Ali Raza,AliR,Batsman,+92 300 1234567,aliraza.sample@example.com,Karachi',
            'Usman Khan,UK,Bowler / Left-Arm Fast,+92 311 9998877,usman.import@example.com,Lahore',
        ]);
        $csvUpload = UploadedFile::fake()->createWithContent('players.csv', $csvContent);

        $importCsvResponse = $this->actingAs($admin)->post(route('admin.participants.import'), [
            'file' => $csvUpload,
            'default_league_type' => 'male',
        ]);

        $importCsvResponse->assertRedirect();
        $importCsvResponse->assertSessionHas('success');

        $this->assertEquals(2, Participant::count());
        $usman = Participant::where('email', 'usman.import@example.com')->first();
        $this->assertNotNull($usman);
        $this->assertEquals('Usman', $usman->first_name);
        $this->assertEquals('Khan', $usman->last_name);
        $this->assertEquals(['Bowler', 'Left-Arm Fast'], $usman->skill_categories);
        $this->assertEquals('pending', $usman->status);
        $this->assertEquals('', $usman->identity);
        $this->assertEquals(ParticipantSpreadsheetService::DEFAULT_PROFILE_STORAGE_PATH, $usman->passport_picture);
        $this->assertStringContainsString('images/default-player-profile.jpg', (new Participant)->profile_photo_url);
    }

    public function test_participants_page_renders_responsive_pagination_and_mobile_cards(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $category = Category::firstOrCreate(['name' => 'Gold'], ['sort_order' => 1, 'quantity' => 1]);

        foreach (range(1, 20) as $index) {
            Participant::create([
                'first_name' => 'Player'.$index,
                'last_name' => 'One',
                'nick_name' => 'Nick'.$index,
                'passport_picture' => 'passports/p'.$index.'.jpg',
                'id_picture' => 'ids/p'.$index.'.jpg',
                'skill_categories' => ['All Rounder'],
                'city' => 'Karachi',
                'address' => 'Clifton',
                'mobile' => '+92 300 1000'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
                'emergency_contact' => '+92 300 2000'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
                'email' => "resp-player-{$index}@example.com",
                'dob' => '1997-01-01',
                'nationality' => 'Pakistan',
                'league_type' => 'male',
                'identity' => '42101-1000'.str_pad((string) $index, 3, '0', STR_PAD_LEFT).'-1',
                'kit_size' => 'medium',
                'shirt_number' => (string) $index,
                'status' => 'approved',
                'category_id' => $category->id,
            ]);
        }

        $response = $this->actingAs($admin)->get(route('admin.participants'));

        $response->assertStatus(200);
        $response->assertSee('name="viewport" content="width=device-width, initial-scale=1"', false);
        $response->assertSee('participant-mobile-card', false);
        $response->assertSee('tablet-skills-inline', false);
        $response->assertSee('responsive-pagination', false);
        $response->assertSee('width="14" height="14"', false);
    }

    public function test_detailed_pdf_export_adds_phone_and_cnic_while_regular_pdf_stays_unchanged(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $category = Category::firstOrCreate(['name' => 'Platinum'], ['sort_order' => 1, 'quantity' => 1]);

        Participant::create([
            'first_name' => 'Imad',
            'last_name' => 'Wasim',
            'nick_name' => 'Imad',
            'passport_picture' => 'passports/imad.jpg',
            'id_picture' => 'ids/imad.jpg',
            'skill_categories' => ['All Rounder'],
            'city' => 'Islamabad',
            'address' => 'F-10',
            'mobile' => '+92 333 9876543',
            'emergency_contact' => '+92 333 1112222',
            'email' => 'imad.pdf@example.com',
            'dob' => '1988-12-18',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '61101-7654321-3',
            'kit_size' => 'large',
            'shirt_number' => '9',
            'status' => 'approved',
            'category_id' => $category->id,
        ]);

        // Index page shows both PDF and Detailed PDF buttons with active filters preserved
        $indexResponse = $this->actingAs($admin)->get(route('admin.participants', ['league_type' => 'male']));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Detailed PDF', false);
        $indexResponse->assertSee(route('admin.participants.print', ['league_type' => 'male']));
        $indexResponse->assertSee(route('admin.participants.print', ['league_type' => 'male', 'detailed' => 1]));

        // Regular PDF export remains unchanged (no Phone Number / CNIC columns)
        $regularPdfResponse = $this->actingAs($admin)->get(route('admin.participants.print'));
        $regularPdfResponse->assertOk();
        $regularPdfResponse->assertSee('Imad Wasim');
        $regularPdfResponse->assertDontSee('<th>Phone Number</th>', false);
        $regularPdfResponse->assertDontSee('<th>CNIC</th>', false);
        $regularPdfResponse->assertDontSee('<th class="col-shirt-size">Shirt Size</th>', false);
        $regularPdfResponse->assertDontSee('<th class="col-shirt-number">Shirt Number</th>', false);
        $regularPdfResponse->assertDontSee('+92 333 9876543');
        $regularPdfResponse->assertDontSee('61101-7654321-3');

        // Detailed PDF export includes Phone Number and CNIC columns + everything else intact
        $detailedPdfResponse = $this->actingAs($admin)->get(route('admin.participants.print', ['detailed' => 1]));
        $detailedPdfResponse->assertOk();
        $detailedPdfResponse->assertSee('Participants Detailed Print / PDF Preview');
        $detailedPdfResponse->assertSee('Imad Wasim');
        $detailedPdfResponse->assertSee('<th class="col-mobile">Phone Number</th>', false);
        $detailedPdfResponse->assertSee('<th class="col-cnic">CNIC</th>', false);
        $detailedPdfResponse->assertSee('<th class="col-shirt-size">Shirt Size</th>', false);
        $detailedPdfResponse->assertSee('<th class="col-shirt-number">Shirt Number</th>', false);
        $detailedPdfResponse->assertSeeInOrder(['Category', 'Shirt Size', 'Shirt Number']);
        $detailedPdfResponse->assertSee('+92 333 9876543');
        $detailedPdfResponse->assertSee('61101-7654321-3');
        $detailedPdfResponse->assertSee('Platinum');
        $detailedPdfResponse->assertSee('Islamabad');
        $detailedPdfResponse->assertSee('Large');
        $detailedPdfResponse->assertSee('>9<', false);
    }

    public function test_admin_can_sort_participants_with_column_direction_buttons(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole($role);

        $this->createGridParticipant('Ahmed', 'Ali', 'Alpha', 'Karachi', 'approved');
        $this->createGridParticipant('Zara', 'Khan', 'Zulu', 'Lahore', 'pending');

        $defaultResponse = $this->actingAs($admin)->get(route('admin.participants'));
        $defaultResponse->assertOk();
        $defaultResponse->assertSee('aria-label="Sort nickname ascending"', false);
        $defaultResponse->assertSee('aria-label="Sort nickname descending"', false);
        $defaultResponse->assertSee('aria-label="Sort city ascending"', false);
        $defaultResponse->assertSee('aria-label="Sort status descending"', false);
        $defaultResponse->assertSeeInOrder(['Ahmed Ali', 'Zara Khan']);

        $nameResponse = $this->actingAs($admin)->get(route('admin.participants', [
            'sort' => 'name',
            'direction' => 'desc',
        ]));
        $nameResponse->assertOk();
        $nameResponse->assertSeeInOrder(['Zara Khan', 'Ahmed Ali']);

        $cityResponse = $this->actingAs($admin)->get(route('admin.participants', [
            'sort' => 'city',
            'direction' => 'asc',
            'search' => 'Khan',
        ]));
        $cityResponse->assertOk();
        $cityResponse->assertSee('Zara Khan');
        $cityResponse->assertDontSee('Ahmed Ali');
        $cityResponse->assertSee('sort=city', false);
        $cityResponse->assertSee('direction=asc', false);

        $invalidResponse = $this->actingAs($admin)->get(route('admin.participants', [
            'sort' => 'email',
            'direction' => 'desc',
        ]));
        $invalidResponse->assertOk();
        $invalidResponse->assertSeeInOrder(['Ahmed Ali', 'Zara Khan']);
    }

    private function createGridParticipant(string $firstName, string $lastName, string $nickName, string $city, string $status): void
    {
        Participant::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'nick_name' => $nickName,
            'passport_picture' => 'passports/test.jpg',
            'id_picture' => 'ids/test.jpg',
            'skill_categories' => ['All Rounder'],
            'city' => $city,
            'address' => 'Test Address',
            'mobile' => '+92 300 1234567',
            'emergency_contact' => '+92 300 7654321',
            'email' => strtolower($firstName).'@example.com',
            'dob' => '1994-10-15',
            'nationality' => 'Pakistan',
            'league_type' => 'male',
            'identity' => '35201-1234567-1',
            'kit_size' => 'large',
            'shirt_number' => '56',
            'status' => $status,
        ]);
    }
}
