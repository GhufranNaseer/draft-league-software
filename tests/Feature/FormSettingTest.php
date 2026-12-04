<?php

namespace Tests\Feature;

use App\Models\FormSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FormSettingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_cannot_open_form_settings(): void
    {
        $this->get(route('admin.settings'))->assertRedirect(route('login'));
    }

    public function test_admin_can_save_form_settings(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole('admin');

        $localExpiry = Carbon::parse('2026-12-10 18:30', 'Asia/Karachi');

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'expires_at' => $localExpiry->format('Y-m-d\TH:i'),
                'message_title' => 'Registration Closed',
                'message_description' => 'The player form is no longer accepting entries.',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.settings'))
            ->assertSessionHas('success');

        $setting = FormSetting::query()->first();
        $this->assertNotNull($setting);
        $this->assertTrue($setting->is_active);
        $this->assertSame('Registration Closed', $setting->message_title);
        $this->assertTrue($setting->expires_at->equalTo($localExpiry->copy()->utc()));
        $this->assertSame('2026-12-10T18:30', $setting->expiresAtForInput());
    }

    public function test_active_future_expiry_shows_countdown_and_form(): void
    {
        FormSetting::query()->create([
            'expires_at' => now()->addHours(2),
            'message_title' => 'Form Closed',
            'message_description' => 'Please wait for the next window.',
            'is_active' => true,
        ]);

        $response = $this->get(route('form.index'));

        $response->assertOk();
        $response->assertSee('id="registrationForm"', false);
        $response->assertSee('id="registrationCountdown"', false);
        $response->assertSee('Registration closes in');
        $response->assertDontSee('data-closed="1"', false);
    }

    public function test_expired_active_form_is_removed_and_modal_message_is_shown(): void
    {
        Carbon::setTestNow(now());

        FormSetting::query()->create([
            'expires_at' => now()->subMinute(),
            'message_title' => 'Entries Are Closed',
            'message_description' => 'Registration finished for this season.',
            'is_active' => true,
        ]);

        $response = $this->get(route('form.index'));

        $response->assertOk();
        $response->assertDontSee('id="registrationForm"', false);
        $response->assertDontSee('id="registrationCountdown"', false);
        $response->assertSee('Entries Are Closed');
        $response->assertSee('Registration finished for this season.');
        $response->assertSee('data-closed="1"', false);

        $this->postJson(route('form.submit'), [])
            ->assertForbidden()
            ->assertJsonPath('registration_closed', true);

        Carbon::setTestNow();
    }

    public function test_inactive_setting_keeps_the_form_open_without_a_timer(): void
    {
        FormSetting::query()->create([
            'expires_at' => now()->subDay(),
            'message_title' => 'Should Stay Hidden',
            'message_description' => 'This message stays off while inactive.',
            'is_active' => false,
        ]);

        $response = $this->get(route('form.index'));

        $response->assertOk();
        $response->assertSee('id="registrationForm"', false);
        $response->assertDontSee('id="registrationCountdown"', false);
        $response->assertDontSee('Should Stay Hidden');
    }
}
