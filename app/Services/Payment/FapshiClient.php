<?php

namespace App\Services\Payment;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin HTTP wrapper around the Fapshi collection API
 * (https://docs.fapshi.com). No database and no money rules here:
 * FeeGatewayPayment owns those.
 *
 * Config is read on every call, not cached in the constructor, because the
 * Integrations page can change it at runtime (and before every queued job).
 */
class FapshiClient
{
    public const HOSTS = [
        'sandbox' => 'https://sandbox.fapshi.com',
        'live' => 'https://live.fapshi.com',
    ];

    public static function hostFor(string $environment): string
    {
        return self::HOSTS[$environment] ?? self::HOSTS['sandbox'];
    }

    protected function cfg(string $key, mixed $default = null): mixed
    {
        return config("fapshi.{$key}", $default);
    }

    public function isEnabled(): bool
    {
        return (bool) (int) $this->cfg('enabled', '0');
    }

    public function environment(): string
    {
        return $this->cfg('environment') === 'live' ? 'live' : 'sandbox';
    }

    public function isConfigured(): bool
    {
        return filled($this->cfg('api_user')) && filled($this->cfg('api_key'));
    }

    public function hasWebhookSecret(): bool
    {
        return filled($this->cfg('webhook_secret'));
    }

    /**
     * The environment the key belongs to when it differs from the selected
     * one (sandbox keys start with FAK_TEST_), else null. A live site on test
     * keys would take no money at all, so this blocks payments.
     */
    public function credentialEnvironmentMismatch(): ?string
    {
        $key = trim((string) $this->cfg('api_key', ''));
        if ($key === '') {
            return null;
        }
        $looksLike = str_starts_with($key, 'FAK_TEST_') ? 'sandbox' : 'live';

        return $looksLike === $this->environment() ? null : $looksLike;
    }

    /** Why online payment cannot be offered right now, or null when it can. */
    public function blocker(): ?string
    {
        return match (true) {
            !$this->isEnabled() => 'Online payment is switched off.',
            !$this->isConfigured() => 'The Fapshi API user and key are not set.',
            $this->credentialEnvironmentMismatch() !== null => 'The Fapshi key does not match the selected environment.',
            default => null,
        };
    }

    /** The environment decides the host; there is no separate URL setting. */
    public function baseUrl(): string
    {
        return self::hostFor($this->environment());
    }

    public function minimumAmount(): int
    {
        return (int) $this->cfg('minimum_amount', 100);
    }

    public function surchargePercent(): float
    {
        return max(0.0, min(20.0, (float) $this->cfg('surcharge_percent', 0)));
    }

    /** hash_equals so the comparison does not leak the secret through timing. No secret set = nobody is authentic. */
    public function webhookSecretMatches(?string $presented): bool
    {
        $expected = (string) $this->cfg('webhook_secret', '');

        return $expected !== '' && $presented !== null && hash_equals($expected, $presented);
    }

    /**
     * POST /initiate-pay → { message, link, transId, dateInitiated }.
     * amount: whole number ≥ 100; externalId/userId: 1-100 of [A-Za-z0-9_-].
     */
    public function initiatePay(array $payload): Response
    {
        return $this->http()->post($this->baseUrl() . '/initiate-pay', $payload);
    }

    /**
     * GET /payment-status/{transId}: the only trusted answer. status is
     * CREATED | PENDING | SUCCESSFUL | FAILED | EXPIRED. 6 calls/min per
     * transId; a 429 comes back as a response, not an exception.
     */
    public function paymentStatus(string $transId): Response
    {
        return $this->http()->get($this->baseUrl() . '/payment-status/' . rawurlencode($transId));
    }

    /** GET /balance: read-only, used to test credentials. */
    public function balance(): Response
    {
        return $this->http()->get($this->baseUrl() . '/balance');
    }

    protected function http(): PendingRequest
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Fapshi apiuser / apikey is not configured.');
        }

        return Http::timeout((int) $this->cfg('http_timeout', 20))
            ->acceptJson()
            ->asJson()
            ->withHeaders([
                'apiuser' => (string) $this->cfg('api_user'),
                'apikey' => (string) $this->cfg('api_key'),
            ]);
    }
}
