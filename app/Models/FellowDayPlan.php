<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One day's Today list as it was given to a fellow (see TodayService). */
class FellowDayPlan extends Model
{
    protected $fillable = ['fellow_id', 'day', 'tasks'];

    protected function casts(): array
    {
        return ['day' => 'date', 'tasks' => 'array'];
    }
}
