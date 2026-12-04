<?php

namespace App\Console\Commands;

use App\Models\Readiness\ChecklistItem;
use App\Models\Readiness\Module;
use App\Models\Readiness\Programme;
use App\Models\Readiness\Question;
use App\Models\Readiness\Role;
use App\Models\Readiness\TestApp;
use App\Models\Readiness\TestTask;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Import a client readiness programme from its private content folder:
 *   storage/app/private/readiness-content/{slug}/programme.json   (roles, lessons, questions, checklists, apps, daily tasks)
 *   storage/app/private/readiness-content/{slug}/lessons/*.md      (lesson bodies, when a module uses "body_file")
 *   storage/app/private/readiness-content/{slug}/assets/**         (screenshots, used in lessons as ![text](asset:folder/name.png))
 *
 * Everything is matched by key, so re-importing updates content and keeps people's progress.
 * Items no longer in the file are switched off, never deleted.
 */
class ImportReadinessProgramme extends Command
{
    protected $signature = 'readiness:import {slug : The programme slug (content folder name)} {--dry-run : Validate only}';
    protected $description = 'Import a client readiness programme (roles, lessons, questions, checklists, Play test tasks)';

    private array $errors = [];

    public function handle(): int
    {
        $slug = $this->argument('slug');
        $dir = storage_path("app/private/readiness-content/{$slug}");
        $file = "{$dir}/programme.json";
        if (!is_file($file)) {
            $this->error("Missing {$file}");

            return self::FAILURE;
        }
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data)) {
            $this->error('programme.json is not valid JSON: ' . json_last_error_msg());

            return self::FAILURE;
        }

        $this->validateData($data, $dir);
        if ($this->errors) {
            foreach ($this->errors as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        $roles = $data['roles'] ?? [];
        $apps = $data['apps'] ?? [];
        $this->info(sprintf('Components: %d, milestones: %d.', count($data['components'] ?? []), count($data['milestones'] ?? [])));
        $this->info(sprintf('Valid: %d roles, %d lessons, %d questions, %d checklist items, %d apps, %d daily tasks.',
            count($roles), collect($roles)->sum(fn ($r) => count($r['modules'] ?? [])),
            collect($roles)->sum(fn ($r) => collect($r['modules'] ?? [])->sum(fn ($m) => count($m['questions'] ?? []))),
            collect($roles)->sum(fn ($r) => count($r['checklist'] ?? [])), count($apps), collect($apps)->sum(fn ($a) => count($a['tasks'] ?? []))));
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($slug, $data, $dir, $roles, $apps) {
            $p = $data['programme'] ?? [];
            $programme = Programme::firstOrNew(['slug' => $slug]);
            if (!$programme->exists) {
                $programme->fill(['name' => $p['name'] ?? $slug, 'client_name' => $p['client_name'] ?? $slug, 'status' => 'draft']);
            }
            foreach (['description', 'launch_target_on'] as $f) {
                if (array_key_exists($f, $p) && blank($programme->$f)) {
                    $programme->$f = $p[$f];
                }
            }
            if (!empty($p['settings']) && empty($programme->settings)) {
                $programme->settings = $p['settings'];
            }
            $programme->save();

            $roleIds = [];
            foreach (array_values($roles) as $ri => $r) {
                $role = Role::updateOrCreate(['programme_id' => $programme->id, 'key' => $r['key']],
                    ['name' => $r['name'], 'description' => $r['description'] ?? null, 'sort' => $ri, 'is_active' => true]);
                $roleIds[] = $role->id;

                $moduleIds = [];
                $byKey = [];
                foreach (array_values($r['modules'] ?? []) as $mi => $m) {
                    $body = $m['body'] ?? (isset($m['body_file']) ? (string) file_get_contents($this->lessonPath($dir, $m['body_file'])) : null);
                    $module = Module::updateOrCreate(['role_id' => $role->id, 'key' => $m['key']], [
                        'title' => $m['title'], 'summary' => $m['summary'] ?? null, 'body' => $body, 'video_url' => $m['video_url'] ?? null,
                        'minutes' => $m['minutes'] ?? null, 'pass_mark' => $m['pass_mark'] ?? 80, 'sort' => $mi, 'is_active' => true,
                    ]);
                    $moduleIds[] = $module->id;
                    $byKey[$m['key']] = $module->id;

                    $qIds = [];
                    foreach (array_values($m['questions'] ?? []) as $qi => $q) {
                        $qIds[] = Question::updateOrCreate(['module_id' => $module->id, 'key' => $q['key']], [
                            'question' => $q['question'], 'options' => array_values($q['options']), 'answer_index' => (int) $q['answer'],
                            'explanation' => $q['explanation'] ?? null, 'sort' => $qi, 'is_active' => true,
                        ])->id;
                    }
                    Question::where('module_id', $module->id)->whereNotIn('id', $qIds ?: [0])->update(['is_active' => false]);
                }
                Module::where('role_id', $role->id)->whereNotIn('id', $moduleIds ?: [0])->update(['is_active' => false]);

                $itemIds = [];
                foreach (array_values($r['checklist'] ?? []) as $ci => $c) {
                    $itemIds[] = ChecklistItem::updateOrCreate(['role_id' => $role->id, 'key' => $c['key']], [
                        'title' => $c['title'], 'description' => $c['description'] ?? null, 'module_id' => isset($c['module']) ? ($byKey[$c['module']] ?? null) : null,
                        'requires_evidence' => (bool) ($c['requires_evidence'] ?? false), 'is_gate' => (bool) ($c['gate'] ?? false), 'sort' => $ci, 'is_active' => true,
                    ])->id;
                }
                ChecklistItem::where('role_id', $role->id)->whereNotIn('id', $itemIds ?: [0])->update(['is_active' => false]);
            }
            Role::where('programme_id', $programme->id)->whereNotIn('id', $roleIds ?: [0])->update(['is_active' => false]);

            foreach (array_values($apps) as $ai => $a) {
                $app = TestApp::firstOrNew(['programme_id' => $programme->id, 'key' => $a['key']]);
                $app->fill(['name' => $a['name'], 'package' => $a['package'] ?? null, 'is_play' => (bool) ($a['play'] ?? true), 'sort' => $ai]);
                if (!$app->exists) {
                    $app->fill(['required_testers' => $a['required_testers'] ?? 12, 'required_days' => $a['required_days'] ?? 14]);
                }
                $app->save();
                $taskIds = [];
                foreach ($a['tasks'] ?? [] as $t) {
                    $taskIds[] = TestTask::updateOrCreate(['app_id' => $app->id, 'key' => $t['key']], [
                        'day' => (int) $t['day'], 'title' => $t['title'], 'steps' => $t['steps'] ?? null, 'expected' => $t['expected'] ?? null,
                        'kind' => $t['kind'] ?? 'task', 'severity' => $t['severity'] ?? null, 'involves_payment' => (bool) ($t['payment'] ?? false), 'is_active' => true,
                    ])->id;
                }
                TestTask::where('app_id', $app->id)->whereNotIn('id', $taskIds ?: [0])->update(['is_active' => false]);
            }

            $ids = [];
            foreach (array_values($data['components'] ?? []) as $i => $c) {
                $comp = \App\Models\Readiness\Component::firstOrNew(['programme_id' => $programme->id, 'key' => $c['key']]);
                $comp->fill(['name' => $c['name'], 'kind' => $c['kind'] ?? 'portal', 'layer' => $c['layer'] ?? null, 'description' => $c['description'] ?? null,
                    'users' => $c['users'] ?? null, 'connects_to' => $c['connects_to'] ?? [], 'test_app_key' => $c['test_app'] ?? null, 'sort' => $i, 'is_active' => true]);
                if (!$comp->exists) {
                    $comp->status = $c['status'] ?? 'in_progress'; // afterwards the team keeps the status up to date on the page
                }
                $comp->save();
                $ids[] = $comp->id;
            }
            \App\Models\Readiness\Component::where('programme_id', $programme->id)->whereNotIn('id', $ids ?: [0])->update(['is_active' => false]);

            $ids = [];
            foreach (array_values($data['milestones'] ?? []) as $i => $m) {
                $ms = \App\Models\Readiness\Milestone::firstOrNew(['programme_id' => $programme->id, 'key' => $m['key']]);
                $ms->fill(['title' => $m['title'], 'description' => $m['description'] ?? null, 'sort' => $i, 'is_active' => true]);
                if (!$ms->exists) {
                    $ms->fill(['due_on' => $m['due_on'] ?? null, 'status' => $m['status'] ?? 'planned']);
                }
                $ms->save();
                $ids[] = $ms->id;
            }
            \App\Models\Readiness\Milestone::where('programme_id', $programme->id)->whereNotIn('id', $ids ?: [0])->update(['is_active' => false]);

            // Lesson pictures.
            if (is_dir("{$dir}/assets")) {
                foreach (File::allFiles("{$dir}/assets") as $f) {
                    if (preg_match('/\.(png|jpe?g|webp|gif)$/i', $f->getFilename())) {
                        Storage::disk('local')->put("readiness-assets/{$slug}/" . str_replace('\\', '/', $f->getRelativePathname()), file_get_contents($f->getPathname()));
                    }
                }
            }
            $this->info("Imported into programme #{$programme->id} ({$programme->name}, status {$programme->status}).");
        });

        return self::SUCCESS;
    }

    /** A lesson file, written as "name.md" or "lessons/name.md". */
    private function lessonPath(string $dir, string $file): string
    {
        $file = ltrim(str_replace(chr(92), '/', $file), '/');
        if (str_contains($file, '..')) {
            return "{$dir}/lessons/__invalid__";
        }

        return str_starts_with($file, 'lessons/') ? "{$dir}/{$file}" : "{$dir}/lessons/{$file}";
    }

    private function validateData(array $data, string $dir): void
    {
        $keys = fn (array $rows, string $where) => collect($rows)->pluck('key')->duplicates()->each(fn ($k) => $this->errors[] = "Duplicate key '{$k}' in {$where}");
        $keys($data['roles'] ?? [], 'roles');
        foreach ($data['roles'] ?? [] as $r) {
            if (empty($r['key']) || empty($r['name'])) {
                $this->errors[] = 'A role needs key and name.';
                continue;
            }
            $where = "role {$r['key']}";
            $keys($r['modules'] ?? [], "{$where} modules");
            $keys($r['checklist'] ?? [], "{$where} checklist");
            $moduleKeys = collect($r['modules'] ?? [])->pluck('key')->all();
            foreach ($r['modules'] ?? [] as $m) {
                if (empty($m['key']) || empty($m['title'])) {
                    $this->errors[] = "{$where}: a lesson needs key and title.";
                    continue;
                }
                if (isset($m['body_file']) && !is_file($this->lessonPath($dir, $m['body_file']))) {
                    $this->errors[] = "{$where}/{$m['key']}: missing lesson file {$m['body_file']}";
                }
                $body = $m['body'] ?? (isset($m['body_file']) && is_file($this->lessonPath($dir, $m['body_file'])) ? file_get_contents($this->lessonPath($dir, $m['body_file'])) : '');
                preg_match_all('/\]\(asset:([^)]+)\)/', (string) $body, $am);
                foreach ($am[1] as $asset) {
                    if (!is_file("{$dir}/assets/{$asset}")) {
                        $this->errors[] = "{$where}/{$m['key']}: picture assets/{$asset} not found";
                    }
                }
                $keys($m['questions'] ?? [], "{$where}/{$m['key']} questions");
                foreach ($m['questions'] ?? [] as $q) {
                    $opts = $q['options'] ?? [];
                    if (empty($q['key']) || empty($q['question']) || count($opts) < 2 || !isset($q['answer']) || !is_int($q['answer']) || $q['answer'] < 0 || $q['answer'] >= count($opts)) {
                        $this->errors[] = "{$where}/{$m['key']}: question '" . ($q['key'] ?? '?') . "' needs key, question, 2+ options and a valid answer index.";
                    }
                }
            }
            foreach ($r['checklist'] ?? [] as $c) {
                if (empty($c['key']) || empty($c['title'])) {
                    $this->errors[] = "{$where}: a checklist item needs key and title.";
                }
                if (isset($c['module']) && !in_array($c['module'], $moduleKeys, true)) {
                    $this->errors[] = "{$where}: checklist '{$c['key']}' points to unknown lesson '{$c['module']}'.";
                }
            }
        }
        $keys($data['components'] ?? [], 'components');
        $keys($data['milestones'] ?? [], 'milestones');
        $compKeys = collect($data['components'] ?? [])->pluck('key')->all();
        $appKeys = collect($data['apps'] ?? [])->pluck('key')->all();
        foreach ($data['components'] ?? [] as $c) {
            if (empty($c['key']) || empty($c['name'])) {
                $this->errors[] = 'A component needs key and name.';
                continue;
            }
            foreach ($c['connects_to'] ?? [] as $k) {
                if (!in_array($k, $compKeys, true)) {
                    $this->errors[] = "component {$c['key']}: connects_to unknown '{$k}'.";
                }
            }
            if (isset($c['test_app']) && !in_array($c['test_app'], $appKeys, true)) {
                $this->errors[] = "component {$c['key']}: test_app '{$c['test_app']}' is not an app.";
            }
            if (isset($c['kind']) && !array_key_exists($c['kind'], \App\Models\Readiness\Component::KINDS)) {
                $this->errors[] = "component {$c['key']}: kind must be app, portal or service.";
            }
        }
        foreach ($data['milestones'] ?? [] as $m) {
            if (empty($m['key']) || empty($m['title'])) {
                $this->errors[] = 'A milestone needs key and title.';
            }
        }
        $keys($data['apps'] ?? [], 'apps');
        foreach ($data['apps'] ?? [] as $a) {
            if (empty($a['key']) || empty($a['name'])) {
                $this->errors[] = 'An app needs key and name.';
                continue;
            }
            $keys($a['tasks'] ?? [], "app {$a['key']} tasks");
            foreach ($a['tasks'] ?? [] as $t) {
                if (empty($t['key']) || empty($t['title']) || !isset($t['day']) || (int) $t['day'] < 1) {
                    $this->errors[] = "app {$a['key']}: task '" . ($t['key'] ?? '?') . "' needs key, title and day (1+).";
                }
                if (isset($t['kind']) && !in_array($t['kind'], ['task', 'survey'], true)) {
                    $this->errors[] = "app {$a['key']}: task '{$t['key']}' kind must be task or survey.";
                }
            }
        }
    }
}
