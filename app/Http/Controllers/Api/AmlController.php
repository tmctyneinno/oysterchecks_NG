<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\AmlCaseResource;
use App\Http\Resources\Api\CustomerResource;
use App\Http\Resources\Api\EvidenceResource;
use App\Http\Resources\Api\TransactionResource;
use App\Models\AmlCase;
use App\Models\Customer;
use App\Models\Evidence;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Notifier;
use App\Services\Scoring;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Financial crime: AML overview, cases & SARs, transaction screening, customer due diligence.
 */
class AmlController extends ApiController
{
    private const PIPELINE = ['new' => 'New', 'under_review' => 'Under review', 'escalated' => 'Escalated',
        'sar_decided' => 'SAR decided', 'sar_submitted' => 'SAR submitted', 'closed' => 'Closed'];

    /** GET /api/aml/overview */
    public function overview(): JsonResponse
    {
        $this->authorizeTo('aml:read');
        $cases = AmlCase::all();
        $open = $cases->whereNotIn('status', ['closed', 'sar_submitted']);
        $submitted = $cases->where('status', 'sar_submitted')->filter(fn ($c) => $c->sar_decision_at && $c->sar_submitted_at);
        $finished = $cases->whereIn('status', ['closed', 'sar_submitted']);
        $recentTx = Transaction::where('occurred_at', '>=', now()->subDay())->get();
        $sarDays = config('oyster_rules.sar_submission_days', 7);

        return response()->json([
            'openCases' => $open->count(),
            'highScore' => $open->where('score', '>=', 70)->count(),
            'pipeline' => collect(self::PIPELINE)->map(fn ($stage, $key) => [
                'stage' => $stage, 'key' => $key, 'count' => $cases->where('status', $key)->count(),
            ])->values(),
            'sarOverdue' => $cases->where('status', 'sar_decided')->filter(fn ($c) => $c->sar_decision_at?->lt(now()->subDays($sarDays)))->count(),
            'avgDaysToSubmit' => $submitted->isEmpty() ? null
                : (int) round($submitted->avg(fn ($c) => $c->sar_decision_at->diffInDays($c->sar_submitted_at, true))),
            'falsePositiveRate' => $finished->isEmpty() ? 0
                : (int) round($finished->where('status', 'closed')->count() / $finished->count() * 100),
            'customers' => [
                'total' => Customer::count(),
                'pendingKyc' => Customer::where('kyc_status', 'pending')->count(),
                'high' => Customer::where('risk_rating', 'high')->count(),
                'eddOutstanding' => Customer::whereIn('edd_status', ['required', 'in_progress'])->count(),
                'pep' => Customer::where('pep', true)->count(),
                'sanctionsReview' => Customer::whereIn('sanctions_status', ['potential_match', 'confirmed_match'])->count(),
            ],
            'transactions24h' => [
                'count' => $recentTx->count(),
                'value' => (float) $recentTx->sum('amount'),
                'pendingHighValue' => Transaction::where('screening_status', 'pending')->where('amount', '>=', 10000)->count(),
            ],
        ]);
    }

    /** GET /api/aml/cases */
    public function cases(): AnonymousResourceCollection
    {
        $this->authorizeTo('aml:read');

        return AmlCaseResource::collection(AmlCase::with(['customer', 'analyst'])->latest('opened_at')->get());
    }

    /** GET /api/aml/cases/{id} — full customer, transactions, evidence. */
    public function showCase(int $id): JsonResponse
    {
        $user = $this->authorizeTo('aml:read');
        /** @var AmlCase $case */
        $case = $this->findOr404(AmlCase::class, $id, 'Case');
        $case->load(['customer.businessUnit', 'analyst', 'transaction.customer']);

        $transactions = $case->transaction
            ? collect([$case->transaction])
            : Transaction::with('customer')->where('customer_id', $case->customer_id)->latest('occurred_at')->limit(10)->get();

        return response()->json(array_merge((new AmlCaseResource($case))->resolve(), [
            'customer' => $case->customer ? (new CustomerResource($case->customer))->resolve() : null,
            'transactions' => TransactionResource::collection($transactions)->resolve(),
            'flaggedTransactionId' => $case->transaction_id,
            'evidence' => EvidenceResource::collection(Evidence::where('entity_type', 'aml_case')->where('entity_id', $case->id)->get())->resolve(),
            'canSubmitSar' => $user->hasPermission('sar:submit'),
        ]));
    }

    /**
     * POST /api/aml/cases/{id}/{action}
     * action: assign {analystId} | escalate {note} | dismiss {outcome} | sar-decision {grounds} | sar-submit {ncaReference}
     */
    public function caseAction(Request $request, int $id, string $action): AmlCaseResource
    {
        $this->authorizeTo(in_array($action, ['sar-decision', 'sar-submit'], true) ? 'sar:submit' : 'aml:write');
        /** @var AmlCase $case */
        $case = $this->findOr404(AmlCase::class, $id, 'Case');
        in_array($case->status, ['closed', 'sar_submitted'], true) && $this->fail(409, 'Case is closed');
        $b = $this->body($request);

        switch ($action) {
            case 'assign':
                $analyst = $this->userExists($b['analystId'] ?? null, 'Unknown analyst');
                $case->update(['analyst_id' => $analyst, 'status' => $case->status === 'new' ? 'under_review' : $case->status]);
                Notifier::user($analyst, ['severity' => 'info', 'title' => "AML case {$case->ref} assigned to you", 'link' => "/aml?case={$case->id}"]);
                break;
            case 'escalate':
                $note = $this->text($b['note'] ?? null, 5, 'Add an escalation note (at least 5 characters)');
                $case->update(['status' => 'escalated']);
                Notifier::role('MLRO', ['severity' => 'high', 'title' => "AML case escalated: {$case->ref}", 'body' => $note, 'link' => "/aml?case={$case->id}"]);
                break;
            case 'dismiss':
                $case->update([
                    'status' => 'closed', 'closed_at' => now(),
                    'outcome' => $this->text($b['outcome'] ?? null, 10, 'Record the outcome (at least 10 characters)'),
                ]);
                break;
            case 'sar-decision':
                $grounds = $this->text($b['grounds'] ?? null, 20, 'State the grounds for suspicion (at least 20 characters)');
                $c = $case->customer;
                $case->update([
                    'status' => 'sar_decided',
                    'sar_decision_at' => now(),
                    'sar_grounds' => implode("\n", [
                        "SUBJECT: {$c->name} ({$c->ref}), {$c->type}, {$c->country}",
                        "CASE: {$case->ref}, opened {$case->opened_at->toDateString()}, risk score {$case->score}/100",
                        'RISK FACTORS: '.collect($case->score_factors ?? [])->pluck('factor')->implode('; '),
                        "GROUNDS FOR SUSPICION: $grounds",
                    ]),
                ]);
                break;
            case 'sar-submit':
                $case->status !== 'sar_decided' && $this->fail(409, 'Record a SAR decision first');
                $case->update([
                    'status' => 'sar_submitted', 'sar_submitted_at' => now(), 'closed_at' => now(),
                    'nca_reference' => $this->text($b['ncaReference'] ?? null, 5, 'Enter the NCA reference (at least 5 characters)'),
                ]);
                break;
            default:
                $this->fail(404, 'Unknown action');
        }

        $this->logAudit('aml.'.str_replace('-', '_', $action), 'aml_case', $case->id, ['ref' => $case->ref, 'status' => $case->status]);

        return new AmlCaseResource($case->fresh(['customer', 'analyst']));
    }

    /** GET /api/aml/transactions?pending=1 */
    public function transactions(Request $request): AnonymousResourceCollection
    {
        $this->authorizeTo('aml:read');
        $query = Transaction::with('customer')->latest('occurred_at');
        if ($request->boolean('pending')) {
            $query->where('screening_status', 'pending');
        }

        return TransactionResource::collection($query->get());
    }

    /** POST /api/aml/transactions/{id}/screen  {result: clear|hit, note} → {result, caseRef} */
    public function screen(Request $request, int $id): JsonResponse
    {
        $user = $this->authorizeTo('aml:write');
        /** @var Transaction $tx */
        $tx = $this->findOr404(Transaction::class, $id, 'Transaction');
        $tx->screening_status !== 'pending' && $this->fail(409, 'Transaction already screened');
        $b = $this->body($request);
        $result = in_array($b['result'] ?? null, ['clear', 'hit'], true) ? $b['result'] : $this->fail(400, 'Result must be clear or hit');
        $note = $this->text($b['note'] ?? null, 5, 'Record the screening rationale (at least 5 characters)');

        $tx->update(['screening_status' => $result]);
        $caseRef = null;

        if ($result === 'hit') {
            $customer = $tx->customer;
            $score = Scoring::aml([
                'sanctionsStatus' => $customer->sanctions_status, 'pep' => $customer->pep, 'adverseMedia' => $customer->adverse_media,
                'riskRating' => $customer->risk_rating, 'country' => $customer->country,
                'counterpartyCountry' => $tx->counterparty_country, 'amount' => (float) $tx->amount,
            ]);
            $caseRef = AmlCase::create([
                'customer_id' => $customer->id, 'transaction_id' => $tx->id, 'type' => 'transaction',
                'score' => $score['score'], 'score_factors' => $score['factors'], 'status' => 'under_review',
                'analyst_id' => $user->id, 'opened_at' => now(),
            ])->ref;
        }
        $this->logAudit('transaction.screened', 'transaction', $tx->id, ['ref' => $tx->ref, 'result' => $result, 'caseRef' => $caseRef, 'note' => $note]);

        return response()->json(['result' => $result, 'caseRef' => $caseRef]);
    }

    /** GET /api/aml/customers */
    public function customers(): AnonymousResourceCollection
    {
        $this->authorizeTo('aml:read');

        return CustomerResource::collection($this->scoped(Customer::with('businessUnit'))->orderBy('ref')->get());
    }

    /**
     * POST /api/aml/customers/{id}/{action}
     * action: verify-kyc {note} | refresh-kyc {note} | start-edd | complete-edd {sourceOfFunds, uboVerified, seniorApproverId}
     *         | rescreen {result: clear|potential_match|confirmed_match}
     */
    public function customerAction(Request $request, int $id, string $action): CustomerResource
    {
        $user = $this->authorizeTo('aml:write');
        /** @var Customer $customer */
        $customer = $this->findOr404(Customer::class, $id, 'Customer');
        $b = $this->body($request);

        switch ($action) {
            case 'verify-kyc':
                $this->text($b['note'] ?? null, 5, 'Add a verification note (at least 5 characters)');
                $customer->sanctions_status === 'pending' && $this->fail(409, 'Sanctions screening must complete before KYC verification');
                $customer->update(['kyc_status' => 'verified', 'kyc_verified_at' => now(), 'kyc_expires_at' => now()->addYear()]);
                break;
            case 'refresh-kyc':
                $this->text($b['note'] ?? null, 5, 'Add a note (at least 5 characters)');
                $customer->update(['kyc_verified_at' => now(), 'kyc_expires_at' => now()->addYear()]);
                break;
            case 'start-edd':
                $customer->update(['edd_status' => 'in_progress']);
                break;
            case 'complete-edd':
                $this->text($b['sourceOfFunds'] ?? null, 10, 'Describe the source of funds (at least 10 characters)');
                ($b['uboVerified'] ?? null) !== true && $this->fail(400, 'Confirm beneficial ownership has been verified');
                (int) ($b['seniorApproverId'] ?? 0) === $user->id && $this->fail(403, 'Senior approval must come from someone other than the preparer');
                $approver = User::find($b['seniorApproverId'] ?? null);
                (! $approver || ! in_array($approver->role, ['MLRO', 'CCO', 'CRO'], true)) && $this->fail(400, 'Approver must be MLRO, CCO or CRO');
                $customer->update(['edd_status' => 'complete', 'edd_completed_at' => now()]);
                Notifier::user($approver->id, ['severity' => 'info', 'title' => "EDD approval recorded for {$customer->ref}", 'link' => '/aml']);
                break;
            case 'rescreen':
                $result = $this->oneOf($b['result'] ?? null, 'sanctions_status', 'screening result');
                $score = Scoring::aml(['sanctionsStatus' => $result, 'pep' => $customer->pep, 'adverseMedia' => $customer->adverse_media,
                    'riskRating' => $customer->risk_rating, 'country' => $customer->country]);
                $changes = ['sanctions_status' => $result, 'risk_rating' => $result === 'clear' ? $customer->risk_rating : Scoring::ratingForScore($score['score'])];
                if ($changes['risk_rating'] === 'high' && $customer->edd_status === 'not_required') {
                    $changes['edd_status'] = 'required';
                }
                $customer->update($changes);
                if ($result !== 'clear') {
                    AmlCase::create([
                        'customer_id' => $customer->id, 'type' => 'sanctions', 'score' => $score['score'], 'score_factors' => $score['factors'],
                        'status' => $result === 'confirmed_match' ? 'escalated' : 'new', 'opened_at' => now(),
                    ]);
                    if ($result === 'confirmed_match') {
                        Notifier::role('MLRO', ['severity' => 'critical', 'title' => "Confirmed sanctions match: {$customer->ref}", 'link' => '/aml']);
                    }
                }
                break;
            default:
                $this->fail(404, 'Unknown action');
        }

        $this->logAudit('customer.'.str_replace('-', '_', $action), 'customer', $customer->id, array_filter(['ref' => $customer->ref, 'result' => $b['result'] ?? null]));

        return new CustomerResource($customer->fresh('businessUnit'));
    }
}
