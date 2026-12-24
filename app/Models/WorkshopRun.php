<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How far one fellow is in the guided workshop of a lesson (see WorkshopService). */
class WorkshopRun extends Model
{
    protected $fillable = ['fellow_id', 'curriculum_activity_id', 'round', 'at', 'done', 'code', 'tries', 'game', 'finished_at'];

    protected $attributes = ['round' => 1, 'done' => '[]'];

    protected function casts(): array
    {
        return ['round' => 'integer', 'done' => 'array', 'tries' => 'array', 'game' => 'array', 'finished_at' => 'datetime'];
    }
}
