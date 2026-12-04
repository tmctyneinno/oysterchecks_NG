<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminPanel;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Navbar "search anything": searches every module's searchable columns.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $term = trim((string) $request->query('q'));
        $groups = [];

        if (mb_strlen($term) >= 2) {
            foreach (AdminPanel::resources() as $class) {
                $columns = array_filter($class::$search, fn ($c) => ! str_contains($c, '.'));
                if (! $columns) {
                    continue;
                }

                $resource = app($class);
                $hits = $class::$model::query()
                    ->where(function (Builder $q) use ($columns, $term) {
                        foreach ($columns as $column) {
                            $q->orWhere($column, 'like', "%{$term}%");
                        }
                    })
                    ->limit(5)->get();

                if ($hits->isNotEmpty()) {
                    $groups[] = ['resource' => $resource, 'records' => $hits];
                }
            }
        }

        return view('admin.search', ['term' => $term, 'groups' => $groups]);
    }
}
