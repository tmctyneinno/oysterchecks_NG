<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ProgrammePhase  (eager-load tasks) */
class ProgrammePhaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'startWeek' => $this->start_week,
            'endWeek' => $this->end_week,
            'scope' => $this->description,
            'gate' => $this->gate,
            'status' => $this->status,
            'signedOffAt' => iso($this->signed_off_at),
            'tasks' => $this->tasks->sortBy('id')->map(fn ($t) => self::task($t))->values()->all(),
            'progress' => $this->progress,
        ];
    }

    public static function task($t): array
    {
        return ['id' => $t->id, 'phaseId' => $t->programme_phase_id, 'title' => $t->title, 'done' => $t->done, 'doneAt' => iso($t->done_at)];
    }
}
