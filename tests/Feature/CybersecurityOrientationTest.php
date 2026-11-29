<?php

namespace Tests\Feature;

use App\Models\FellowTrack;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\User;
use App\Services\OrientationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The Cybersecurity Chapter 0 content in database/data/orientation/cybersecurity.json loads and renders. */
class CybersecurityOrientationTest extends TestCase
{
    use RefreshDatabase;

    private const SKILLS = ['networking', 'network_security', 'linux', 'windows_ad', 'security_fundamentals', 'cryptography', 'iam', 'email_phishing', 'endpoint_security', 'siem_logs',
        'incident_response', 'threat_intel', 'fraud', 'vuln_management', 'pentest', 'web_appsec', 'scripting', 'cloud_security', 'grc_risk', 'frameworks', 'documentation', 'communication'];

    public function test_the_cybersecurity_orientation_imports_and_renders(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Http::preventStrayRequests();
        Role::findOrCreate('fellow');
        $fellow = User::factory()->create(['role' => 'fellow', 'name' => 'Ngwa Brenda']);
        $fellow->assignRole('fellow');
        $track = Track::create(['name' => 'Cybersecurity', 'slug' => 'cybersecurity', 'category' => 'technical', 'description' => 'C.', 'is_active' => true, 'experience' => [
            'company' => 'Wouri Shield Security Services Ltd.', 'team' => 'Security Operations Centre (the Watch Floor)', 'role' => 'Security Analyst',
            'manager' => ['name' => 'Mrs. Etoundi Brigitte', 'title' => 'CISO', 'initials' => 'EB'],
            'skills' => array_map(fn ($k) => ['key' => $k, 'label' => ucfirst(str_replace('_', ' ', $k)), 'description' => 'D.'], self::SKILLS),
        ]]);
        FellowTrack::create(['fellow_id' => $fellow->id, 'track_id' => $track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()]);
        $m = TrackMilestone::create(['track_id' => $track->id, 'title' => 'First Shift at Wouri Shield', 'description' => 'F.', 'sequence_order' => 1, 'is_active' => true, 'estimated_duration_days' => 11]);
        TrackCurriculumActivity::create(['track_id' => $track->id, 'milestone_id' => $m->id, 'title' => 'The CIA Triad', 'description' => 'C.', 'type' => 'research', 'skills' => ['security_fundamentals'],
            'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1]);

        // The default file for the slug, checked against the track's skills.
        $this->artisan('orientation:import', ['slug' => 'cybersecurity'])->assertSuccessful();
        $content = app(OrientationService::class)->content($track->fresh());
        $this->assertNotEmpty($content['welcome']);
        $this->assertGreaterThanOrEqual(6, count($content['day']));
        $this->assertGreaterThanOrEqual(6, count($content['myths']));
        $this->assertSame(['rookie', 'junior', 'analyst', 'senior', 'lead'], array_column($content['ladder'], 'key'));
        $this->assertSame(['you', 'finish'], array_values(array_filter(array_column($content['ladder'], 'marker'))));
        $this->assertEqualsCanonicalizing(self::SKILLS, array_keys($content['senior']));
        foreach ($content['day'] as $d) {
            $this->assertContains($d['skill'], self::SKILLS);
            $this->assertTrue($d['chapter'] >= 1 && $d['chapter'] <= 11);
        }
        // Both myths and facts, so the game is not "always Myth".
        $this->assertContains(true, array_column($content['myths'], 'truth'));
        $this->assertContains(false, array_column($content['myths'], 'truth'));

        $this->actingAs($fellow)->get(route('curriculum.orientation'))->assertOk()
            ->assertSee('Welcome to the Security Operations Centre (the Watch Floor), Ngwa')
            ->assertSee('How one senior got to the top')
            ->assertSee('Confidence Staveley')
            ->assertSee('never touch a system without written permission', false);
    }
}
