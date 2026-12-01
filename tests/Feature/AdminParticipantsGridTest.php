<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Participant;
use App\Models\User;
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
        $response->assertSeeInOrder(['Name', 'Skills', 'Status']);
        $response->assertSee('Batsman / Right-Handed Batsman');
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
        ]));

        $response->assertStatus(200);
        $response->assertSee('Printed on:');
        $response->assertSeeInOrder(['ID', 'Photo', 'Nickname', 'Name', 'Skills', 'Status']);
        $expectedPrintId = str_pad($babar->id, 4, '0', STR_PAD_LEFT);
        $response->assertSee($expectedPrintId);
        $response->assertDontSee('#'.$expectedPrintId);
        $response->assertSee('King');
        $response->assertSee('Babar Azam');
        $response->assertSee('Batsman / Right-Handed Batsman');
        $response->assertSee('Approved');
        $response->assertSee('(Gold)');
        $response->assertDontSee('Shaheen Afridi');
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
}
