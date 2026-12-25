<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Small facts about the WhatsApp connection: what Meta answered last, which notices are switched on. */
class WhatsAppState extends Model
{
    protected $table = 'whatsapp_states';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    public const CREATED_AT = null;

    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'array'];

    public static function read(string $key, mixed $default = null): mixed
    {
        return static::find($key)?->value ?? $default;
    }

    public static function write(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** Change a part of a value. One at a time: Meta can send several reports in the same second. */
    public static function change(string $key, callable $change): mixed
    {
        return Cache::lock("wa-state:{$key}", 10)->block(5, function () use ($key, $change) {
            $new = $change(static::read($key));
            static::write($key, $new);

            return $new;
        });
    }

    public static function forget(string ...$keys): void
    {
        static::whereIn('key', $keys)->delete();
    }

    public static function time(string $key): ?\Carbon\Carbon
    {
        $at = static::read($key);

        return is_string($at) ? \Carbon\Carbon::parse($at) : null;
    }
}
