<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Readiness\AppTester;
use App\Models\Readiness\Member;
use App\Models\Readiness\Programme;
use App\Models\User;
use App\Services\Readiness\ReadinessService;
use App\Support\Portals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin: client readiness programmes — create a programme, add people (new client accounts
 * or existing users such as fellows who test), set roles and flags, confirm Play testers,
 * and set the exit criteria. Training, testing, reports and sign-off live on the programme's pages.
 */
class ReadinessAdminController extends Controller
{
    public function __construct(private ReadinessService $service) {}

    public function index(): View
    {
        return view('admin.readiness.index', ['programmes' => Programme::withCount(['members', 'roles', 'reports'])->latest()->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:160', 'client_name' => 'required|string|max:160',
            'slug' => 'nullable|alpha_dash|max:80|unique:readiness_programmes,slug', 'description' => 'nullable|string|max:3000', 'launch_target_on' => 'nullable|date',
        ]);
        $programme = Programme::create($data + ['slug' => $data['slug'] ?? Str::slug($data['name']), 'status' => 'draft', 'created_by' => $request->user()->id]);

        return redirect()->route('admin.readiness.show', $programme)->with('success', 'Programme created. Import its content, add people, then set it to Active.');
    }

    public function show(Request $request, Programme $programme): View
    {
        $members = Member::with('user', 'role')->where('programme_id', $programme->id)->orderBy('status')->orderBy('organisation')->get();
        $testers = AppTester::whereIn('member_id', $members->pluck('id'))->get()->groupBy('member_id');

        return view('admin.readiness.show', [
            'programme' => $programme, 'members' => $members, 'testers' => $testers,
            'roles' => $programme->roles()->where('is_active', true)->withCount(['modules', 'checklist'])->with(['modules' => fn ($q) => $q->withCount('questions')])->get(),
            'apps' => $programme->apps()->withCount('tasks')->get(),
            'components' => $programme->components()->get(), 'milestones' => $programme->milestones()->get(),
            'readiness' => $members->mapWithKeys(fn ($m) => [$m->id => $this->service->memberReadiness($m)]),
            'exit' => $programme->setting('exit'), 'sla' => $programme->setting('sla_days'), 'pay' => $programme->setting('payments'),
            'setup' => $this->service->setupStatus($programme),
        ]);
    }

    public function update(Request $request, Programme $programme): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:160', 'client_name' => 'required|string|max:160', 'description' => 'nullable|string|max:3000',
            'status' => ['required', Rule::in(array_keys(Programme::STATUSES))], 'launch_target_on' => 'nullable|date',
            'exit.max_open_s1' => 'required|integer|min:0|max:99', 'exit.max_open_s2' => 'required|integer|min:0|max:99',
            'exit.min_ready_percent' => 'required|integer|min:0|max:100',
            'sla.s1' => 'nullable|integer|min:1|max:60', 'sla.s2' => 'nullable|integer|min:1|max:60', 'sla.s3' => 'nullable|integer|min:1|max:90', 'sla.incident_report' => 'required|integer|min:1|max:30',
            'pay.min' => 'required|integer|min:1', 'pay.max' => 'required|integer|gte:pay.min', 'pay.max_per_tester' => 'required|integer|gte:pay.max',
            'areas' => 'nullable|string|max:2000', 'help_contact' => 'nullable|string|max:300',
        ]);
        $settings = $programme->settings ?? [];
        $settings['exit'] = [
            'max_open_s1' => (int) $data['exit']['max_open_s1'], 'max_open_s2' => (int) $data['exit']['max_open_s2'],
            'min_ready_percent' => (int) $data['exit']['min_ready_percent'],
            's3_need_workaround' => $request->boolean('exit.s3_need_workaround'), 'payments_settled' => $request->boolean('exit.payments_settled'),
            'must_changes_done' => $request->boolean('exit.must_changes_done'),
        ];
        $settings['sla_days'] = ['s1' => $data['sla']['s1'] ?? null, 's2' => $data['sla']['s2'] ?? null, 's3' => $data['sla']['s3'] ?? null, 's4' => null, 'incident_report' => (int) $data['sla']['incident_report']];
        $settings['payments'] = array_map('intval', $data['pay']);
        $settings['help_contact'] = trim((string) ($data['help_contact'] ?? ''));
        $settings['areas'] = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($data['areas'] ?? '')))));
        $programme->update(collect($data)->only(['name', 'client_name', 'description', 'status', 'launch_target_on'])->all() + ['settings' => $settings]);

        return back()->with('success', 'Programme saved.');
    }

    /** Add a person: an existing account by email (e.g. a fellow tester), or a new client account with a temporary password. */
    public function addMember(Request $request, Programme $programme): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|max:255', 'phone' => 'nullable|string|max:30',
            'organisation' => 'nullable|string|max:120', 'role_id' => ['nullable', Rule::exists('readiness_roles', 'id')->where('programme_id', $programme->id)],
            'play_email' => 'nullable|email|max:255',
        ]);
        $flags = collect(Member::FLAGS)->mapWithKeys(fn ($f) => [$f => $request->boolean($f)])->all();
        [$user, $password, $error] = $this->enrol($programme, $data, $flags);
        if ($error) {
            return back()->withErrors(['email' => $error]);
        }
        if ($password) {
            // Shown once so the admin can send it (e.g. on WhatsApp). The person should change it after logging in.
            return back()->with('success', "Account created for {$user->name}.")->with('credentials', [
                'name' => $user->name, 'email' => $user->email, 'password' => $password, 'url' => Portals::at(Portals::APP, fn () => route('login')),
            ]);
        }

        return back()->with('success', "{$user->name} (existing " . $user->role->label() . ' account) added to the programme.');
    }

    /**
     * Add many people at once: one person per line, "Name, email, phone, organisation, role key, flags, Play email".
     * Flags are words separated by spaces (tester trainer signatory finance stakeholder). Empty fields are fine.
     */
    public function addMany(Request $request, Programme $programme): RedirectResponse
    {
        $request->validate(['people' => 'required|string|max:50000']);
        $roles = $programme->roles()->where('is_active', true)->get()->keyBy(fn ($r) => Str::lower($r->key));
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $request->input('people')))));
        if (count($lines) > 200) {
            return back()->withErrors(['people' => 'At most 200 people at a time.'])->withInput();
        }
        $created = []; $added = []; $problems = [];
        foreach ($lines as $n => $line) {
            if (str_starts_with($line, '#') || preg_match('/^name\s*[,;\t]\s*email/i', $line)) {
                continue; // comments and a pasted header row
            }
            $cols = array_map('trim', str_getcsv(str_contains($line, "\t") ? str_replace("\t", ',', $line) : str_replace(';', ',', $line)));
            [$name, $email, $phone, $org, $roleKey, $flagWords, $playEmail] = array_pad($cols, 7, '');
            $row = 'Line ' . ($n + 1) . ($name !== '' ? " ({$name})" : '');
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $problems[] = "{$row}: a name and a valid email are needed."; continue;
            }
            if ($playEmail !== '' && !filter_var($playEmail, FILTER_VALIDATE_EMAIL)) {
                $problems[] = "{$row}: the Play email is not valid."; continue;
            }
            $role = null;
            if ($roleKey !== '') {
                $role = $roles->get(Str::lower($roleKey));
                if (!$role) {
                    $problems[] = "{$row}: unknown role \"{$roleKey}\". Use one of: " . $roles->keys()->implode(', ') . '.'; continue;
                }
            }
            $words = preg_split('/[\s|\/]+/', Str::lower($flagWords), -1, PREG_SPLIT_NO_EMPTY);
            $unknown = array_diff($words, array_map(fn ($f) => substr($f, 3), Member::FLAGS));
            if ($unknown) {
                $problems[] = "{$row}: unknown flag \"" . implode(' ', $unknown) . '". Use: tester trainer signatory finance stakeholder.'; continue;
            }
            $flags = collect(Member::FLAGS)->mapWithKeys(fn ($f) => [$f => in_array(substr($f, 3), $words, true)])->all();
            [$user, $password, $error] = $this->enrol($programme, [
                'name' => Str::limit($name, 120, ''), 'email' => $email, 'phone' => Str::limit($phone, 30, '') ?: null,
                'organisation' => Str::limit($org, 120, '') ?: null, 'role_id' => $role?->id, 'play_email' => $playEmail ?: null,
            ], $flags);
            if ($error) {
                $problems[] = "{$row}: {$error}"; continue;
            }
            if ($password) {
                $created[] = ['name' => $user->name, 'email' => $user->email, 'password' => $password];
            } else {
                $added[] = $user->name;
            }
        }
        $summary = count($created) . ' new ' . Str::plural('account', count($created)) . ', ' . count($added) . ' existing ' . Str::plural('account', count($added)) . ' added'
            . ($problems ? ', ' . count($problems) . ' ' . Str::plural('line', count($problems)) . ' skipped' : '') . '.';

        return back()->with('success', $summary)->with('credentials_many', ['url' => Portals::at(Portals::APP, fn () => route('login')), 'people' => $created])
            ->with('add_problems', $problems)->withInput($problems ? ['people' => $request->input('people')] : []);
    }

    /** Create (or reuse) the account and add it to the programme. Returns [user, temporary password or null, error or null]. */
    private function enrol(Programme $programme, array $data, array $flags): array
    {
        $email = Str::lower(trim($data['email']));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user && Member::where('programme_id', $programme->id)->where('user_id', $user->id)->exists()) {
            return [$user, null, "{$user->name} is already in this programme."];
        }
        $password = null;
        if (!$user) {
            $password = $this->temporaryPassword();
            $user = User::create(['name' => $data['name'], 'email' => $email, 'phone' => $data['phone'] ?? null, 'password' => Hash::make($password),
                'role' => UserRole::CLIENT, 'is_active' => true, 'is_public' => false]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole('client');
        }
        Member::create([
            'programme_id' => $programme->id, 'user_id' => $user->id, 'role_id' => $data['role_id'] ?? null, 'organisation' => $data['organisation'] ?? null,
            'play_email' => $data['play_email'] ?? null, 'status' => 'active',
        ] + $flags);

        return [$user, $password, null];
    }

    public function updateMember(Request $request, Programme $programme, Member $member): RedirectResponse
    {
        abort_unless($member->programme_id === $programme->id, 404);
        $data = $request->validate([
            'role_id' => ['nullable', Rule::exists('readiness_roles', 'id')->where('programme_id', $programme->id)],
            'organisation' => 'nullable|string|max:120', 'play_email' => 'nullable|email|max:255', 'status' => 'required|in:active,removed',
        ]);
        $member->update($data + [
            'is_tester' => $request->boolean('is_tester'), 'is_trainer' => $request->boolean('is_trainer'),
            'is_signatory' => $request->boolean('is_signatory'), 'is_finance' => $request->boolean('is_finance'), 'is_stakeholder' => $request->boolean('is_stakeholder'),
        ]);

        return back()->with('success', "{$member->user->name} updated.");
    }

    /** A new temporary password for a client account (shown once). */
    public function resetPassword(Request $request, Programme $programme, Member $member): RedirectResponse
    {
        abort_unless($member->programme_id === $programme->id && $member->user->role === UserRole::CLIENT, 403, 'Only client accounts can be reset here.');
        $password = $this->temporaryPassword();
        $member->user->update(['password' => Hash::make($password)]);

        return back()->with('success', "New temporary password for {$member->user->name}.")->with('credentials', [
            'name' => $member->user->name, 'email' => $member->user->email, 'password' => $password, 'url' => Portals::at(Portals::APP, fn () => route('login')),
        ]);
    }

    /** Confirm (or un-confirm) that a tester appears in the Play Console tester list. */
    public function confirmTester(Request $request, Programme $programme, AppTester $tester): RedirectResponse
    {
        abort_unless($tester->app->programme_id === $programme->id, 404);
        $tester->update(['confirmed_at' => $tester->confirmed_at ? null : now()]);

        return back()->with('success', $tester->confirmed_at ? 'Tester confirmed in Play Console.' : 'Confirmation removed.');
    }

    public function updateApp(Request $request, Programme $programme, \App\Models\Readiness\TestApp $app): RedirectResponse
    {
        abort_unless($app->programme_id === $programme->id, 404);
        $app->update($request->validate([
            'play_test_url' => 'nullable|url|max:255', 'required_testers' => 'required|integer|min:1|max:500', 'required_days' => 'required|integer|min:1|max:60', 'started_on' => 'nullable|date',
        ]));

        return back()->with('success', "{$app->name} saved.");
    }

    private function temporaryPassword(): string
    {
        $words = ['ride', 'road', 'bus', 'taxi', 'route', 'ticket', 'city', 'hill', 'river', 'market', 'bridge', 'station'];

        return $words[random_int(0, count($words) - 1)] . '-' . random_int(1000, 9999) . '-' . Str::lower(Str::random(4));
    }
}
