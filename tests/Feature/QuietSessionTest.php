<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** A request from behind the page must not put back an older session: see App\Http\Middleware\StartSession. */
class QuietSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
        // While these run, another request (a form) can write the session in the database.
        Route::middleware('web')->group(function () {
            Route::any('/_t/quiet', fn () => tap(response()->json(['ok' => true]), fn () => $this->other && ($this->other)()));
            Route::any('/_t/changes', fn () => tap(response()->json(['ok' => true]), fn () => session(['active_track_id' => 7])));
            Route::get('/_t/form', fn () => tap(redirect('/_t/page'), fn () => session()->flash('success', 'Saved.')));
            Route::get('/_t/page', fn () => 'page: ' . session('success', 'nothing'));
        });
    }

    protected ?\Closure $other = null;

    /** Signed in like in a browser: one row in the table, and its number in the cookie. */
    protected function browser(): string
    {
        $user = User::factory()->create(['password' => bcrypt('password'), 'is_active' => true]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $id = session()->getId();
        $this->assertDatabaseHas('sessions', ['id' => $id, 'user_id' => $user->id]);
        $this->withCredentials()->withCookie(config('session.cookie'), $id); // requests from behind the page send the cookie too
        $this->fresh();

        return $id;
    }

    /** The next request starts from the database, like on the server. */
    protected function fresh(): static
    {
        $this->app['session']->forgetDrivers();
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('session.store');

        return $this;
    }

    public function test_the_sentence_after_a_form_survives_a_request_from_behind_the_page(): void
    {
        $this->browser();
        $this->get('/_t/form')->assertRedirect('/_t/page');
        $this->fresh()->getJson('/_t/quiet')->assertOk(); // the bubble asks just now
        $this->fresh()->postJson('/_t/quiet')->assertOk(); // and an answer is saved while typing
        $this->fresh()->get('/_t/page')->assertSee('page: Saved.');
        $this->fresh()->get('/_t/page')->assertSee('page: nothing'); // shown once, as before
    }

    public function test_it_does_not_put_back_a_session_that_was_changed_meanwhile(): void
    {
        $id = $this->browser();
        $this->other = fn () => DB::table('sessions')->where('id', $id)->update(['payload' => 'newer']);
        $this->getJson('/_t/quiet')->assertOk();
        $this->assertSame('newer', DB::table('sessions')->where('id', $id)->value('payload'));
    }

    public function test_it_does_not_bring_back_a_session_that_ended_meanwhile(): void
    {
        $id = $this->browser();
        $this->other = fn () => DB::table('sessions')->where('id', $id)->delete(); // signed out in the same moment
        $this->getJson('/_t/quiet')->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => $id]);
    }

    public function test_the_session_stays_open_and_real_changes_are_kept(): void
    {
        $id = $this->browser();
        DB::table('sessions')->where('id', $id)->update(['last_activity' => now()->subMinutes(30)->getTimestamp()]);
        $this->getJson('/_t/quiet')->assertOk();
        $this->assertGreaterThan(now()->subMinute()->getTimestamp(), DB::table('sessions')->where('id', $id)->value('last_activity'));

        $this->fresh()->postJson('/_t/changes')->assertOk();
        $this->fresh()->get('/_t/page')->assertOk();
        $this->assertSame(7, session('active_track_id'));
    }
}
