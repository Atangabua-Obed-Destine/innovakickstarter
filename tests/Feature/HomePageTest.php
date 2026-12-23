<?php

namespace Tests\Feature;

use App\Models\AdminSetting;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        foreach (['software-engineering' => 'Software Engineering', 'data-science' => 'Data Science', 'cybersecurity' => 'Cybersecurity', 'cloud-engineering' => 'Cloud Engineering', 'digital-marketing' => 'Digital Marketing'] as $slug => $name) {
            Track::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_active' => true, 'description' => $name, 'category' => 'technical']);
        }
    }

    public function test_the_landing_page_shows_the_four_tracks_and_only_true_claims(): void
    {
        AdminSetting::set('attestation_org_email', 'hello@example.test');

        $html = $this->get('/')->assertOk()
            ->assertSee('Your tech internship, done like a real job')
            ->assertSee('Software Engineering')->assertSee('Data Science')->assertSee('Cybersecurity')->assertSee('Cloud Engineering')
            ->assertSee('Nkwen Traders')->assertSee('Wouri Shield')
            ->assertSee('There is no fixed price')
            ->assertSee('hello@example.test')
            ->assertSee(route('register'), false)
            ->assertSee(route('attestation.find'), false)
            ->getContent();

        // Tracks without lessons and the old invented claims are gone.
        foreach (['Digital Marketing', 'Placement Rate', '500+ fellows', 'Fellows Trained', '14-day trial', 'Cancel anytime', 'Talent Marketplace', 'Pricing'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, "The landing page still says '{$gone}'.");
        }
        // No dead links.
        $this->assertDoesNotMatchRegularExpression('/href="#"/', $html);
    }

    public function test_a_signed_in_user_is_offered_their_portal(): void
    {
        $user = User::factory()->create(['role' => 'fellow']);

        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('Open my portal')
            ->assertDontSee('Apply now');
    }
}
