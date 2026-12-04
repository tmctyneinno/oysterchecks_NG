<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\EvidenceResource;
use App\Models\Alert;
use App\Models\Evidence;
use App\Services\AlertService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Evidence files attached to alerts, cases, incidents, findings, ...
 * Stored privately on the "local" disk under evidence/, with a SHA-256 fingerprint.
 */
class EvidenceController extends ApiController
{
    /** GET /api/evidence?entityType=alert&entityId=58 */
    public function index(Request $request): AnonymousResourceCollection
    {
        return EvidenceResource::collection(
            Evidence::where('entity_type', (string) $request->query('entityType'))
                ->where('entity_id', (int) $request->query('entityId'))
                ->latest('id')->get()
        );
    }

    /** POST /api/evidence (multipart: entityType, entityId, file) — max 15 MB. */
    public function store(Request $request): EvidenceResource
    {
        $user = $this->user();
        $type = (string) $request->input('entityType');
        $entityId = filter_var($request->input('entityId'), FILTER_VALIDATE_INT);
        $permission = config("oyster_rules.evidence_permissions.$type");

        (! $permission || $entityId === false) && $this->fail(400, 'Unknown evidence target');
        $user->hasPermission($permission) || $this->fail(403, 'Your role cannot attach evidence here');
        $file = $request->file('file');
        (! $file || ! $file->isValid() || ! $file->getSize()) && $this->fail(400, 'No file uploaded');
        $file->getSize() > config('oyster_rules.evidence_max_kb') * 1024 && $this->fail(413, 'File exceeds 15 MB limit');

        $evidence = Evidence::create([
            'entity_type' => $type,
            'entity_id' => $entityId,
            'filename' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $file->getClientMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'path' => $file->store("evidence/$type/$entityId", 'local'),
            'uploaded_by_id' => $user->id,
            'uploaded_by_name' => $user->name,
        ]);

        if ($type === 'alert' && ($alert = Alert::find($entityId))) {
            AlertService::event($alert, $user, 'evidence', "Evidence uploaded: {$evidence->filename}");
        }
        $this->logAudit('evidence.uploaded', $type, $entityId, ['filename' => $evidence->filename, 'sha256' => $evidence->sha256]);

        return new EvidenceResource($evidence);
    }

    /** GET /api/evidence/{id} — download the file. */
    public function download(int $id): StreamedResponse
    {
        /** @var Evidence $evidence */
        $evidence = $this->findOr404(Evidence::class, $id, 'Evidence');
        Storage::disk('local')->exists($evidence->path) || $this->fail(404, 'Evidence file is missing');
        $this->logAudit('evidence.downloaded', $evidence->entity_type, $evidence->entity_id, ['filename' => $evidence->filename]);

        return Storage::disk('local')->download($evidence->path, $evidence->filename, ['Content-Type' => $evidence->mime]);
    }
}
