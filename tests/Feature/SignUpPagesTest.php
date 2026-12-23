<?php

namespace Tests\Feature;

use App\Models\AdminSetting;
use App\Models\FellowTrack;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SignUpPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function trackWithLessons(string $slug, string $name): Track
    {
        $track = Track::create(['name' => $name, 'slug' => $slug, 'category' => 'technical', 'description' => $name, 'is_active' => true]);
        $m = TrackMilestone::create(['track_id' => $track->id, 'title' => 'Chapter 1', 'description' => 'C.', 'sequence_order' => 1]);
        TrackCurriculumActivity::create(['track_id' => $track->id, 'milestone_id' => $m->id, 'title' => 'Lesson 1', 'description' => 'L.',
            'instructions' => 'Do it.', 'type' => 'research', 'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'sequence_order' => 1]);

        return $track;
    }

    public function test_sign_up_page_has_no_old_tracks_dead_links_or_fake_buttons(): void
    {
        $html = $this->get(route('register'))->assertOk()
            ->assertSee('Create your account')
            ->assertSee('Any fee is agreed')
            ->getContent();

        foreach (['Full-Stack, Product, Design', 'No credit card', 'Talent Marketplace', 'Google', 'GitHub', 'Terms of Service'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, "The sign-up page still says '{$gone}'.");
        }
        $this->assertDoesNotMatchRegularExpression('/href="#"/', $html);
    }

    public function test_login_page_explains_a_forgotten_password_and_has_no_fake_buttons(): void
    {
        AdminSetting::set('attestation_org_email', 'help@example.test');

        $html = $this->get(route('login'))->assertOk()
            ->assertSee('Forgot password?')
            ->assertSee(route('password.request'), false)
            ->getContent();

        // Until emails leave the server, the team sends the private link.
        $this->get(route('password.request'))->assertOk()->assertSee('mailto:help@example.test', false)->assertDontSee('name="email"', false);

        foreach (['Google', 'GitHub', 'Talent Marketplace', 'System Design'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, "The login page still says '{$gone}'.");
        }
        $this->assertDoesNotMatchRegularExpression('/href="#"/', $html);
    }

    public function test_fellows_are_offered_only_tracks_with_lessons(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Role::findOrCreate('fellow');
        $fellow = User::factory()->create(['role' => 'fellow']);
        $fellow->assignRole('fellow');

        $ds = $this->trackWithLessons('data-science', 'Data Science');
        $empty = Track::create(['name' => 'Digital Marketing', 'slug' => 'digital-marketing', 'category' => 'non-technical', 'description' => 'M.', 'is_active' => true]);

        $this->assertEquals([$ds->id], Track::openForEnrollment()->pluck('id')->all());

        $this->actingAs($fellow)->get(route('tracks.select'))->assertOk()
            ->assertSee('Data Science')->assertDontSee('Digital Marketing');

        $this->actingAs($fellow)->post(route('tracks.enroll'), ['track_id' => $empty->id])
            ->assertSessionHas('error');
        $this->assertSame(0, FellowTrack::where('fellow_id', $fellow->id)->count());

        $this->actingAs($fellow)->post(route('tracks.enroll'), ['track_id' => $ds->id]);
        $this->assertSame(1, FellowTrack::where('fellow_id', $fellow->id)->where('track_id', $ds->id)->count());
    }
}
