<?php

namespace App\Services;

use App\Models\Customer;

/**
 * Risk scoring formulas shared with the OysterChecks web app.
 */
class Scoring
{
    /**
     * AML risk score (0-100) with the contributing factors, strongest first.
     *
     * @param  array{sanctionsStatus?: string, pep?: bool, adverseMedia?: bool, riskRating?: string, country?: string,
     *               counterpartyCountry?: string, amount?: float, volumeZScore?: float}  $in
     * @return array{score: int, factors: array<int, array{factor: string, weight: int}>}
     */
    public static function aml(array $in): array
    {
        $countryRisk = Customer::countryRisk($in['country'] ?? null);
        $counterpartyRisk = isset($in['counterpartyCountry']) ? Customer::countryRisk($in['counterpartyCountry']) : null;
        $amount = (float) ($in['amount'] ?? 0);
        $z = (float) ($in['volumeZScore'] ?? 0);

        $rules = [
            [($in['sanctionsStatus'] ?? null) === 'confirmed_match', 'Confirmed sanctions match', 60],
            [($in['sanctionsStatus'] ?? null) === 'potential_match', 'Potential sanctions / PEP list match', 30],
            [! empty($in['pep']), 'Politically exposed person', 15],
            [! empty($in['adverseMedia']), 'Adverse media', 10],
            [($in['riskRating'] ?? null) === 'high', 'High customer risk rating', 15],
            [($in['riskRating'] ?? null) === 'enhanced', 'Enhanced customer risk rating', 8],
            [$countryRisk === 'high', 'High-risk customer jurisdiction', 12],
            [$countryRisk === 'medium', 'Medium-risk customer jurisdiction', 5],
            [$counterpartyRisk === 'high', 'High-risk counterparty jurisdiction', 18],
            [$counterpartyRisk === 'medium', 'Medium-risk counterparty jurisdiction', 6],
            [$amount >= 100000, 'Transaction ≥ £100k', 12],
            [$amount >= 10000 && $amount < 100000, 'Transaction ≥ £10k', 5],
            [$z > 3, sprintf('Volume %.1fσ above baseline', $z), 20],
        ];

        $factors = collect($rules)->filter(fn ($r) => $r[0])
            ->map(fn ($r) => ['factor' => $r[1], 'weight' => $r[2]])
            ->sortByDesc('weight')->values()->all();

        return ['score' => min(100, array_sum(array_column($factors, 'weight'))), 'factors' => $factors];
    }

    /** Customer risk rating implied by an AML score. */
    public static function ratingForScore(int $score): string
    {
        return $score >= 45 ? 'high' : ($score >= 20 ? 'enhanced' : 'standard');
    }

    /** Supplier tier from data access, spend, criticality, geography and questionnaire. */
    public static function supplierTier(bool $dataAccess, float $annualSpend, bool $regulatoryCritical, ?string $country, ?int $questionnaireScore): string
    {
        $points = 0;
        $points += $dataAccess ? 3 : 0;
        $points += $annualSpend >= 1_000_000 ? 3 : ($annualSpend >= 250_000 ? 2 : ($annualSpend >= 50_000 ? 1 : 0));
        $points += $regulatoryCritical ? 3 : 0;
        $points += match (Customer::countryRisk($country)) { 'high' => 3, 'medium' => 1, default => 0 };
        $points += $questionnaireScore !== null && $questionnaireScore < 60 ? 2 : 0;

        return $points >= 8 ? 'critical' : ($points >= 5 ? 'high' : ($points >= 3 ? 'medium' : 'low'));
    }
}
