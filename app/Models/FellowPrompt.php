<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FellowPrompt extends Model
{
    public $timestamps = false;

    protected $fillable = ['fellow_id', 'key', 'seen_at'];

    protected function casts(): array
    {
        return ['seen_at' => 'datetime'];
    }
}
