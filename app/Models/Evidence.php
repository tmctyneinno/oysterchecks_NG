<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A file attached as evidence to an alert, case, incident, finding, ...
 * Files live on the local "evidence" path; the SHA-256 proves integrity.
 */
class Evidence extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'evidence';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'entity_id' => 'integer', 'created_at' => 'datetime'];
    }

    public static function countFor(string $type, int $id): int
    {
        return static::where('entity_type', $type)->where('entity_id', $id)->count();
    }
}
