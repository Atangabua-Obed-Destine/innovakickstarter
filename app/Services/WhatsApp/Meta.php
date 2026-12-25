<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** The calls to Meta's WhatsApp Cloud API. Knows nothing about fellows or notices. */
class Meta
{
    public static function mode(): string
    {
        $mode = (string) config('whatsapp.mode', 'off');

        return in_array($mode, ['test', 'on'], true) && self::hasKeys() ? $mode : 'off';
    }

    public static function hasKeys(): bool
    {
        return filled(config('whatsapp.phone_number_id')) && filled(config('whatsapp.token'));
    }

    /** @param string $to digits with the country code, or Meta's own user id */
    public function text(string $to, string $text, ?string $answerTo = null): Reply
    {
        return $this->message($to, ['type' => 'text', 'text' => ['preview_url' => false, 'body' => mb_substr($text, 0, 4000)]]
            + ($answerTo ? ['context' => ['message_id' => $answerTo]] : []));
    }

    /** @param string|null $link the last part of the address behind the button */
    public function template(string $to, string $name, array $values = [], ?string $link = null, string $language = 'en'): Reply
    {
        $components = $values ? [['type' => 'body', 'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v], array_values($values))]] : [];
        if ($link !== null) {
            $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $link]]];
        }

        return $this->message($to, ['type' => 'template', 'template' => ['name' => $name, 'language' => ['code' => $language]] + ($components ? ['components' => $components] : [])]);
    }

    /** Two blue ticks for the person who wrote. */
    public function seen(string $wamid): Reply
    {
        return $this->call('post', $this->number() . '/messages', ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $wamid]);
    }

    public function phone(): Reply
    {
        return $this->call('get', $this->number(), ['fields' => 'verified_name,display_phone_number,name_status,quality_rating,code_verification_status,status,platform_type']);
    }

    public function register(string $pin): Reply
    {
        return $this->call('post', $this->number() . '/register', ['messaging_product' => 'whatsapp', 'pin' => $pin]);
    }

    public function subscribe(): Reply
    {
        return $this->call('post', config('whatsapp.account_id') . '/subscribed_apps');
    }

    public function templates(): Reply
    {
        return $this->call('get', config('whatsapp.account_id') . '/message_templates', ['fields' => 'name,language,status,category,rejected_reason', 'limit' => 250]);
    }

    public function createTemplate(array $definition): Reply
    {
        return $this->call('post', config('whatsapp.account_id') . '/message_templates', $definition);
    }

    protected function message(string $to, array $message): Reply
    {
        // A phone number is digits only; Meta's own id for people without a visible number looks like "CM.1234…".
        $who = ctype_digit($to) ? ['to' => '+' . $to] : ['recipient' => $to];

        return $this->call('post', $this->number() . '/messages', ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual'] + $who + $message);
    }

    protected function number(): string
    {
        return (string) config('whatsapp.phone_number_id');
    }

    protected function call(string $method, string $path, array $data = []): Reply
    {
        try {
            $res = Http::withToken((string) config('whatsapp.token'))->acceptJson()->connectTimeout(8)->timeout(20)
                ->{$method}('https://graph.facebook.com/' . config('whatsapp.version') . '/' . ltrim($path, '/'), $data);
        } catch (ConnectionException $e) {
            // Never connected: safe to try again. Connected but no answer: the message may be on its way already.
            $never = preg_match('/cURL error (5|6|7|35|60)\b|Could not resolve|Connection refused|Failed to connect|Connection timed out after/i', $e->getMessage()) === 1;

            return new Reply(false, code: $never ? 'offline' : 'silent', unsure: !$never);
        }
        $json = (array) $res->json();
        if ($res->successful() && empty($json['error'])) {
            return new Reply(true, $json);
        }
        $err = (array) ($json['error'] ?? []);
        if ($method === 'post' && $res->serverError() && !isset($err['code'])) {
            return new Reply(false, code: 'silent', unsure: true); // something between us and Meta gave up: the message may be on its way
        }
        $code = (string) ($err['code'] ?? $res->status());
        if ($code === '100' && (int) ($err['error_subcode'] ?? 0) === 33) {
            $code = '100-33'; // "does not exist, or you may not see it": the account, not this one message
        }

        return new Reply(false, $json, $code,
            mb_substr(trim(($err['error_user_msg'] ?? $err['message'] ?? '') . ' ' . ($err['error_data']['details'] ?? '')), 0, 400));
    }
}
