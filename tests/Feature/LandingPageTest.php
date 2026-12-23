<?php

namespace Tests\Feature;

use App\Models\AdminSetting;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    protected function chapter(Track $track, int $order, string $title, array $activities, ?array $pathways = null): void
    {
        $m = TrackMilestone::create(['track_id' => $track->id, 'title' => $title, 'description' => 'C.', 'sequence_order' => $order, 'pathways' => $pathways, 'is_active' => true]);
        foreach ($activities as $i => [$name, $type]) {
            TrackCurriculumActivity::create(['track_id' => $track->id, 'milestone_id' => $m->id, 'title' => $name, 'description' => 'L.', 'instructions' => 'Do it.',
                'type' => $type, 'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'sequence_order' => $i + 1]);
        }
    }

    protected function dataScience(): Track
    {
        $track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $this->chapter($track, 1, 'Python Basics', [['Lists and Loops', 'research'], ['Project: Sales Calculator', 'project']]);
        $this->chapter($track, 2, 'First Predictions', [['Mock Interview: Models', 'mock_interview'], ['Project: Who Will Pay Back?', 'project']], ['ml']);
        $this->chapter($track, 3, 'Job-Ready', [['Project: The Client Brief', 'project']]);
        $this->chapter($track, 4, 'Empty Chapter', []);

        return $track;
    }

    public function test_the_page_is_built_from_the_real_curriculum(): void
    {
        $this->dataScience();

        $page = $this->get('/')->assertOk()
            ->assertSee('id="track-data-science"', false)
            ->assertSee('Sales Calculator')->assertDontSee('Project: Sales Calculator')
            ->assertSee('Who Will Pay Back?')
            ->assertDontSee('Empty Chapter')
            ->assertDontSee('track-cloud-engineering');

        $track = $page->viewData('tracks')[0];
        $this->assertSame(['Python Basics'], $track['start']);
        $this->assertSame(['Job-Ready'], $track['finish']);
        $this->assertSame(['First Predictions'], collect($track['roads'])->firstWhere('name', 'Machine Learning')['chapters']);
        $this->assertSame([5, 3], [$track['activities'], $track['projects']]);
        $this->assertSame(5, $page->viewData('activityTotal'));
        $this->assertCount(3, $page->viewData('board'));
        $this->assertContains('Mock interview', array_column($page->viewData('feed'), 'kind'));
    }

    public function test_the_page_stays_free_of_clutter_and_dead_links(): void
    {
        $this->dataScience();
        AdminSetting::set('attestation_org_email', 'hello@example.test');

        $html = $this->get('/')->assertOk()
            ->assertSee('Apply as a fellow')->assertSee('There is no fixed price')
            ->assertSee(route('attestation.lookup'), false)->assertSee('mailto:hello@example.test', false)
            ->getContent();

        $this->assertStringNotContainsString('fully online', $html);
        $this->assertDoesNotMatchRegularExpression('/href="#"/', $html);
        preg_match_all('/href="#([a-z][\w-]*)"/', $html, $links);
        foreach (array_unique($links[1]) as $id) {
            $this->assertStringContainsString("id=\"{$id}\"", $html, "Nothing on the page is called #{$id}.");
        }
        preg_match_all('/data-track="([\w-]+)"/', $html, $opens);
        foreach (array_unique($opens[1]) as $slug) {
            $this->assertStringContainsString("id=\"track-{$slug}\"", $html);
        }
        // every moving part has its own pause button
        $this->assertSame(4, substr_count($html, 'aria-label="Pause '));
        // the email box has no name, so an address never ends up in a link or a log
        $this->assertDoesNotMatchRegularExpression('/<input type="email"[^>]*\sname=/', $html);
    }

    public function test_someone_signed_in_is_sent_to_the_portal_instead_of_the_form(): void
    {
        $this->dataScience();

        $this->actingAs(User::factory()->create())->get('/')->assertOk()
            ->assertSee('Open my portal')->assertDontSee('Apply as a fellow')->assertDontSee('Enter your email');
    }

    public function test_the_page_opens_even_before_any_track_exists(): void
    {
        $this->get('/')->assertOk()->assertSee('Your tech internship, done like a real job');
    }
}
