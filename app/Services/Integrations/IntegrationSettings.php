<?php

namespace App\Services\Integrations;

use App\Models\AuditLog;
use App\Models\IntegrationCredential;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Keys, tokens and settings for outside services, managed from the admin
 * Integrations page instead of .env.
 *
 * A value saved on the page overrides .env; removing it falls back to .env.
 * Values are encrypted at rest, cached as ciphertext, and secrets are never
 * sent back to the browser (only the last four characters).
 *
 * Bound as a singleton: apply() runs at boot and before every queued job, so
 * long-running queue workers pick up changes without a restart.
 */
class IntegrationSettings
{
    public const CACHE_KEY = 'integration_credentials';

    /**
     * Groups and fields. 'config' is the Laravel config key the value feeds;
     * 'env' is the .env variable it overrides (shown to admins).
     */
    public const GROUPS = [
        'openai' => [
            'title' => 'AI provider',
            'used_for' => 'AI mock interviews and AI review of curriculum submissions.',
            'fields' => [
                'ai_provider' => [
                    'label' => 'Provider',
                    'config' => 'services.ai.provider',
                    'env' => 'AI_PROVIDER',
                    'options' => ['openai' => 'OpenAI (paid)', 'groq' => 'Groq (free tier)', 'gemini' => 'Google Gemini'],
                    'rules' => 'in:openai,groq,gemini',
                    'help' => 'Used for every AI interview and submission review. Keys for the other providers are kept.',
                ],
                'ai_backup_provider' => [
                    'label' => 'Backup provider',
                    'config' => 'services.ai.backup',
                    'env' => 'AI_BACKUP_PROVIDER',
                    'options' => ['none' => 'None', 'groq' => 'Groq (free tier)', 'gemini' => 'Google Gemini', 'openai' => 'OpenAI (paid)'],
                    'null_option' => 'none',
                    'rules' => 'in:none,openai,groq,gemini',
                    'help' => 'Used automatically when the main provider is busy (rate limit), down or rejects a call. Needs its own key.',
                ],
                'groq_api_key' => [
                    'provider' => 'groq',
                    'label' => 'Groq API key',
                    'config' => 'services.groq.key',
                    'env' => 'GROQ_API_KEY',
                    'secret' => true,
                    'rules' => 'string|max:300',
                    'placeholder' => 'gsk_...',
                    'help' => 'Free at console.groq.com → API Keys. Free tier, for each model: 10 requests and 8,000 tokens a minute, 100 requests a day (checked December 2026). When a limit is reached, the backup provider answers.',
                ],
                'groq_model' => [
                    'provider' => 'groq',
                    'label' => 'Interview model',
                    'config' => 'services.groq.model',
                    'env' => 'GROQ_MODEL',
                    'rules' => 'string|max:100|regex:/^[A-Za-z0-9._:\/-]+$/',
                    'placeholder' => 'openai/gpt-oss-20b',
                    'help' => 'Used for AI mock interviews. Use a different model from reviews: each model has its own per-minute limit.',
                ],
                'groq_review_model' => [
                    'provider' => 'groq',
                    'label' => 'Submission review model',
                    'config' => 'services.groq.review_model',
                    'env' => 'GROQ_REVIEW_MODEL',
                    'rules' => 'string|max:100|regex:/^[A-Za-z0-9._:\/-]+$/',
                    'placeholder' => 'openai/gpt-oss-120b',
                    'help' => 'Must support strict structured outputs (openai/gpt-oss-120b or openai/gpt-oss-20b).',
                ],
                'gemini_api_key' => [
                    'provider' => 'gemini',
                    'label' => 'Gemini API key',
                    'config' => 'services.gemini.key',
                    'env' => 'GEMINI_API_KEY',
                    'secret' => true,
                    'rules' => 'string|max:300',
                    'placeholder' => 'AIza... or AQ....',
                    'help' => 'From aistudio.google.com → Get API key. On the free tier Google may use what is sent to improve its products; enable billing on the Google Cloud project to prevent that. Limits are per model; see yours at aistudio.google.com/rate-limit. When the model below is busy, gemini-3.1-flash-lite is tried next.',
                ],
                'gemini_model' => [
                    'provider' => 'gemini',
                    'label' => 'Interview model',
                    'config' => 'services.gemini.model',
                    'env' => 'GEMINI_MODEL',
                    'rules' => 'string|max:100|regex:/^[A-Za-z0-9._:\/-]+$/',
                    'placeholder' => 'gemini-3.5-flash-lite',
                ],
                'gemini_review_model' => [
                    'provider' => 'gemini',
                    'label' => 'Submission review model',
                    'config' => 'services.gemini.review_model',
                    'env' => 'GEMINI_REVIEW_MODEL',
                    'rules' => 'string|max:100|regex:/^[A-Za-z0-9._:\/-]+$/',
                    'placeholder' => 'gemini-3.5-flash-lite',
                ],
                'openai_api_key' => [
                    'provider' => 'openai',
                    'label' => 'OpenAI API key',
                    'config' => 'services.openai.key',
                    'env' => 'OPENAI_API_KEY',
                    'secret' => true,
                    'rules' => 'string|max:300',
                    'placeholder' => 'sk-...',
                    'help' => 'Create one at platform.openai.com → API keys. The account needs credits (Settings → Billing).',
                ],
                'openai_organization' => [
                    'provider' => 'openai',
                    'label' => 'Organization ID',
                    'config' => 'services.openai.organization',
                    'env' => 'OPENAI_ORGANIZATION',
                    'rules' => 'string|max:100',
                    'placeholder' => 'org-... (optional)',
                    'help' => 'Only needed if your key belongs to several organizations.',
                ],
                'openai_model' => [
                    'provider' => 'openai',
                    'label' => 'Interview model',
                    'config' => 'services.openai.model',
                    'env' => 'OPENAI_MODEL',
                    'rules' => 'string|max:100|regex:/^[A-Za-z0-9._:-]+$/',
                    'placeholder' => 'gpt-4o',
                    'help' => 'Used for AI mock interviews.',
                ],
                'openai_review_model' => [
                    'provider' => 'openai',
                    'label' => 'Submission review model',
                    'config' => 'services.openai.review_model',
                    'env' => 'OPENAI_REVIEW_MODEL',
                    'follows' => 'openai_model',
                    'rules' => 'string|max:100|regex:/^[A-Za-z0-9._:-]+$/',
                    'placeholder' => 'Same as the interview model',
                    'help' => 'Must support structured outputs (gpt-4o, gpt-4o-mini or newer). Leave blank to use the interview model.',
                ],
            ],
        ],
        'github' => [
            'title' => 'GitHub',
            'used_for' => 'AI review reads submitted repositories and checks their history.',
            'fields' => [
                'github_token' => [
                    'label' => 'Access token',
                    'config' => 'services.github.token',
                    'env' => 'GITHUB_TOKEN',
                    'secret' => true,
                    'rules' => 'string|max:255',
                    'placeholder' => 'github_pat_... or ghp_...',
                    'help' => 'GitHub → Settings → Developer settings → Personal access tokens. A fine-grained token with "Public repositories (read-only)" and no other permissions is enough. Without one, GitHub allows 60 requests an hour (about 10 reviews).',
                ],
            ],
        ],
        'mail' => [
            'title' => 'Email',
            'used_for' => 'Password resets, email verification and all notifications.',
            'fields' => [
                'mail_mailer' => [
                    'label' => 'Send with',
                    'config' => 'mail.default',
                    'env' => 'MAIL_MAILER',
                    'options' => ['smtp' => 'SMTP server', 'log' => 'Log file only (nothing is sent)'],
                    'rules' => 'in:smtp,log',
                ],
                'mail_host' => [
                    'label' => 'SMTP host',
                    'config' => 'mail.mailers.smtp.host',
                    'env' => 'MAIL_HOST',
                    'rules' => 'string|max:255|regex:/^[A-Za-z0-9.\-]+$/',
                    'placeholder' => 'mail.example.com',
                ],
                'mail_port' => [
                    'label' => 'Port',
                    'config' => 'mail.mailers.smtp.port',
                    'env' => 'MAIL_PORT',
                    'cast' => 'int',
                    'rules' => 'integer|min:1|max:65535',
                    'placeholder' => '465 or 587',
                ],
                'mail_scheme' => [
                    'label' => 'Security',
                    'config' => 'mail.mailers.smtp.scheme',
                    'env' => 'MAIL_SCHEME',
                    'options' => [
                        'auto' => 'Automatic (SSL on port 465, STARTTLS otherwise)',
                        'smtps' => 'SSL/TLS',
                        'smtp' => 'STARTTLS / plain',
                    ],
                    'null_option' => 'auto',
                    'rules' => 'in:auto,smtp,smtps',
                ],
                'mail_username' => [
                    'label' => 'Username',
                    'config' => 'mail.mailers.smtp.username',
                    'env' => 'MAIL_USERNAME',
                    'rules' => 'string|max:255',
                    'placeholder' => 'Usually the full email address',
                ],
                'mail_password' => [
                    'label' => 'Password',
                    'config' => 'mail.mailers.smtp.password',
                    'env' => 'MAIL_PASSWORD',
                    'secret' => true,
                    'hide_tail' => true,
                    'rules' => 'string|max:255',
                ],
                'mail_from_address' => [
                    'label' => 'From address',
                    'config' => 'mail.from.address',
                    'env' => 'MAIL_FROM_ADDRESS',
                    'rules' => 'email|max:255',
                    'placeholder' => 'noreply@example.com',
                    'help' => 'Most providers only deliver mail sent from an address on the account.',
                ],
                'mail_from_name' => [
                    'label' => 'From name',
                    'config' => 'mail.from.name',
                    'env' => 'MAIL_FROM_NAME',
                    'rules' => 'string|max:100',
                ],
            ],
        ],
        // Filled in on its own page (Admin → WhatsApp), step by step with the guide.
        'whatsapp' => [
            'title' => 'WhatsApp',
            'used_for' => 'Important notices on WhatsApp for fellows who agree, and their answers on the Support page.',
            'fields' => [
                'whatsapp_mode' => ['label' => 'WhatsApp notices', 'config' => 'whatsapp.mode', 'env' => 'WHATSAPP_MODE',
                    'options' => ['off' => 'Off', 'test' => 'Test: only the team', 'on' => 'On'], 'rules' => 'in:off,test,on'],
                'whatsapp_phone_number_id' => ['label' => 'Phone number ID', 'config' => 'whatsapp.phone_number_id', 'env' => 'WHATSAPP_PHONE_NUMBER_ID', 'rules' => 'string|regex:/^\d{5,30}$/'],
                'whatsapp_account_id' => ['label' => 'WhatsApp account ID', 'config' => 'whatsapp.account_id', 'env' => 'WHATSAPP_ACCOUNT_ID', 'rules' => 'string|regex:/^\d{5,30}$/'],
                'whatsapp_token' => ['label' => 'Access key', 'config' => 'whatsapp.token', 'env' => 'WHATSAPP_TOKEN', 'secret' => true, 'rules' => 'string|min:20|max:1000'],
                'whatsapp_app_secret' => ['label' => 'App secret', 'config' => 'whatsapp.app_secret', 'env' => 'WHATSAPP_APP_SECRET', 'secret' => true, 'rules' => 'string|regex:/^[a-f0-9]{20,100}$/i'],
            ],
        ],
        'fapshi' => [
            'title' => 'Fapshi (Mobile Money)',
            'used_for' => 'Fellows pay fees and penalties online with MTN Mobile Money or Orange Money. Payments are confirmed automatically and clear a penalty hold at once.',
            'fields' => [
                'fapshi_enabled' => [
                    'label' => 'Online payment',
                    'config' => 'fapshi.enabled',
                    'env' => 'FAPSHI_ENABLED',
                    'options' => ['0' => 'Off (receipt upload only)', '1' => 'On (fellows see "Pay with Mobile Money")'],
                    'rules' => 'in:0,1',
                    'help' => 'Test with the keys first. Turn on only when the test passes.',
                ],
                'fapshi_environment' => [
                    'label' => 'Environment',
                    'config' => 'fapshi.environment',
                    'env' => 'FAPSHI_ENV',
                    'options' => ['sandbox' => 'Sandbox (test money)', 'live' => 'Live (real money)'],
                    'rules' => 'in:sandbox,live',
                    'help' => 'Sandbox keys start with FAK_TEST_. Live keys need a verified (KYC) Fapshi account.',
                ],
                'fapshi_api_user' => [
                    'label' => 'API user',
                    'config' => 'fapshi.api_user',
                    'env' => 'FAPSHI_API_USER',
                    'rules' => 'string|max:100|regex:/^[A-Za-z0-9_\-]+$/',
                    'placeholder' => 'apiuser of the Fapshi service',
                    'help' => 'Fapshi dashboard → your service → API keys.',
                ],
                'fapshi_api_key' => [
                    'label' => 'API key',
                    'config' => 'fapshi.api_key',
                    'env' => 'FAPSHI_API_KEY',
                    'secret' => true,
                    'rules' => 'string|max:200',
                    'placeholder' => 'FAK_TEST_... or FAK_...',
                    'help' => 'A live key is shown only once in Fapshi. Generating a new one revokes the old.',
                ],
                'fapshi_webhook_secret' => [
                    'label' => 'Webhook secret',
                    'config' => 'fapshi.webhook_secret',
                    'env' => 'FAPSHI_WEBHOOK_SECRET',
                    'secret' => true,
                    'rules' => 'string|min:16|max:200',
                    'placeholder' => 'A long random string you also enter in Fapshi',
                    'help' => 'Enter the same secret and the webhook address shown below in the Fapshi dashboard. Without it, payments are still confirmed, only up to 5 minutes later.',
                ],
                'fapshi_surcharge_percent' => [
                    'label' => 'Commission passed to the payer (%)',
                    'config' => 'fapshi.surcharge_percent',
                    'env' => 'FAPSHI_SURCHARGE_PERCENT',
                    'rules' => 'numeric|min:0|max:20',
                    'placeholder' => '0',
                    'help' => '0 = the platform absorbs Fapshi\'s commission. Otherwise this percentage is added to what the fellow pays, rounded up. The fee is always credited in full.',
                ],
            ],
        ],
    ];

    /** Config values as loaded from .env / config files, before any override. */
    protected array $originals = [];

    /** Fingerprint of the mail settings last applied, to reset cached mailers. */
    protected ?string $appliedMail = null;

    public static function groupExists(string $group): bool
    {
        return isset(self::GROUPS[$group]);
    }

    public static function fields(string $group): array
    {
        return self::GROUPS[$group]['fields'] ?? [];
    }

    public static function allFields(): array
    {
        return array_merge(...array_values(array_map(fn ($g) => $g['fields'], self::GROUPS)));
    }

    /**
     * Push saved values into the running config. Never throws: a missing
     * table or unreachable database leaves .env values in place.
     */
    public function apply(): void
    {
        try {
            $this->rememberOriginals();
            $saved = $this->saved();
        } catch (\Throwable) {
            return;
        }

        foreach (self::allFields() as $key => $field) {
            config([$field['config'] => $this->toConfig($field, $this->resolve($key, $saved))]);
        }

        $mail = md5(serialize([config('mail.default'), config('mail.mailers.smtp'), config('mail.from')]));
        if ($this->appliedMail !== null && $this->appliedMail !== $mail && app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }
        $this->appliedMail = $mail;
    }

    /**
     * What the page shows for one group: where each value comes from, the
     * form value for plain fields and a masked hint for secrets.
     */
    public function status(string $group): array
    {
        $this->rememberOriginals();
        $saved = $this->saved();
        $meta = IntegrationCredential::whereIn('key', array_keys(self::fields($group)))
            ->with('updatedBy:id,name')
            ->get()
            ->keyBy('key');

        $rows = [];
        foreach (self::fields($group) as $key => $field) {
            $base = $this->base($key);
            $effective = $this->resolve($key, $saved);
            $isSaved = array_key_exists($key, $saved);
            $secret = !empty($field['secret']);

            $rows[$key] = $field + [
                'key' => $key,
                'source' => $isSaved ? 'dashboard' : (filled($base) ? 'env' : 'none'),
                'is_set' => filled($effective),
                'value' => $secret ? '' : (string) ($isSaved ? $saved[$key] : ($base ?? '')),
                'masked' => $secret && filled($effective) ? $this->mask((string) $effective, !empty($field['hide_tail'])) : null,
                'updated_at' => $meta[$key]->updated_at ?? null,
                'updated_by' => $meta[$key]->updatedBy->name ?? null,
            ];
        }

        return $rows;
    }

    /**
     * Save a group from the form. Secrets: blank keeps the current value,
     * the remove box deletes it. Plain fields: blank or equal to .env means
     * "use .env". Returns what changed (secret values never included).
     */
    public function save(string $group, array $values, array $remove, User $by): array
    {
        $this->rememberOriginals();
        $saved = $this->saved();
        $changes = [];

        foreach (self::fields($group) as $key => $field) {
            $value = trim((string) ($values[$key] ?? ''));

            if (!empty($field['secret'])) {
                if (!empty($remove[$key])) {
                    if (array_key_exists($key, $saved)) {
                        IntegrationCredential::where('key', $key)->delete();
                        $changes[$key] = 'removed (back to .env)';
                    }
                    continue;
                }
                if ($value !== '' && $value !== ($saved[$key] ?? null)) {
                    $this->store($key, $value, $by);
                    $changes[$key] = 'updated';
                }
                continue;
            }

            $base = (string) ($this->base($key) ?? '');
            if ($value === '' || $value === $base) {
                if (array_key_exists($key, $saved)) {
                    IntegrationCredential::where('key', $key)->delete();
                    $changes[$key] = $base === '' ? 'cleared' : "back to .env ({$base})";
                }
                continue;
            }
            if ($value !== ($saved[$key] ?? null)) {
                $this->store($key, $value, $by);
                $changes[$key] = $value;
            }
        }

        if ($changes) {
            Cache::forget(self::CACHE_KEY);
            $this->apply();

            AuditLog::create([
                'admin_id' => $by->id,
                'action' => 'integration_settings_updated',
                'auditable_type' => IntegrationCredential::class,
                'auditable_id' => 'integration_' . $group,
                'justification' => self::GROUPS[$group]['title'] . ' integration settings changed',
                'new_values' => $changes,
            ]);
        }

        return $changes;
    }

    /**
     * The values a test should use: what is typed in the form, falling back
     * to the current settings for blank secrets. Nothing is saved.
     */
    public function valuesForTest(string $group, array $values, array $remove): array
    {
        $this->rememberOriginals();
        $saved = $this->saved();
        $result = [];

        foreach (self::fields($group) as $key => $field) {
            $typed = trim((string) ($values[$key] ?? ''));
            if (!empty($field['secret'])) {
                $value = match (true) {
                    !empty($remove[$key]) => $this->base($key),
                    $typed !== '' => $typed,
                    default => $this->resolve($key, $saved),
                };
            } else {
                $value = $typed !== '' ? $typed : $this->base($key);
            }
            $result[$key] = $value;
        }

        foreach (self::fields($group) as $key => $field) {
            if (isset($field['follows']) && blank($result[$key])) {
                $result[$key] = $result[$field['follows']] ?? null;
            }
            $result[$key] = $this->toConfig($field, $result[$key]);
        }

        return $result;
    }

    /**
     * Decrypted saved values, keyed by field. The cache holds ciphertext only.
     */
    public function saved(): array
    {
        $rows = Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('integration_credentials')->pluck('value', 'key')->all());

        $values = [];
        foreach ($rows as $key => $cipher) {
            try {
                $values[$key] = Crypt::decryptString($cipher);
            } catch (DecryptException) {
                // APP_KEY changed since it was saved: treat as not set.
                Log::warning("Integration setting {$key} could not be decrypted (APP_KEY changed?); using .env instead.");
            }
        }

        return $values;
    }

    protected function store(string $key, string $value, User $by): void
    {
        IntegrationCredential::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $by->id]);
    }

    protected function rememberOriginals(): void
    {
        foreach (self::allFields() as $field) {
            if (!array_key_exists($field['config'], $this->originals)) {
                $this->originals[$field['config']] = config($field['config']);
            }
        }
    }

    /**
     * The .env value of a field, as a form value. A review model that only
     * mirrors the interview model counts as unset, so it keeps following it.
     */
    protected function base(string $key): mixed
    {
        $field = self::allFields()[$key];
        $value = $this->originals[$field['config']] ?? null;

        if (isset($field['follows'])) {
            $leader = self::allFields()[$field['follows']];
            if ($value === ($this->originals[$leader['config']] ?? null)) {
                return null;
            }
        }
        if ($value === null && isset($field['null_option'])) {
            return $field['null_option'];
        }

        return $value === null ? null : (string) $value;
    }

    /** Effective form-level value: saved, else .env, else the field it follows. */
    protected function resolve(string $key, array $saved): mixed
    {
        $value = array_key_exists($key, $saved) ? $saved[$key] : $this->base($key);
        $field = self::allFields()[$key];

        if (blank($value) && isset($field['follows'])) {
            return $this->resolve($field['follows'], $saved);
        }

        return $value;
    }

    protected function toConfig(array $field, mixed $value): mixed
    {
        if (isset($field['null_option']) && $value === $field['null_option']) {
            return null;
        }
        if (($field['cast'] ?? null) === 'int' && filled($value)) {
            return (int) $value;
        }

        return $value === '' ? null : $value;
    }

    protected function mask(string $value, bool $hideTail): string
    {
        if ($hideTail || mb_strlen($value) < 12) {
            return '••••••••';
        }

        return '••••••••' . mb_substr($value, -4);
    }
}
