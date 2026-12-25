<?php

namespace App\Models;

use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person on WhatsApp: did they agree, did they stop, can they be reached. Without a user: a number we do not know. */
class WhatsAppContact extends Model
{
    protected $table = 'whatsapp_contacts';

    protected $fillable = ['user_id', 'number', 'wa_user_id', 'wrote_from', 'name', 'agreed_at', 'stopped_at', 'evening', 'source', 'problem', 'last_in_at', 'thanked_at'];

    protected $casts = ['agreed_at' => 'datetime', 'stopped_at' => 'datetime', 'evening' => 'boolean', 'last_in_at' => 'datetime', 'thanked_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class, 'contact_id');
    }

    public function scopeAgreed(Builder $q): Builder
    {
        return $q->whereNotNull('agreed_at')->whereNull('stopped_at');
    }

    /** People whose last words nobody of the team has answered yet. */
    public function scopeWaiting(Builder $q): Builder
    {
        return $q->whereHas('messages', fn ($m) => $m->where('direction', 'in')->where('status', 'received'));
    }

    /** How many people wait, for the menu. The menu is on every page of the team: it never breaks one. */
    public static function waitingCount(): int
    {
        try {
            return static::waiting()->count();
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    public function agrees(): bool
    {
        return $this->agreed_at !== null && $this->stopped_at === null;
    }

    /** Meta allows free writing for 24 hours after the person's last message (a few minutes kept in reserve). */
    public function canWrite(): bool
    {
        return $this->last_in_at !== null && $this->last_in_at->gt(now()->subHours(24)->addMinutes(5));
    }

    /** The same for our notices, which go to the number in the portal: it is open only when they wrote from that number. */
    public function noticesOpen(): bool
    {
        return $this->canWrite() && $this->wrote_from === null;
    }

    /** Where an answer goes: to the phone the question came from. */
    public function address(): ?string
    {
        return $this->wrote_from ?: ($this->number ?: $this->wa_user_id);
    }

    /** The contact of a user, with the number they have today. A number that wrote to us before keeps its history. */
    public static function of(User $user): self
    {
        $number = WhatsApp::digits($user->phone);
        $contact = static::where('user_id', $user->id)->first()
            ?? ($number ? static::whereNull('user_id')->where('number', $number)->first() : null)
            ?? new static();
        if ($contact->number !== $number) {
            // A new number: what we knew about the old one no longer counts, unless they already wrote from the new one.
            // A question that is still open keeps the phone it came from, so the team can answer it.
            $here = $number !== null && $contact->wrote_from === $number;
            $asked = !$here && $contact->canWrite() ? $contact->address() : null;
            $contact->fill(['number' => $number, 'problem' => null, 'wrote_from' => $asked]
                + ($here ? [] : ['wa_user_id' => null]) + ($here || $asked ? [] : ['last_in_at' => null]));
        }
        $contact->user_id = $user->id;
        if ($contact->isDirty() || !$contact->exists) {
            $contact->save();
        }

        return $contact;
    }

    /** Until when the team can write freely, in Cameroon time; null when that time is over. */
    public function openUntil(): ?string
    {
        return $this->canWrite() ? $this->last_in_at->copy()->addHours(24)->timezone(config('whatsapp.timezone'))->format('l H:i') : null;
    }

    public function label(): string
    {
        return $this->user?->name ?? ($this->name ? "{$this->name} (not in the portal)" : ($this->number ? "+{$this->number}" : 'Unknown person'));
    }
}
