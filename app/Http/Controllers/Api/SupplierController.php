<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\SupplierResource;
use App\Models\Supplier;
use App\Services\Notifier;
use App\Services\Scoring;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Third-party risk management (TPRM).
 */
class SupplierController extends ApiController
{
    /** GET /api/suppliers */
    public function index(): AnonymousResourceCollection
    {
        $this->authorizeTo('tprm:read');

        return SupplierResource::collection(Supplier::with('owner')->orderBy('ref')->get());
    }

    /** POST /api/suppliers — onboarding; tier is calculated, not chosen. */
    public function store(Request $request): SupplierResource
    {
        $this->authorizeTo('tprm:write');
        $b = $this->body($request);
        $name = $this->text($b['name'] ?? null, 2, 'Name is required');
        $services = $this->text($b['services'] ?? null, 2, 'Describe the services');
        $country = strtoupper((string) ($b['country'] ?? ''));
        strlen($country) !== 2 && $this->fail(400, 'Use a two-letter country code');

        $supplier = Supplier::create([
            'name' => $name,
            'services' => $services,
            'owner_id' => isset($b['ownerId']) ? $this->userExists($b['ownerId'], 'Unknown owner') : $this->user()->id,
            'country' => $country,
            'tier' => Scoring::supplierTier(! empty($b['dataAccess']), (float) ($b['annualSpend'] ?? 0), ! empty($b['regulatoryCritical']), $country, null),
            'data_access' => ! empty($b['dataAccess']),
            'annual_spend' => (float) ($b['annualSpend'] ?? 0),
            'dd_status' => 'in_progress',
            'sanctions_status' => 'pending',
            'monitoring_flags' => [],
            'status' => 'onboarding',
            'contract_renewal_at' => $b['contractRenewalAt'] ?? null,
            'dpa_in_place' => ! empty($b['dpaInPlace']),
        ]);
        $this->logAudit('supplier.onboarded', 'supplier', $supplier->id, ['ref' => $supplier->ref, 'tier' => $supplier->tier]);

        return new SupplierResource($supplier->load('owner'));
    }

    /**
     * POST /api/suppliers/{id}/{action}
     * action: complete-dd {questionnaireScore, sanctionsStatus, regulatoryCritical?} | review {note, questionnaireScore?}
     *         | flag {flag} | clear-flags {note} | exit {note}
     */
    public function action(Request $request, int $id, string $action): SupplierResource
    {
        $this->authorizeTo('tprm:write');
        /** @var Supplier $supplier */
        $supplier = $this->findOr404(Supplier::class, $id, 'Supplier');
        $b = $this->body($request);
        $months = fn (string $tier) => config("oyster_rules.supplier_review_months.$tier", 24);

        switch ($action) {
            case 'complete-dd':
                $sanctions = $this->oneOf($b['sanctionsStatus'] ?? null, 'sanctions_status', 'sanctions status');
                $sanctions === 'confirmed_match' && $this->fail(409, 'Confirmed sanctions match. Onboarding cannot proceed. Escalate to the MLRO.');
                $score = (int) ($b['questionnaireScore'] ?? 0);
                $tier = Scoring::supplierTier($supplier->data_access, (float) $supplier->annual_spend, ! empty($b['regulatoryCritical']), $supplier->country, $score);
                $supplier->update([
                    'dd_status' => 'complete', 'questionnaire_score' => $score, 'sanctions_status' => $sanctions, 'tier' => $tier,
                    'status' => 'active', 'last_review_at' => now(), 'next_review_at' => now()->addMonths($months($tier)),
                ]);
                break;
            case 'review':
                $this->text($b['note'] ?? null, 5, 'Add a review note (at least 5 characters)');
                $supplier->update(array_filter([
                    'last_review_at' => now(), 'next_review_at' => now()->addMonths($months($supplier->tier)),
                    'questionnaire_score' => $b['questionnaireScore'] ?? null,
                ], fn ($v) => $v !== null));
                break;
            case 'flag':
                $flag = $this->text($b['flag'] ?? null, 3, 'Describe the flag (at least 3 characters)');
                $supplier->update(['monitoring_flags' => [...($supplier->monitoring_flags ?? []), $flag]]);
                if (in_array($supplier->tier, ['critical', 'high'], true)) {
                    Notifier::role('CCO', ['severity' => 'high', 'title' => "Supplier alert: {$supplier->name}", 'body' => $flag, 'link' => "/tprm?id={$supplier->id}"]);
                }
                break;
            case 'clear-flags':
                $this->text($b['note'] ?? null, 5, 'Add a note (at least 5 characters)');
                $supplier->update(['monitoring_flags' => []]);
                break;
            case 'exit':
                $this->text($b['note'] ?? null, 5, 'Add an exit note (at least 5 characters)');
                $supplier->update(['status' => 'exited', 'next_review_at' => null]);
                break;
            default:
                $this->fail(404, 'Unknown action');
        }

        $this->logAudit('supplier.'.str_replace('-', '_', $action), 'supplier', $supplier->id, ['ref' => $supplier->ref] + $b);

        return new SupplierResource($supplier->fresh('owner'));
    }
}
