<?php

namespace App\Models\Language;

use Illuminate\Database\Eloquent\Model;

/** One fellow's progress with one word: spaced practice box, right answers on separate days, and use in their own speech. */
class LanguageWord extends Model
{
    protected $fillable = ['fellow_id', 'track_id', 'term_key', 'box', 'due_on', 'times_right', 'times_wrong', 'right_days', 'last_right_on', 'last_practised_on', 'last_correct', 'used_count', 'owned_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'last_right_on' => 'date', 'last_practised_on' => 'date', 'last_correct' => 'boolean', 'owned_at' => 'datetime',
            'box' => 'integer', 'times_right' => 'integer', 'times_wrong' => 'integer', 'right_days' => 'integer', 'used_count' => 'integer'];
    }
}
