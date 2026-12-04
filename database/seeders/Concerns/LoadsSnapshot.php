<?php

namespace Database\Seeders\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Fluent;

/**
 * Reads the web app's demo snapshot (database/seeders/data/*.json).
 * Like the web app, every timestamp is shifted so the data looks live today.
 */
trait LoadsSnapshot
{
    /** Moment the snapshot was captured from the web app. */
    protected string $capturedAt = '2026-10-29T06:31:24Z';

    /** @var array<string, int> business unit name => id */
    protected array $units = [];

    /** @return array<int, Fluent> */
    protected function data(string $name): array
    {
        $offset = now()->getTimestamp() - Carbon::parse($this->capturedAt)->getTimestamp();
        $json = file_get_contents(database_path("seeders/data/$name.json"));

        $json = preg_replace_callback(
            '/\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,3})?Z/',
            fn ($m) => Carbon::parse($m[0])->addSeconds($offset)->utc()->format('Y-m-d H:i:s'),
            $json,
        );

        return array_map(fn (array $row) => new Fluent($row), json_decode($json, true));
    }

    protected function unit(?string $name): ?int
    {
        return $name ? ($this->units[$name] ?? null) : null;
    }

    /** Insert with explicit attributes while still firing model events. */
    protected function make(string $model, array $attributes): Model
    {
        $record = new $model;
        $record->forceFill($attributes)->save();

        return $record;
    }
}
