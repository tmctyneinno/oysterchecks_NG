<?php

namespace Tests\Unit;

use App\Jobs\HandleAddressVerifications;
use App\Support\AddressStatus;
use PHPUnit\Framework\TestCase;

/** Pure unit tests: no database or framework boot. */
class AddressStatusTest extends TestCase
{
    /** @dataProvider statuses */
    public function test_presents_every_stored_status_combination($status, $task, $state, $label)
    {
        $display = AddressStatus::present($status, $task);
        $this->assertSame($state, $display['state']);
        $this->assertSame($label, $display['label']);
    }

    public function statuses(): array
    {
        // Every (status, task_status) pair found in the database, plus edge cases.
        return [
            'legacy pending'            => ['pending', 'PENDING', AddressStatus::PENDING, 'Pending'],
            'qoreid in progress'        => ['IN_PROGRESS', 'IN_PROGRESS', AddressStatus::IN_PROGRESS, 'Verification in Progress'],
            'awaiting reschedule'       => ['awaiting_reschedule', null, AddressStatus::IN_PROGRESS, 'Awaiting Reschedule'],
            'legacy completed verified' => ['completed', 'VERIFIED', AddressStatus::VERIFIED, 'Completed & Verified'],
            'qoreid completed verified' => ['COMPLETED', 'VERIFIED', AddressStatus::VERIFIED, 'Completed & Verified'],
            'legacy not verified'       => ['completed', 'NOT_VERIFIED', AddressStatus::NOT_VERIFIED, 'Completed – Not Verified'],
            'wrong address'             => ['COMPLETED', 'WRONG_ADDRESS', AddressStatus::NOT_VERIFIED, 'Completed – Wrong Address'],
            'invalid address'           => ['COMPLETED', 'INVALID_ADDRESS', AddressStatus::NOT_VERIFIED, 'Completed – Invalid Address'],
            'no access'                 => ['COMPLETED', 'NO_ACCESS', AddressStatus::NOT_VERIFIED, 'Completed – No Access'],
            'unverified'                => ['COMPLETED', 'UNVERIFIED', AddressStatus::NOT_VERIFIED, 'Completed – Not Verified'],
            'completed no task'         => ['COMPLETED', null, AddressStatus::NOT_VERIFIED, 'Completed – Not Verified'],
            'legacy status=wrong addr'  => ['wrong_address', null, AddressStatus::NOT_VERIFIED, 'Completed – Wrong Address'],
            'cancelled'                 => ['CANCELLED', 'CANCELLED', AddressStatus::CANCELLED, 'Cancelled'],
            'rejected'                  => ['rejected', 'NOT_VERIFIED', AddressStatus::CANCELLED, 'Rejected'],
            'null status'               => [null, null, AddressStatus::UNKNOWN, 'Unknown'],
            'unexpected status'         => ['ON_HOLD', null, AddressStatus::UNKNOWN, 'On Hold'],
        ];
    }

    public function test_every_presentation_has_all_keys()
    {
        foreach ([null, 'pending', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED', 'weird'] as $status) {
            $display = AddressStatus::present($status, 'VERIFIED');
            foreach (['state', 'label', 'color', 'icon', 'message'] as $key) {
                $this->assertArrayHasKey($key, $display);
                $this->assertIsString($display[$key]);
            }
        }
    }

    public function test_is_final()
    {
        $this->assertTrue(AddressStatus::isFinal('COMPLETED'));
        $this->assertTrue(AddressStatus::isFinal('completed'));
        $this->assertTrue(AddressStatus::isFinal('CANCELLED'));
        $this->assertTrue(AddressStatus::isFinal('rejected'));
        $this->assertFalse(AddressStatus::isFinal('IN_PROGRESS'));
        $this->assertFalse(AddressStatus::isFinal('pending'));
        $this->assertFalse(AddressStatus::isFinal(null));
    }

    public function test_webhook_state_normalization()
    {
        $this->assertSame('COMPLETED', HandleAddressVerifications::normalizeStatus('COMPLETE'));
        $this->assertSame('COMPLETED', HandleAddressVerifications::normalizeStatus('complete'));
        $this->assertSame('IN_PROGRESS', HandleAddressVerifications::normalizeStatus('in_progress'));
        $this->assertSame('CANCELLED', HandleAddressVerifications::normalizeStatus('CANCELLED'));
        $this->assertNull(HandleAddressVerifications::normalizeStatus(null));
        $this->assertNull(HandleAddressVerifications::normalizeStatus(''));
        $this->assertNull(HandleAddressVerifications::normalizeStatus(['x']));
    }
}
