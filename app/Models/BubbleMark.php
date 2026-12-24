<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing a person has put away in the activity bubble: for good, or until a moment. */
class BubbleMark extends Model
{
    protected $fillable = ['user_id', 'key', 'until'];

    protected function casts(): array
    {
        return ['until' => 'datetime'];
    }
}
