<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $expectedId = '#'.str_pad($participant->id, 4, '0', STR_PAD_LEFT);
        $response->assertSee($expectedId);
        $response->assertSee('Babar Azam');
        $response->assertSee('King');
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
}
