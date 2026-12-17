<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The fellow portal as an installable app. */
class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_file_has_what_a_browser_needs_to_install(): void
    {
        $m = $this->get('/app.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();
        $this->assertSame('standalone', $m['display']);
        $this->assertStringStartsWith($m['scope'], $m['start_url'], 'A start address outside the scope silently stops the install.');
        $this->assertSame(['any', 'any', 'maskable'], array_column($m['icons'], 'purpose'));
        foreach ($m['icons'] as $icon) {
            $file = public_path('pwa/' . basename(parse_url($icon['src'], PHP_URL_PATH)));
            $this->assertFileExists($file);
            $this->assertSame($icon['sizes'], implode('x', array_slice(getimagesize($file), 0, 2)));
        }
    }

    public function test_the_worker_keeps_no_pages_and_can_be_switched_off(): void
    {
        $r = $this->get('/sw.js')->assertOk();
        $this->assertStringContainsString('javascript', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $r->assertSee("addEventListener('fetch'", false)->assertSee('admin|recruiter|mentor', false);

        config(['pwa.enabled' => false]);
        $this->get('/sw.js')->assertOk()->assertSee('registration.unregister()', false)->assertDontSee("addEventListener('fetch'", false);
        $this->get('/login')->assertOk()->assertDontSee('app.webmanifest')->assertDontSee('install-card');
    }

    public function test_the_offline_page_and_the_install_offer(): void
    {
        $this->get('/offline')->assertOk()->assertSee('You have no connection')->assertDontSee('csrf');
        $this->get('/login')->assertOk()->assertSee('app.webmanifest')->assertSee('install-card');
    }

    public function test_the_staff_side_is_not_part_of_the_app(): void
    {
        $admin = \App\Models\User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin'));
        $this->actingAs($admin)->get(route('notifications.index'))->assertOk()->assertDontSee('app.webmanifest')->assertDontSee('Install the app');
    }
}
