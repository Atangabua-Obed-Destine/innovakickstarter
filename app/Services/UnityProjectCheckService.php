<?php

namespace App\Services;

use App\Services\AiReview\GitHubInspector;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Game pathway: checks a fellow's Unity project the way a studio lead would before opening it.
 * The public GitHub repository must be a real Unity project on the course's editor version, with
 * no generated folders committed, and (when the activity asks) a plain C# test project whose
 * GitHub Actions run is green, a CREDITS.md, and a playable web build on itch.io.
 *
 * Config (activity build_check): {"kind":"unity","unity_version":"6000.3.30f1","tests":true,"credits":true,"itch":true}
 * Result: {ok, passed, total, results:[{key,name,ok,message}], repo, itch, unity_version, checked_at}
 */
class UnityProjectCheckService
{
    /** Folders Unity regenerates; committing them bloats the repo and breaks clones. */
    public const GENERATED_DIRS = ['Library', 'Temp', 'Obj', 'Logs', 'UserSettings', 'Build', 'Builds'];

    public function __construct(protected ApiContractService $hosts) {}

    public function isUnity(mixed $config): bool
    {
        return is_array($config) && ($config['kind'] ?? null) === 'unity';
    }

    /** @return array{ok: bool, error?: string, repo?: string, owner?: string, name?: string} */
    public function validateRepoUrl(?string $url): array
    {
        $target = GitHubInspector::parse(trim((string) $url));
        if (!$target || $target['kind'] !== 'repo') {
            return ['ok' => false, 'error' => 'Give the link of your public GitHub repository (for example https://github.com/your-name/market-rush).'];
        }

        return ['ok' => true, 'repo' => "https://github.com/{$target['owner']}/{$target['repo']}", 'owner' => $target['owner'], 'name' => $target['repo']];
    }

    /** @return array{ok: bool, error?: string, url?: string} */
    public function validateItchUrl(?string $url): array
    {
        $url = rtrim(trim((string) $url), '/');
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || !preg_match('/^[a-z0-9-]+\.itch\.io$/', $host) || trim($parts['path'] ?? '', '/') === '') {
            return ['ok' => false, 'error' => 'Give the https link of your game page on itch.io (for example https://your-name.itch.io/market-rush).'];
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['ok' => false, 'error' => 'Give the plain itch.io link of your game.'];
        }

        return ['ok' => true, 'url' => $url];
    }

    public function run(array $config, ?string $repoUrl, ?string $itchUrl): array
    {
        $repo = $this->validateRepoUrl($repoUrl);
        if (!$repo['ok']) {
            return ['ok' => false, 'error' => $repo['error']];
        }
        $itch = null;
        if (!empty($config['itch'])) {
            $itch = $this->validateItchUrl($itchUrl);
            if (!$itch['ok']) {
                return ['ok' => false, 'error' => $itch['error']];
            }
        }

        $results = [];
        $found = null;
        try {
            $found = $this->repoChecks($config, $repo['owner'], $repo['name'], $results);
        } catch (\Throwable $e) {
            $results[] = $this->result('repo', 'GitHub repository can be read', false, 'GitHub could not be read just now: ' . mb_substr($e->getMessage(), 0, 120) . '. Try again in a minute.');
        }
        if ($itch) {
            $results[] = $this->itchCheck($itch['url']);
        }

        return [
            'ok' => true,
            'passed' => count(array_filter($results, fn ($r) => $r['ok'])),
            'total' => count($results),
            'results' => $results,
            'repo' => $repo['repo'],
            'itch' => $itch['url'] ?? null,
            'unity_version' => $found,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /** Adds the repository checks to $results; returns the Unity version found, if any. */
    protected function repoChecks(array $config, string $owner, string $name, array &$results): ?string
    {
        $full = "{$owner}/{$name}";
        $info = $this->github()->get("https://api.github.com/repos/{$full}");
        if ($info->status() === 404) {
            $results[] = $this->result('repo', 'GitHub repository is public', false, 'The repository does not exist or is private. Make it public so it can be checked and reviewed.');

            return null;
        }
        $info->throw();
        $results[] = $this->result('repo', 'GitHub repository is public', true, $full);
        $ref = $info->json('default_branch') ?: 'main';

        $tree = $this->github()->get("https://api.github.com/repos/{$full}/git/trees/" . rawurlencode($ref), ['recursive' => 1]);
        $tree->throw();
        $paths = [];
        foreach ($tree->json('tree') ?? [] as $node) {
            $paths[] = ['path' => (string) ($node['path'] ?? ''), 'type' => (string) ($node['type'] ?? '')];
        }
        $files = array_column(array_filter($paths, fn ($p) => $p['type'] === 'blob'), 'path');
        $truncated = (bool) $tree->json('truncated');

        // Unity editor version (ProjectSettings at the repository root).
        $version = null;
        $want = (string) ($config['unity_version'] ?? '');
        if (in_array('ProjectSettings/ProjectVersion.txt', $files, true)) {
            $text = $this->raw($full, 'ProjectSettings/ProjectVersion.txt', $ref);
            if ($text !== null && preg_match('/m_EditorVersion:\s*(\S+)/', $text, $m)) {
                $version = $m[1];
            }
        }
        if ($version === null) {
            $results[] = $this->result('version', 'Unity project at the repository root', false, 'ProjectSettings/ProjectVersion.txt was not found at the root. Put the Unity project itself in the repository (Assets, Packages and ProjectSettings at the top), not inside another folder.');
        } elseif ($want === '' || $version === $want) {
            $results[] = $this->result('version', 'Unity project at the repository root', true, "Unity {$version}");
        } elseif ($this->sameStream($version, $want)) {
            $results[] = $this->result('version', 'Unity project at the repository root', true, "Unity {$version} (the course uses {$want}: fine, same version line)");
        } else {
            $results[] = $this->result('version', 'Unity project at the repository root', false, "Made with Unity {$version}, but this course uses {$want}. Open the project in {$want} with Unity Hub so reviewers can open it.");
        }

        // C# scripts written by the fellow.
        $scripts = array_filter($files, fn ($f) => str_starts_with($f, 'Assets/') && str_ends_with($f, '.cs'));
        $results[] = $this->result('scripts', 'C# scripts in Assets', (bool) $scripts, $scripts ? count($scripts) . ' script(s)' : 'No .cs files were found under Assets/. Push your scripts.');

        // No generated folders, and a Unity .gitignore.
        $committed = [];
        foreach ($paths as $p) {
            $top = explode('/', $p['path'])[0];
            if (in_array($top, self::GENERATED_DIRS, true)) {
                $committed[$top] = true;
            }
        }
        $results[] = $this->result('generated', 'No generated folders committed', !$committed, $committed
            ? 'Remove ' . implode(', ', array_map(fn ($d) => "{$d}/", array_keys($committed))) . ' from the repository (git rm -r --cached) and keep them in .gitignore.'
            : 'Library, Temp, Logs and builds stay out of Git');
        $ignore = in_array('.gitignore', $files, true) ? $this->raw($full, '.gitignore', $ref) : null;
        $ignoreOk = $ignore !== null && preg_match('#^\s*/?(\[Ll\]|[Ll])ibrary/?\s*$#m', $ignore);
        $results[] = $this->result('gitignore', 'Unity .gitignore', (bool) $ignoreOk, $ignoreOk ? '.gitignore keeps Library/ out' : 'Add the Unity .gitignore at the repository root (it must ignore Library/).');

        if (!empty($config['credits'])) {
            $credits = in_array('CREDITS.md', $files, true);
            $results[] = $this->result('credits', 'CREDITS.md for assets', $credits, $credits ? 'CREDITS.md found' : 'Add CREDITS.md at the root: list every asset you did not make, its author, link and licence.');
        }

        if (!empty($config['tests'])) {
            $testProject = (bool) array_filter($files, fn ($f) => str_starts_with($f, 'Tests/') && str_ends_with($f, '.csproj'));
            $results[] = $this->result('tests', 'Logic test project', $testProject, $testProject ? 'Tests/…/*.csproj found' : 'No test project found under Tests/. Add the NUnit project that tests your Logic folder with dotnet test.');
            $workflow = (bool) array_filter($files, fn ($f) => str_starts_with($f, '.github/workflows/') && preg_match('/\.ya?ml$/', $f));
            $results[] = $this->actionsCheck($full, $ref, $workflow);
        }

        if ($truncated) {
            $results[] = $this->result('size', 'Repository size', false, 'The repository is so big that GitHub lists it only in part. Large files (builds, videos, Library) do not belong in Git.');
        }

        return $version;
    }

    protected function actionsCheck(string $full, string $ref, bool $hasWorkflow): array
    {
        if (!$hasWorkflow) {
            return $this->result('actions', 'Tests pass on GitHub Actions', false, 'No workflow in .github/workflows/. Add the workflow that runs dotnet test on every push.');
        }
        $runs = $this->github()->get("https://api.github.com/repos/{$full}/actions/runs", ['branch' => $ref, 'per_page' => 5]);
        $run = collect($runs->successful() ? ($runs->json('workflow_runs') ?? []) : [])->first(fn ($r) => ($r['status'] ?? '') === 'completed');
        if (!$run) {
            return $this->result('actions', 'Tests pass on GitHub Actions', false, "No finished workflow run on {$ref} yet. Push a commit and wait for the run to finish.");
        }
        $ok = ($run['conclusion'] ?? '') === 'success';

        return $this->result('actions', 'Tests pass on GitHub Actions', $ok, ($ok ? 'Latest run passed' : 'Latest run: ' . ($run['conclusion'] ?? 'unknown') . '. Open it on GitHub, read the failing test and fix it.') . ' (' . mb_substr((string) ($run['name'] ?? 'workflow'), 0, 60) . ')');
    }

    protected function itchCheck(string $url): array
    {
        $name = 'Playable web build on itch.io';
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (!$this->hosts->hostIsPublic($host)) {
            return $this->result('itch', $name, false, 'That itch.io page could not be reached.');
        }
        try {
            $response = Http::withHeaders(['User-Agent' => 'IKS-Reviewer/1.0 (+https://innovakickstarter.com)'])
                ->withOptions(['allow_redirects' => false])->timeout(15)->connectTimeout(8)->get($url);
        } catch (\Throwable $e) {
            return $this->result('itch', $name, false, 'The itch.io page could not be reached. Try again in a minute.');
        }
        if ($response->status() === 404) {
            return $this->result('itch', $name, false, 'The page was not found. Publish the project as Public (not Draft or Restricted) and copy its link again.');
        }
        if (!$response->successful()) {
            return $this->result('itch', $name, false, "itch.io answered with HTTP {$response->status()}. Check that the page is Public.");
        }
        $html = substr($response->body(), 0, 2_000_000);
        $playable = str_contains($html, 'html_embed_widget') || str_contains($html, 'id="game_drop"');

        return $this->result('itch', $name, $playable, $playable
            ? 'The game runs in the browser'
            : 'The page loads, but no web build is playable on it. In Edit game, set Kind of project to HTML, upload the zip of your Web build and tick "This file will be played in the browser".');
    }

    /** Same Unity version line, such as 6000.3.30f1 and 6000.3.31f1. */
    protected function sameStream(string $a, string $b): bool
    {
        $line = fn ($v) => implode('.', array_slice(explode('.', $v), 0, 2));

        return $line($a) === $line($b);
    }

    protected function raw(string $full, string $path, string $ref): ?string
    {
        $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
        $response = $this->github('application/vnd.github.raw')->get("https://api.github.com/repos/{$full}/contents/{$encoded}", ['ref' => $ref]);

        return $response->successful() ? mb_substr($response->body(), 0, 20_000) : null;
    }

    protected function github(string $accept = 'application/vnd.github+json'): PendingRequest
    {
        $request = Http::withHeaders(['Accept' => $accept, 'User-Agent' => 'IKS-Reviewer', 'X-GitHub-Api-Version' => '2022-11-28'])->timeout(20);
        if ($token = config('services.github.token')) {
            $request = $request->withToken($token);
        }

        return $request;
    }

    protected function result(string $key, string $name, bool $ok, string $message): array
    {
        return ['key' => $key, 'name' => $name, 'ok' => $ok, 'message' => $message];
    }
}
