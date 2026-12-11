<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One generated input file (kept in private storage) and its expected output (encrypted, never sent to a page). */
class KickstartInput extends Model
{
    use HasUuids;

    protected $fillable = ['test_set_id', 'variant', 'path', 'expected'];

    protected $hidden = ['expected', 'path'];

    protected function casts(): array
    {
        return ['expected' => 'encrypted', 'variant' => 'integer'];
    }

    public function testSet(): BelongsTo
    {
        return $this->belongsTo(KickstartTestSet::class, 'test_set_id');
    }
}
