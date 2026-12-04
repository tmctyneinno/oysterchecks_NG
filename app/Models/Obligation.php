<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A regulatory or legal obligation mapped to the controls that satisfy it.
 */
class Obligation extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'OB-';

    protected static int $refPad = 3;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'last_assessed_at' => 'datetime',
            'next_review_at' => 'datetime',
            'policy_ids' => 'array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function controls(): BelongsToMany
    {
        return $this->belongsToMany(Control::class);
    }
}
