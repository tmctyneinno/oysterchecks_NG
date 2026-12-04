<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminPanel;
use App\Admin\Column;
use App\Admin\Resource;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Generic CRUD + workflow controller for every module registered in
 * App\Admin\AdminPanel. The module is resolved from the route name
 * (admin.{slug}.{action}).
 */
class ResourceController extends Controller
{
    private const PER_PAGE = [10, 25, 50, 100];

    protected function resource(Request $request): Resource
    {
        $slug = str($request->route()->getName())->after('admin.')->beforeLast('.')->value();

        return AdminPanel::resolve($slug);
    }

    protected function findRecord(Resource $resource, string $id): Model
    {
        return $resource->newQuery()->findOrFail($id);
    }

    public function index(Request $request): View|StreamedResponse
    {
        $resource = $this->resource($request);

        if ($request->query('export') === 'csv') {
            return $this->export($resource, $request);
        }

        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE, true) ? (int) $request->query('per_page') : 10;

        return view('admin.resources.index', [
            'resource' => $resource,
            'records' => $resource->indexQuery($request)->paginate($perPage)->withQueryString(),
            'perPageOptions' => self::PER_PAGE,
        ]);
    }

    public function create(Request $request): View
    {
        $resource = $this->resource($request);
        abort_unless($resource::$canCreate, 403);

        return view('admin.resources.form', ['resource' => $resource, 'record' => new ($resource::$model)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        abort_unless($resource::$canCreate, 403);

        $record = new ($resource::$model);
        $data = $request->validate($resource->rules($record));

        DB::transaction(fn () => $resource->save($record, $data));
        AuditLog::record($resource::$slug.'.created', $record, ['title' => $resource->title($record)]);

        return redirect($resource::route('show', $record->getKey()))
            ->with('success', $resource::$singular.' created successfully.');
    }

    public function show(Request $request, string $id): View
    {
        $resource = $this->resource($request);
        $record = $this->findRecord($resource, $id);

        return view('admin.resources.show', [
            'resource' => $resource,
            'record' => $record,
            'actions' => collect($resource->actions())->filter(fn ($a) => $a->isVisibleFor($record))->values(),
            'related' => $resource->related($record),
        ]);
    }

    public function edit(Request $request, string $id): View
    {
        $resource = $this->resource($request);
        abort_unless($resource::$canEdit, 403);

        return view('admin.resources.form', ['resource' => $resource, 'record' => $this->findRecord($resource, $id)]);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $resource = $this->resource($request);
        abort_unless($resource::$canEdit, 403);

        $record = $this->findRecord($resource, $id);
        $data = $request->validate($resource->rules($record));

        DB::transaction(fn () => $resource->save($record, $data));

        $changed = array_values(array_diff(array_keys($record->getChanges()), ['updated_at', 'password', 'remember_token', 'api_key']));
        AuditLog::record($resource::$slug.'.updated', $record, ['title' => $resource->title($record), 'fields' => $changed]);

        return redirect($resource::route('show', $record->getKey()))
            ->with('success', $resource::$singular.' updated successfully.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $resource = $this->resource($request);
        $record = $this->findRecord($resource, $id);

        if (! $resource->deletable($record)) {
            return back()->with('error', 'This '.strtolower($resource::$singular).' cannot be deleted.');
        }

        $title = $resource->title($record);
        $record->delete();
        AuditLog::record($resource::$slug.'.deleted', $record, ['title' => $title]);

        return redirect($resource::route('index'))->with('success', "{$resource::$singular} \"{$title}\" deleted.");
    }

    /** Run a workflow action (acknowledge, approve, sar-decision, ...). */
    public function action(Request $request, string $id, string $action): RedirectResponse
    {
        $resource = $this->resource($request);
        $record = $this->findRecord($resource, $id);
        $definition = $resource->action($action);

        abort_unless($definition && $definition->isVisibleFor($record), 404);

        $data = $request->validateWithBag('action_'.$action, $definition->rules());

        try {
            $message = DB::transaction(fn () => ($definition->handler)($record, $data));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditLog::record($resource::$slug.'.'.str_replace('-', '_', $action), $record, array_filter([
            'title' => $resource->title($record),
            ...collect($data)->except(['password'])->map(fn ($v) => is_string($v) ? str($v)->limit(200)->value() : $v)->all(),
        ]));

        return back()->with('success', is_string($message) ? $message : $definition->success);
    }

    protected function export(Resource $resource, Request $request): StreamedResponse
    {
        $columns = collect($resource->columns())->filter(fn (Column $c) => $c->exportable);
        $filename = $resource::$slug.'-'.now()->format('Y-m-d-His').'.csv';

        AuditLog::record($resource::$slug.'.exported', null, ['filters' => $request->except('export')]);

        return response()->streamDownload(function () use ($resource, $request, $columns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns->map->label->all());

            $resource->indexQuery($request)->chunk(500, function ($records) use ($out, $columns) {
                foreach ($records as $record) {
                    fputcsv($out, $columns->map(fn (Column $c) => $c->plain($record))->all());
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
