<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * QoreID webhooks put agent free-text into these columns. As varchar(255) they
 * overflowed, the whole webhook update was rejected, and statuses stayed stuck
 * at IN_PROGRESS. Raw ALTER is used because doctrine/dbal is not installed.
 */
class WidenFreeTextColumnsOnAddressVerificationDetails extends Migration
{
    private array $columns = ['reasons', 'additional_info', 'closest_landmark', 'availability_confirmed_by'];

    public function up()
    {
        foreach ($this->columns as $column) {
            DB::statement("ALTER TABLE `address_verification_details` MODIFY `{$column}` TEXT NULL");
        }
    }

    public function down()
    {
        foreach ($this->columns as $column) {
            DB::statement("ALTER TABLE `address_verification_details` MODIFY `{$column}` VARCHAR(255) NULL");
        }
    }
}
