<?php

namespace App\Support;

/**
 * Single source of truth for how an address-verification status is shown.
 *
 * Stored statuses are inconsistent: legacy YouVerify rows use lowercase
 * ("completed", "pending", "rejected"), QoreID rows use uppercase
 * ("COMPLETED", "IN_PROGRESS", "CANCELLED"), and the outcome lives in
 * task_status ("VERIFIED", "WRONG_ADDRESS", ...). Always compare via this class.
 */
class AddressStatus
{
    const PENDING = 'pending';
    const IN_PROGRESS = 'in_progress';
    const VERIFIED = 'verified';
    const NOT_VERIFIED = 'not_verified';
    const CANCELLED = 'cancelled';
    const UNKNOWN = 'unknown';

    /** Raw statuses (uppercased) grouped by state; use for DB queries via UPPER(status). */
    const RAW_PENDING = ['PENDING'];
    const RAW_IN_PROGRESS = ['IN_PROGRESS', 'AWAITING_RESCHEDULE'];
    const RAW_COMPLETED = ['COMPLETED', 'COMPLETE'];
    const RAW_CANCELLED = ['CANCELLED', 'CANCELED', 'REJECTED', 'FAILED'];
    /** Legacy rows that stored the outcome in `status` itself. */
    const RAW_LEGACY_NOT_VERIFIED = ['INVALID_ADDRESS', 'WRONG_ADDRESS', 'UNVERIFIED', 'NOT_VERIFIED', 'NO_ACCESS', 'COMPLETED NOT VERIFIED'];

    const NOT_VERIFIED_MESSAGE = 'Your address verification request has been completed and marked not verified. Candidate does not live here, or the address does not exist or is not accessible.';

    /**
     * @return array{state:string,label:string,color:string,icon:string,message:string}
     *   color is a theme colour name: success|warning|info|purple|danger|secondary
     */
    public static function present(?string $status, ?string $taskStatus = null): array
    {
        $s = strtoupper(trim((string) $status));
        $t = strtoupper(trim((string) $taskStatus));

        if (in_array($s, self::RAW_PENDING)) {
            return self::make(self::PENDING, 'Pending', 'purple', 'mdi mdi-clock-outline',
                'Your address verification request is yet to be accepted by an agent.');
        }

        if ($s === 'AWAITING_RESCHEDULE') {
            return self::make(self::IN_PROGRESS, 'Awaiting Reschedule', 'info', 'fas fa-hourglass-start',
                "Your address verification is awaiting reschedule as the agent wasn't able to access the location.");
        }

        if (in_array($s, self::RAW_IN_PROGRESS)) {
            return self::make(self::IN_PROGRESS, 'Verification in Progress', 'info', 'fas fa-hourglass-start',
                'Your address verification request is in progress; details will be updated once it is completed.');
        }

        if (in_array($s, self::RAW_COMPLETED)) {
            if (in_array($t, ['VERIFIED', 'COMPLETED'])) {
                return self::make(self::VERIFIED, 'Completed & Verified', 'success', 'mdi mdi-shield-check-outline',
                    'Your address verification request has been completed and confirmed verified.');
            }
            $reason = in_array($t, ['', 'NOT_VERIFIED', 'UNVERIFIED']) ? 'Not Verified' : self::humanize($t);
            return self::make(self::NOT_VERIFIED, "Completed – {$reason}", 'warning', 'mdi mdi-shield-off-outline',
                self::NOT_VERIFIED_MESSAGE);
        }

        if (in_array($s, self::RAW_LEGACY_NOT_VERIFIED)) {
            return self::make(self::NOT_VERIFIED, 'Completed – ' . self::humanize(str_replace('COMPLETED ', '', $s)), 'warning',
                'mdi mdi-shield-off-outline', self::NOT_VERIFIED_MESSAGE);
        }

        if (in_array($s, self::RAW_CANCELLED)) {
            return self::make(self::CANCELLED, $s === 'REJECTED' ? 'Rejected' : 'Cancelled', 'danger', 'far fa-times-circle',
                'Your address verification request was cancelled, usually due to incomplete or incorrect address details.');
        }

        return self::make(self::UNKNOWN, $s === '' ? 'Unknown' : self::humanize($s), 'secondary', 'mdi mdi-help-circle-outline',
            'The status of this address verification could not be determined.');
    }

    public static function isFinal(?string $status): bool
    {
        $s = strtoupper((string) $status);
        return in_array($s, self::RAW_COMPLETED) || in_array($s, self::RAW_CANCELLED) || in_array($s, self::RAW_LEGACY_NOT_VERIFIED);
    }

    private static function humanize(string $value): string
    {
        return ucwords(strtolower(str_replace('_', ' ', $value)));
    }

    private static function make(string $state, string $label, string $color, string $icon, string $message): array
    {
        return compact('state', 'label', 'color', 'icon', 'message');
    }
}
