<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ccm_rules', function (Blueprint $table) {
            $table->string('sla_type', 32)->default('minutes')->change();
        });
    }

    public function down(): void
    {
        Schema::table('ccm_rules', function (Blueprint $table) {
            $table->string('sla_type', 16)->default('minutes')->change();
        });
    }
};
