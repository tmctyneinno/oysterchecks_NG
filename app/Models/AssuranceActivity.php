<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Combined assurance map entry (three lines of defence).
 */
class AssuranceActivity extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'line' => 'integer',
            'planned_start' => 'datetime',
            'planned_end' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function controls(): BelongsToMany
    {
        return $this->belongsToMany(Control::class);
    }
}
