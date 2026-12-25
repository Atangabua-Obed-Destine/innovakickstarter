<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\PushService;
use App\Support\PortalMove;
use App\Support\PortalPass;
use App\Support\Portals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The website, the portal and the admin side at an address each (config/portals.php). */
class PortalAddressesTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://iks.test';
    private const APP = 'https://app.iks.test';
    private const ADMIN = 'https://admin.iks.test';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'fellow', 'mentor', 'recruiter', 'client'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function split(): void
    {
        config(['portals.site' => self::SITE, 'portals.app' => self::APP, 'portals.admin' => self::ADMIN]);
    }

    private function person(string $role, array $more = []): User
    {
        $user = User::factory()->create($more + ['role' => $role, 'password' => 'Pass-word-123', 'profile_completed_at' => now(), 'email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    /** A browser arriving at another address is a stranger there: every address keeps its own session. */
    private function elsewhere(): void
    {
        auth()->guard('web')->logoutCurrentDevice();
        $this->flushSession();
        $this->defaultCookies = [];
        $this->app['auth']->forgetGuards();
    }

    /** Pressing a link or following a script on one of our pages: the browser says so. */
    private function comeFrom(string $address, string $url)
    {
        return $this->get($url, ['Referer' => $address . '/', 'Sec-Fetch-Site' => 'same-site']);
    }

    public function test_without_the_setting_everything_stays_at_one_address(): void
    {
        $this->assertFalse(Portals::on());
        $this->assertSame('http://localhost/admin/dashboard', route('admin.dashboard'));
        $this->assertSame('http://localhost/dashboard', route('dashboard'));
        $this->get('/')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $this->actingAs($this->person('admin'))->get('/admin/fees')->assertOk()->assertDontSee('app.webmanifest')->assertDontSee('install-row');
        $this->get('http://app.iks.test/login')->assertRedirect(route('admin.dashboard'));

        config(['portals.app' => self::APP]); // one alone is not enough
        $this->assertFalse(Portals::on());
    }

    public function test_every_link_leads_to_the_address_of_its_page_also_from_a_queued_job(): void
    {
        $this->split();
        $this->assertSame(self::ADMIN . '/admin/support', route('admin.support.index'));
        $this->assertSame(self::APP . '/curriculum', route('curriculum.index'));
        $this->assertSame(self::APP . '/mentor/dashboard', route('mentor.dashboard'));
        $this->assertSame(self::APP . '/register', route('register'));
        $this->assertSame(self::APP . '/notifications', route('notifications.index'), 'For a job, a page both have is the portal\'s.');
        $this->assertSame(self::SITE . '/privacy', route('privacy'));
        $this->assertSame(self::SITE, route('home'));
        $this->assertSame(self::SITE . '/attestation/verify', route('attestation.lookup'));
        $this->get(self::ADMIN . '/login'); // the page an admin copies these from
        $this->assertSame([self::SITE . '/webhooks/whatsapp', self::SITE . '/payments/fapshi/webhook'], [route('whatsapp.webhook'), route('payments.fapshi.webhook')]);
        $this->assertSame('/curriculum', route('curriculum.index', [], false));

        $this->assertSame(self::APP . '/login', Portals::at(Portals::APP, fn () => route('login')));
        $this->assertSame(self::ADMIN . '/login', route('login'));
    }

    public function test_no_page_is_left_without_a_place(): void
    {
        $this->split();
        $both = $open = [];
        foreach (Route::getRoutes() as $route) {
            $middleware = (array) $route->getAction('middleware');
            if (!in_array('web', $middleware, true)) {
                continue;
            }
            $home = Portals::home($route);
            if (str_starts_with($route->uri(), 'admin')) {
                $this->assertSame(Portals::ADMIN, $home, $route->uri());
            }
            if ($home === Portals::BOTH) {
                $both[] = explode('/', $route->uri())[0];
                if (!in_array('auth', $middleware, true) && !in_array('guest', $middleware, true)) {
                    $open[] = $route->uri();
                }
            }
        }
        sort($open);
        // A new public page has to be given a place in Portals::PLACES: without one it would be behind the portal's address.
        $this->assertSame(['enter/{token}', 'w/{code}', 'webhooks/whatsapp'], array_values(array_unique($open)));
        $this->assertNotContains('dashboard', $both);
        $this->assertNotContains('fees', $both);
    }

    public function test_a_page_asked_for_at_the_wrong_address_moves_and_nothing_else_does(): void
    {
        $this->split();
        $this->get(self::SITE . '/admin/support?tab=whatsapp')->assertRedirect(self::ADMIN . '/admin/support?tab=whatsapp');
        $this->get(self::SITE . '/curriculum/activities/7')->assertRedirect(self::APP . '/curriculum/activities/7');
        $this->get(self::SITE . '/login')->assertRedirect(self::APP . '/login');
        $this->get(self::APP . '/admin/fellows')->assertRedirect(self::ADMIN . '/admin/fellows');
        $this->get(self::ADMIN . '/fees')->assertRedirect(self::APP . '/fees');
        $this->get(self::ADMIN . '/register')->assertRedirect(self::APP . '/register');
        $this->get(self::APP . '/privacy')->assertRedirect(self::SITE . '/privacy');
        $this->get('https://www.iks.test/')->assertRedirect(self::SITE . '/');
        $this->assertEmpty($this->get(self::SITE . '/fees')->headers->getCookies(), 'An address that only passes people on keeps no session.');

        // The first page and the shortcuts of the app that was installed from the old address: it says where the new one is.
        $moved = $this->get(self::SITE . '/dashboard')->assertOk()->assertSee('IKS has a new address')->assertSee('app.iks.test')->assertSee(self::APP . '/dashboard')->assertDontSee('/enter/', false);
        $this->assertEmpty($moved->headers->getCookies());
        $this->assertStringContainsString('no-store', $moved->headers->get('Cache-Control'));

        // The website itself, and what machines call, stays.
        $this->get(self::SITE . '/')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $this->get(self::SITE . '/privacy')->assertOk();
        $this->assertNotSame(302, $this->post(self::SITE . '/payments/fapshi/webhook')->getStatusCode());
        $this->getJson(self::SITE . '/bubble/cards')->assertUnauthorized();

        // A script, a picture or a frame is not a visit.
        $this->get(self::APP . '/privacy', ['Sec-Fetch-Mode' => 'cors'])->assertOk();
    }

    public function test_whoever_was_signed_in_at_the_old_address_goes_on_at_the_new_one_without_signing_in(): void
    {
        $this->split();
        $fellow = $this->person('fellow');
        $cookies = fn () => $this->withCookies([config('session.cookie') => session()->getId()]);

        $this->actingAs($fellow);
        $page = $cookies()->get(self::SITE . '/notifications?page=2')->assertOk()->assertSee('IKS has a new address');
        $this->assertSame(1, preg_match('~href="(https://app\.iks\.test/enter/[A-Za-z0-9]{48})"~', $page->getContent(), $m), 'A link with a pass, also for a page the app does not start with.');
        $this->elsewhere();
        $this->comeFrom(self::SITE, $m[1])->assertOk()->assertSee('Go on as ' . e($fellow->name) . '?', false)->assertSee($fellow->email)->assertSee('The portal has its own address now');
        $this->assertGuest();
        $this->post($m[1])->assertRedirect(self::APP . '/notifications?page=2');
        $this->assertAuthenticatedAs($fellow);

        // They are in already: the next old link of the same person passes without a question.
        $again = PortalPass::issue(Portals::APP, ['kind' => PortalPass::SIGN_IN, 'user' => $fellow->id], Request::create(self::SITE . '/', server: ['HTTP_USER_AGENT' => 'Symfony']));
        $this->comeFrom(self::SITE, $again)->assertRedirect(self::APP . '/dashboard');

        // An hour later the old address takes nobody along any more: they could have signed out at the new one since.
        $this->elsewhere();
        $this->actingAs($fellow)->withSession(['portal_moved' => ['at' => time() - 3600, 'remember' => false]]);
        $cookies()->get(self::SITE . '/notifications')->assertRedirect(self::APP . '/notifications');

        // Nor somebody who is blocked, nor an admin who looks at somebody else's portal.
        $this->elsewhere();
        $this->actingAs($fellow)->withSession(['impersonate_original_id' => 1]);
        $cookies()->get(self::SITE . '/notifications')->assertRedirect(self::APP . '/notifications');
        $this->elsewhere();
        $fellow->update(['is_active' => false]);
        $this->actingAs($fellow);
        $cookies()->get(self::SITE . '/notifications')->assertRedirect(self::APP . '/notifications');

        // Nor somebody who signed out at the new address: the next person on this computer opens the old bookmark.
        $this->elsewhere();
        $fellow->update(['is_active' => true]);
        $this->actingAs($fellow)->post(self::APP . '/logout')->assertRedirect(self::APP . '/login');
        $this->elsewhere();
        $this->actingAs($fellow);
        $cookies()->get(self::SITE . '/notifications')->assertRedirect(self::APP . '/notifications');
    }

    public function test_a_page_that_was_open_when_the_addresses_changed_can_still_send_its_form(): void
    {
        $this->split();
        $fellow = $this->person('fellow')->fresh();
        $before = $fellow->is_public;
        $answer = $this->actingAs($fellow)->post(self::SITE . '/profile/toggle-visibility', [], ['Referer' => self::SITE . '/profile']);
        $this->assertSame(!$before, (bool) $fellow->fresh()->is_public, 'It is saved, not moved.');
        $go = $answer->headers->get('Location');
        $this->assertStringStartsWith(self::APP . '/enter/', $go, 'And the page after it opens at the new address.');
        $said = session()->only(['success', 'status']);
        $this->assertNotEmpty($said);
        $this->elsewhere();
        $this->comeFrom(self::SITE, $go)->assertOk()->assertSee('Go on as');
        $this->post($go)->assertRedirect()->assertSessionHas(array_key_first($said), reset($said));
        $this->assertAuthenticatedAs($fellow);

        // Not for an admin who looks at somebody's portal, and an answer that leads to another company keeps its way.
        $this->elsewhere();
        $go = $this->actingAs($fellow)->withSession(['impersonate_original_id' => 1])->post(self::SITE . '/profile/toggle-visibility')->headers->get('Location');
        $this->assertStringNotContainsString('/enter/', $go);
        $this->elsewhere();
        $this->actingAs($fellow)->startSession();
        $request = Request::create(self::SITE . '/fees/x/pay', 'POST');
        $request->setLaravelSession(session()->driver());
        $request->setUserResolver(fn () => $fellow);
        $this->assertNull(PortalMove::form($request, 'https://checkout.fapshi.com/pay/1'));
        $this->assertNotNull(PortalMove::form($request, self::APP . '/fees'));
    }

    public function test_the_two_doors(): void
    {
        $this->split();
        $this->get(self::APP . '/')->assertRedirect(self::APP . '/login');
        $this->get(self::ADMIN . '/')->assertRedirect(self::ADMIN . '/login');
        $this->get(self::APP . '/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertSee('Apply now')->assertSee('Put IKS on your phone')
            ->assertSee(self::APP . '/app.webmanifest')->assertDontSee('admin-192');
        $this->get(self::ADMIN . '/login')->assertOk()->assertDontSee('Apply now')->assertSee('Put IKS Admin on your phone')
            ->assertSee(self::ADMIN . '/app.webmanifest')->assertSee('admin-192')->assertSee(self::APP . '/login');
        $this->get(self::ADMIN . '/admin/fees')->assertRedirect(self::ADMIN . '/login');
        $this->get(self::APP . '/fees')->assertRedirect(self::APP . '/login');
    }

    public function test_signing_in_at_the_right_door(): void
    {
        $this->split();
        $admin = $this->person('admin');
        $this->get(self::ADMIN . '/admin/fees');
        $this->post(self::ADMIN . '/login', ['email' => $admin->email, 'password' => 'Pass-word-123'])->assertRedirect(self::ADMIN . '/admin/fees');
        $this->get(self::ADMIN . '/')->assertRedirect(self::ADMIN . '/admin/dashboard');
        $this->get(self::ADMIN . '/admin/fees')->assertOk()->assertSee('install-row')->assertSee('Install IKS Admin')->assertSee(self::ADMIN . '/app.webmanifest');
        $this->get(self::ADMIN . '/notifications')->assertOk();
        $this->post(self::ADMIN . '/logout')->assertRedirect(self::ADMIN . '/login');
        $this->assertGuest();
        $this->get(self::ADMIN . '/login')->assertSee('You are signed out.');
    }

    public function test_whoever_signs_in_at_the_other_door_arrives_signed_in_at_their_own(): void
    {
        $this->split();
        $admin = $this->person('admin');
        $fellow = $this->person('fellow');

        $go = $this->post(self::APP . '/login', ['email' => $admin->email, 'password' => 'Pass-word-123', 'remember' => 1])->headers->get('Location');
        $this->assertStringStartsWith(self::ADMIN . '/enter/', $go);
        $this->assertGuest();
        $this->elsewhere();
        $in = $this->comeFrom(self::APP, $go)->assertRedirect(self::ADMIN . '/admin/dashboard');
        $this->assertAuthenticatedAs($admin);
        $this->assertTrue(collect($in->headers->getCookies())->contains(fn ($c) => str_starts_with($c->getName(), '__Host-remember_web')), '"Keep me signed in" goes along.');

        $this->elsewhere();
        $go = $this->post(self::ADMIN . '/login', ['email' => $fellow->email, 'password' => 'Pass-word-123'])->headers->get('Location');
        $this->assertStringStartsWith(self::APP . '/enter/', $go);
        $this->elsewhere();
        $this->comeFrom(self::ADMIN, $go)->assertRedirect(self::APP . '/dashboard');
        $this->assertAuthenticatedAs($fellow);

        // An admin who followed an old link to a page both sides have finds that page, not only the first one.
        $this->elsewhere();
        $this->get(self::APP . '/notifications')->assertRedirect(self::APP . '/login');
        $go = $this->post(self::APP . '/login', ['email' => $admin->email, 'password' => 'Pass-word-123'])->headers->get('Location');
        $this->elsewhere();
        $this->comeFrom(self::APP, $go)->assertRedirect(self::ADMIN . '/notifications');
    }

    public function test_the_pass_works_once_for_a_minute_at_one_address_in_one_browser(): void
    {
        $this->split();
        $admin = $this->person('admin');
        $request = Request::create(self::APP . '/login', 'POST', server: ['HTTP_USER_AGENT' => 'Symfony']);
        $pass = fn () => PortalPass::issue(Portals::ADMIN, ['kind' => PortalPass::SIGN_IN, 'user' => $admin->id], $request);
        $refused = function (string $url, array $headers = []) {
            $this->get($url, $headers + ['Referer' => self::APP . '/login', 'Sec-Fetch-Site' => 'same-site'])->assertRedirect();
            $this->assertGuest();
        };

        $url = $pass();
        $this->comeFrom(self::APP, $url)->assertRedirect(self::ADMIN . '/admin/dashboard');
        $this->elsewhere();
        $refused($url);

        $url = $pass();
        $this->travel(61)->seconds();
        $refused($url);

        $refused($pass(), ['User-Agent' => 'Somebody else']);
        $refused($pass(), ['Sec-Fetch-Site' => 'cross-site']); // a link on another site
        $refused(str_replace(self::ADMIN, self::APP, $pass()));
        $refused(self::ADMIN . '/enter/' . str_repeat('a', 48));

        // A link in a message, or a browser that does not say where a visit comes from: the person is asked, and then it works.
        foreach ([['Sec-Fetch-Site' => 'none'], [], ['Sec-Fetch-Site' => 'same-site', 'Referer' => 'https://shop.pos.iks.test/']] as $headers) {
            $url = $pass();
            $this->get($url, $headers)->assertOk()->assertSee('Go on as ' . e($admin->name) . '?', false)->assertSee($url);
            $this->assertGuest();
        }
        // A link to it on one of our own pages is no "yes": only the form on the question page is.
        $this->get($url, ['Referer' => self::ADMIN . '/x', 'Sec-Fetch-Site' => 'same-origin'])->assertOk()->assertSee('Go on as');
        $this->post($url)->assertRedirect(self::ADMIN . '/admin/dashboard');
        $this->assertAuthenticatedAs($admin);

        // Somebody else is signed in here: they are not replaced without a word, not even from our own sign-in page.
        $this->elsewhere();
        $other = $this->person('admin');
        $this->actingAs($other);
        $this->comeFrom(self::APP, $pass())->assertOk()->assertSee('you are signed in here as ' . $other->email);
        $this->assertAuthenticatedAs($other);
        $this->elsewhere();

        // Opening the question again and again does not keep a pass alive.
        $url = $pass();
        $this->get($url)->assertOk();
        $this->travel(170)->seconds();
        $this->get($url)->assertOk();
        $this->travel(20)->seconds();
        $refused($url);

        $url = $pass();
        $admin->update(['is_active' => false]);
        $refused($url);
    }

    public function test_an_admin_looks_at_the_portal_as_a_fellow_and_stays_signed_in_at_their_own_address(): void
    {
        $this->split();
        $admin = $this->person('admin');
        $fellow = $this->person('fellow', ['remember_token' => 'stays-the-same']);

        $go = $this->actingAs($admin)->post(self::ADMIN . "/admin/fellows/{$fellow->id}/impersonate")->headers->get('Location');
        $this->assertStringStartsWith(self::APP . '/enter/', $go);
        $this->assertAuthenticatedAs($admin);
        $this->assertFalse(session()->has('impersonate_original_id'), 'The admin\'s own session is left alone.');

        $this->elsewhere();
        $this->comeFrom(self::ADMIN, $go)->assertRedirect(self::APP . '/dashboard')->assertSessionHas('impersonate_original_id', $admin->id);
        $this->assertAuthenticatedAs($fellow);
        $this->post(self::APP . '/leave-impersonation')->assertRedirect(self::ADMIN . "/admin/fellows/{$fellow->id}");
        $this->assertGuest();
        $this->assertSame('stays-the-same', $fellow->fresh()->remember_token, 'The fellow stays signed in on their own phone.');

        // "Sign out" while looking ends only the look as well, and so does the end of the admin's own sign-in.
        $this->elsewhere();
        $look = function () use ($admin, $fellow) {
            $this->actingAs($admin);
            $go = $this->post(self::ADMIN . "/admin/fellows/{$fellow->id}/impersonate")->headers->get('Location');
            $this->elsewhere();
            $this->comeFrom(self::ADMIN, $go);
            $this->assertAuthenticatedAs($fellow);
        };
        $look();
        $this->post(self::APP . '/logout')->assertRedirect(self::ADMIN . "/admin/fellows/{$fellow->id}");
        $this->assertGuest();
        $this->assertSame('stays-the-same', $fellow->fresh()->remember_token);

        // Nobody opens an admin's account like this, and a pass of somebody who is no admin any more is worth nothing.
        $this->elsewhere();
        $this->actingAs($admin)->post(self::ADMIN . '/admin/fellows/' . $this->person('admin')->id . '/impersonate')->assertSessionHas('error');
        $go = $this->post(self::ADMIN . "/admin/fellows/{$fellow->id}/impersonate")->headers->get('Location');
        $admin->syncRoles(['mentor']);
        $admin->update(['role' => 'mentor']);
        $this->elsewhere();
        $this->comeFrom(self::ADMIN, $go)->assertRedirect(self::APP . '/login');
        $this->assertGuest();
    }

    public function test_the_look_ends_with_the_admins_own_sign_in(): void
    {
        config(['session.driver' => 'database']); // as on the server
        $this->split();
        $admin = $this->person('admin');
        $fellow = $this->person('fellow');
        $this->actingAs($admin);
        $go = $this->post(self::ADMIN . "/admin/fellows/{$fellow->id}/impersonate")->headers->get('Location');
        $theirs = fn () => \DB::table('sessions')->where('user_id', $admin->id);
        $this->assertSame(1, $theirs()->count());
        $this->elsewhere();
        $this->comeFrom(self::ADMIN, $go)->assertRedirect(self::APP . '/dashboard');

        $theirs()->update(['last_activity' => 5]);
        $this->get(self::APP . '/notifications')->assertOk();
        $this->assertGreaterThan(5, $theirs()->value('last_activity'), 'While they look, they stay signed in at their own address.');

        $theirs()->delete(); // they signed out there
        $this->get(self::APP . '/notifications')->assertRedirect(self::ADMIN . '/admin/fellows');
        $this->assertGuest();
    }

    public function test_two_apps_to_install(): void
    {
        $this->split();
        $app = $this->get(self::APP . '/app.webmanifest')->assertOk()->json();
        $admin = $this->get(self::ADMIN . '/app.webmanifest')->assertOk()->json();
        $this->assertSame(['IKS', 'IKS Admin'], [$app['short_name'], $admin['short_name']]);
        foreach ([[self::APP, $app], [self::ADMIN, $admin]] as [$base, $m]) {
            $this->assertSame([$base . '/', $base . '/'], [$m['id'], $m['scope']]);
            foreach ([$m['start_url'], ...array_column($m['shortcuts'], 'url'), ...array_column($m['icons'], 'src')] as $url) {
                $this->assertStringStartsWith($base . '/', $url, 'Outside the scope it would not install, or open in the browser.');
            }
            foreach ($m['icons'] as $icon) {
                $file = public_path('pwa/' . basename(parse_url($icon['src'], PHP_URL_PATH)));
                $this->assertSame($icon['sizes'], implode('x', array_slice(getimagesize($file), 0, 2)));
            }
        }
        $this->assertNotSame(array_column($app['icons'], 'src'), array_map(fn ($u) => str_replace(self::ADMIN, self::APP, $u), array_column($admin['icons'], 'src')));

        $this->get(self::APP . '/sw.js')->assertOk()->assertSee("addEventListener('fetch'", false)->assertDontSee('admin|recruiter', false);
        $this->get(self::ADMIN . '/sw.js')->assertOk()->assertSee("addEventListener('fetch'", false)->assertSee('admin-192', false);
        $this->get(self::ADMIN . '/offline')->assertOk()->assertSee('The admin pages need the internet');
        $this->get(self::APP . '/offline')->assertOk()->assertSee('Lessons and practice need the internet');

        // Pressing the icon for long offers pages this person can open.
        foreach (['fellow' => 'today/next', 'mentor' => 'mentor/', 'recruiter' => 'recruiter/', 'client' => 'notifications'] as $for => $path) {
            $urls = array_column($this->get(self::APP . '/app.webmanifest?for=' . $for)->assertOk()->json('shortcuts'), 'url');
            $this->assertNotEmpty($urls);
            $this->assertTrue(collect($urls)->contains(fn ($u) => str_contains($u, $path)), $for . ': ' . implode(', ', $urls));
        }
        $this->actingAs($this->person('mentor'))->get(self::APP . '/notifications')->assertSee(self::APP . '/app.webmanifest?for=mentor');
        $this->elsewhere();

        // The website's address: nothing to install, and the old worker leaves every page alone but still shows reminders.
        $this->get(self::SITE . '/app.webmanifest')->assertNotFound();
        $this->get(self::SITE . '/sw.js')->assertOk()->assertDontSee("addEventListener('fetch'", false)->assertSee("addEventListener('push'", false)->assertDontSee('unregister', false);
    }

    public function test_one_phone_gets_one_reminder(): void
    {
        config(['pwa.push.public_key' => 'k', 'pwa.push.private_key' => 'k', 'pwa.enabled' => true]);
        $sent = [];
        $push = new class($sent) extends PushService {
            public function __construct(public array &$sent) {}

            protected function deliver(\Illuminate\Support\Collection $subs, string $payload): array
            {
                foreach ($subs as $s) {
                    $this->sent[$s->endpoint] = json_decode($payload, true)['url'];
                }

                return $subs->mapWithKeys(fn ($s) => [$s->endpoint_hash => 'sent'])->all();
            }
        };
        $this->app->instance(PushService::class, $push);
        $fellow = $this->person('fellow');
        $keys = ['p256dh' => 'a', 'auth' => 'b'];
        $android = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 Chrome/159.0.0.0 Mobile Safari/537.36';
        $push->subscribe($fellow, ['endpoint' => 'https://push.test/old-phone', 'keys' => $keys], $android);
        $push->subscribe($fellow, ['endpoint' => 'https://push.test/old-laptop', 'keys' => $keys], 'Mozilla/5.0 (Windows NT 10.0) Firefox/162.0');

        $this->split();
        $push->send($fellow, 'T', 'B', route('dashboard'));
        $this->assertSame(array_fill_keys(['https://push.test/old-phone', 'https://push.test/old-laptop'], self::SITE . '/dashboard'), $push->sent,
            'A phone that agreed at the website\'s address opens only links to that address.');

        $push->sent = [];
        $this->get(self::APP . '/login');
        $push->subscribe($fellow, ['endpoint' => 'https://push.test/new-phone', 'keys' => $keys], str_replace('159', '161', $android));
        $this->assertSame(['https://push.test/new-phone', 'https://push.test/old-laptop'], PushSubscription::orderBy('endpoint')->pluck('endpoint')->all());
        $push->send($fellow, 'T', 'B', route('dashboard'));
        $this->assertSame(self::APP . '/dashboard', $push->sent['https://push.test/new-phone']);
        $this->assertCount(2, $push->sent);
    }

    public function test_links_for_somebody_who_works_at_another_address(): void
    {
        $this->split();
        $admin = $this->person('admin');
        $fellow = $this->person('fellow');
        $this->actingAs($admin)->get(self::ADMIN . '/admin/fees');

        // What an admin makes for a fellow leads to the portal, whatever page the admin is on.
        $n = Notification::create(['user_id' => $fellow->id, 'type' => 'system', 'title' => 'T', 'message' => 'M', 'action_url' => 'http://iks.test/curriculum?a=1#b']);
        $this->assertSame(self::APP . '/curriculum?a=1#b', $n->fresh()->action_url);
        $mine = Notification::create(['user_id' => $admin->id, 'type' => 'system', 'title' => 'T', 'message' => 'M', 'action_url' => self::APP . '/notifications']);
        $this->assertSame(self::ADMIN . '/notifications', $mine->fresh()->action_url, 'A page both have opens where the reader is.');
        $away = Notification::create(['user_id' => $fellow->id, 'type' => 'system', 'title' => 'T', 'message' => 'M', 'action_url' => 'https://example.org/iks.test']);
        $this->assertSame('https://example.org/iks.test', $away->fresh()->action_url);
        $event = \App\Models\TrackFeedEvent::make(['url' => self::ADMIN . '/certificates/' . \Illuminate\Support\Str::uuid()]);
        $this->assertStringStartsWith(self::ADMIN . '/certificates/', $event->url);
        $link = $this->post(self::ADMIN . "/admin/fellows/{$fellow->id}/password-link");
        $this->assertStringContainsString(self::APP . '/reset-password/', json_encode(session()->all(), JSON_UNESCAPED_SLASHES), 'The link for a new password.');
        $this->assertLessThan(400, $link->getStatusCode());
        Password::sendResetLink(['email' => $admin->email], function ($user, $token) {
            $this->assertStringStartsWith(self::ADMIN . '/reset-password/', (new \Illuminate\Auth\Notifications\ResetPassword($token))->toMail($user)->actionUrl);
        });

        $this->assertSame(self::SITE . '/#tracks', Portals::forReader(self::SITE . '/#tracks'), 'The landing page stays the landing page.');

        // Reading a stored link leaves the page that is being shown alone.
        $here = $this->get(self::ADMIN . "/admin/fellows/{$fellow->id}")->baseRequest ?? request();
        Portals::forReader(self::ADMIN . '/admin/fellows/' . $admin->id);
        $this->assertSame((string) $fellow->id, (string) (is_object($u = request()->route('user')) ? $u->getKey() : $u));

        // A page that is missing: "Open my portal" stays at the address where they are signed in.
        $this->get(self::ADMIN . '/admin/nothing-here')->assertNotFound()->assertDontSee(self::APP . '/dashboard');
    }

    public function test_work_that_was_only_in_the_browser_comes_along_once(): void
    {
        $this->split();
        $page = $this->get(self::SITE . '/carry')->assertOk()->assertHeader('Content-Security-Policy', 'frame-ancestors ' . self::APP)->assertSee('postMessage');
        $this->assertEmpty($page->headers->getCookies());
        $this->get(self::APP . '/carry')->assertNotFound();
        $this->get(self::APP . '/login')->assertSee('iks-carried')->assertSee('The portal has its own address now');
        $this->get(self::ADMIN . '/login')->assertDontSee('iks-carried')->assertDontSee('has its own address now');
        $this->travelTo(\Carbon\Carbon::parse(config('portals.new_until')));
        $this->get(self::APP . '/login')->assertDontSee('iks-carried')->assertDontSee('has its own address now');

        config(['portals.app' => null]);
        $this->get(self::SITE . '/carry')->assertNotFound();
    }

    public function test_the_sign_in_cookie_belongs_to_one_address(): void
    {
        $this->split();
        $names = fn (string $url) => collect($this->get($url)->headers->getCookies())->map(fn ($c) => [$c->getName(), $c->getDomain(), $c->isSecure()])->keyBy(0);
        $app = $names(self::APP . '/login');
        $this->assertSame(['__Host-iks-session', null, true], $app['__Host-iks-session']);

        // "Keep me signed in" as well: a shop below innovakickstarter.com can plant a cookie, but not under this name.
        $fellow = $this->person('fellow', ['remember_token' => str_repeat('r', 60)]);
        $name = auth()->guard('web')->getRecallerName();
        $value = $fellow->id . '|' . $fellow->remember_token . '|' . $fellow->password;
        $this->withCookies([$name => $value])->get(self::APP . '/notifications')->assertRedirect(self::APP . '/login');
        $this->elsewhere();
        $key = app('encrypter')->getKey();
        $sealed = app('encrypter')->encrypt(\Illuminate\Cookie\CookieValuePrefix::create($name, $key) . $value, false);
        $this->withUnencryptedCookies(['__Host-' . $name => $sealed])->get(self::APP . '/notifications')->assertOk();
        $this->assertAuthenticatedAs($fellow);
        $this->elsewhere();
        $in = $names(self::APP . '/login');
        $this->assertFalse($in->has($name));
        $out = $this->post(self::APP . '/login', ['email' => $fellow->email, 'password' => 'Pass-word-123', 'remember' => 1]);
        $sent = collect($out->headers->getCookies())->keyBy(fn ($c) => $c->getName());
        $this->assertFalse($sent->has($name));
        $this->assertTrue($sent['__Host-' . $name]->isSecure() && $sent['__Host-' . $name]->isHttpOnly() && $sent['__Host-' . $name]->getPath() === '/' && $sent['__Host-' . $name]->getDomain() === null);
    }

    public function test_signing_out_ends_what_the_same_browser_has_open_at_the_other_addresses(): void
    {
        config(['session.driver' => 'database']);
        $this->split();
        $fellow = $this->person('fellow');
        $open = fn (string $id, string $agent, string $ip) => \DB::table('sessions')->insert(['id' => $id, 'user_id' => $fellow->id, 'user_agent' => $agent, 'ip_address' => $ip, 'payload' => '', 'last_activity' => time()]);
        $left = fn () => \DB::table('sessions')->where('user_id', $fellow->id)->orderBy('id')->pluck('id')->all();

        $open('a-same', 'Symfony', '127.0.0.1');
        $open('b-other-phone', 'Another', '127.0.0.1');
        $open('c-other-place', 'Symfony', '10.9.8.7');
        $this->actingAs($fellow)->post(self::APP . '/logout')->assertRedirect(self::APP . '/login');
        $this->assertSame(['b-other-phone', 'c-other-place'], $left());

        // In a page that was open before the change: a phone may have got another internet address since.
        $this->elsewhere();
        $this->actingAs($fellow)->post(self::SITE . '/logout');
        $this->assertSame(['b-other-phone'], $left());
    }

    public function test_only_our_own_page_can_sign_somebody_out_with_an_old_token(): void
    {
        $this->split();
        $fellow = $this->person('fellow', ['remember_token' => 'stays-the-same']);
        $this->app['env'] = 'local'; // forms are checked, as for people
        foreach ([['Sec-Fetch-Site' => 'same-site'], ['Origin' => 'https://shop.pos.iks.test'], []] as $headers) {
            $this->actingAs($fellow)->post(self::APP . '/logout', [], $headers);
            $this->assertAuthenticatedAs($fellow);
            $this->assertSame('stays-the-same', $fellow->fresh()->remember_token);
        }
        foreach ([['Sec-Fetch-Site' => 'same-origin'], ['Origin' => self::APP]] as $headers) {
            $this->actingAs($fellow)->post(self::APP . '/logout', [], $headers)->assertRedirect(self::APP . '/login');
            $this->assertGuest();
        }
        $this->app['env'] = 'testing';
    }

    public function test_a_page_that_is_still_open_at_the_old_address_gets_links_it_can_use(): void
    {
        $this->split();
        Route::get('/_links', fn () => response()->json(['one' => route('dashboard'), 'two' => route('admin.fees.index'), 'text' => 'naïve app']))->middleware('web');
        $this->getJson(self::SITE . '/_links')->assertExactJson(['one' => self::SITE . '/dashboard', 'two' => self::SITE . '/admin/fees', 'text' => 'naïve app']);
        $this->getJson(self::APP . '/_links')->assertExactJson(['one' => self::APP . '/dashboard', 'two' => self::ADMIN . '/admin/fees', 'text' => 'naïve app']);
    }

    public function test_switching_off_again_leaves_no_link_to_an_address_that_is_gone(): void
    {
        $fellow = $this->person('fellow');
        $make = fn (string $url) => Notification::create(['user_id' => $fellow->id, 'type' => 'system', 'title' => 'T', 'message' => 'M', 'action_url' => $url]);
        $n = $make('https://app.localhost/help?a=1#b');
        $this->actingAs($fellow)->get('/notifications')->assertOk();
        $this->assertSame('http://localhost/help?a=1#b', $n->fresh()->action_url);
        $this->assertSame('https://app.example.org/x', $make('https://app.example.org/x')->fresh()->action_url);
        $this->assertSame('http://localhost/help', $make('http://localhost/help')->fresh()->action_url);

        // One phone, one reminder, on the way back too.
        $push = app(PushService::class);
        $phone = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 Chrome/161.0.0.0 Mobile Safari/537.36';
        $push->subscribe($fellow, ['endpoint' => 'https://push.test/new', 'keys' => ['p256dh' => 'a', 'auth' => 'b']], $phone)->update(['address' => 'app.localhost']);
        $push->subscribe($fellow, ['endpoint' => 'https://push.test/old', 'keys' => ['p256dh' => 'a', 'auth' => 'b']], $phone);
        $this->assertSame(['https://push.test/old'], PushSubscription::pluck('endpoint')->all());
        $push->subscribe($fellow, ['endpoint' => 'https://push.test/second-browser', 'keys' => ['p256dh' => 'a', 'auth' => 'b']], $phone);
        $this->assertSame(2, PushSubscription::count(), 'While it was never on, nothing is tidied away.');
    }
}
