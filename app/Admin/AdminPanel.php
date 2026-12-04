<?php

namespace App\Admin;

use App\Models\Alert;
use App\Models\AmlCase;
use App\Models\Incident;

/**
 * Registry of every admin module and the sidebar navigation.
 * Sections follow the OysterChecks web app's own navigation.
 */
class AdminPanel
{
    /** @return array<string, array<int, class-string<Resource>|string>> */
    public static function navigation(): array
    {
        return [
            'Monitoring' => [
                Resources\AlertResource::class,
                Resources\CcmRuleResource::class,
            ],
            'Risk & Controls' => [
                Resources\RiskResource::class,
                Resources\KriResource::class,
                Resources\ControlResource::class,
                Resources\ControlTestResource::class,
            ],
            'Compliance & Governance' => [
                Resources\ObligationResource::class,
                Resources\RegulatoryReportResource::class,
                Resources\PolicyResource::class,
            ],
            'Assurance & Audit' => [
                Resources\AssuranceActivityResource::class,
                Resources\AuditEngagementResource::class,
                Resources\AuditFindingResource::class,
                Resources\CsaSubmissionResource::class,
            ],
            'Financial Crime' => [
                Resources\AmlCaseResource::class,
                Resources\CustomerResource::class,
                Resources\TransactionResource::class,
            ],
            'Operations' => [
                Resources\IncidentResource::class,
                Resources\RemediationActionResource::class,
                Resources\SupplierResource::class,
                Resources\EsgMetricResource::class,
            ],
            'People & Security' => [
                Resources\EmployeeResource::class,
                Resources\AccessAccountResource::class,
            ],
            'Programme' => [
                Resources\ProgrammePhaseResource::class,
                Resources\ProgrammeTaskResource::class,
            ],
            'Administration' => [
                Resources\UserResource::class,
                Resources\BusinessUnitResource::class,
                Resources\IntegrationResource::class,
                Resources\AuditLogResource::class,
                Resources\AdminResource::class,
            ],
        ];
    }

    /** @return array<string, class-string<Resource>> slug => resource class */
    public static function resources(): array
    {
        return collect(static::navigation())->flatten()
            ->mapWithKeys(fn (string $class) => [$class::$slug => $class])
            ->all();
    }

    public static function resolve(string $slug): Resource
    {
        $class = static::resources()[$slug] ?? abort(404);

        return app($class);
    }

    /** The resource class that manages a given model, if any. */
    public static function forModel(string $modelClass): ?string
    {
        return collect(static::resources())->first(fn ($class) => $class::$model === $modelClass);
    }

    /** Live counters shown as sidebar badges. */
    public static function badges(): array
    {
        return rescue(fn () => [
            'alerts' => Alert::open()->count(),
            'aml-cases' => AmlCase::whereIn('status', AmlCase::OPEN_STATUSES)->count(),
            'incidents' => Incident::where('status', '!=', 'closed')->count(),
        ], [], false);
    }
}
