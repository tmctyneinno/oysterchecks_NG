<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risks', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category', 32);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('business_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('impact');
            $table->unsignedTinyInteger('likelihood');
            $table->unsignedTinyInteger('residual_likelihood')->nullable();
            $table->string('treatment', 16)->default('mitigate');
            $table->text('treatment_plan')->nullable();
            $table->timestamp('treatment_due_at')->nullable();
            $table->string('source', 16)->default('manual');
            $table->string('status', 16)->default('open');
            $table->boolean('escalated_to_board')->default(false);
            $table->timestamp('last_reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('kris', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('unit', 16)->nullable();
            $table->decimal('value', 12, 2)->default(0);
            $table->decimal('amber', 12, 2);
            $table->decimal('red', 12, 2);
            $table->json('history')->nullable();
            $table->string('status', 8)->default('green');
            $table->timestamps();
        });

        Schema::create('ccm_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('evaluator', 48);
            $table->json('params')->nullable();
            $table->string('severity', 16);
            $table->string('sla_type', 32)->default('minutes'); // minutes | business_days | end_of_day | immediate | before_entity_due
            $table->unsignedInteger('sla_value')->default(120);
            $table->json('escalation_path')->nullable();
            $table->string('module', 48);
            $table->string('data_source', 64)->nullable();
            $table->boolean('enabled')->default(true);
            $table->string('state', 8)->default('pass');
            $table->timestamp('last_run_at')->nullable();
            $table->unsignedInteger('last_breaches')->default(0);
            $table->unsignedInteger('last_warnings')->default(0);
            $table->timestamps();
        });

        Schema::create('controls', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('business_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);
            $table->string('frequency', 16);
            $table->boolean('automated')->default(false);
            $table->boolean('key_control')->default(false);
            $table->string('effectiveness', 24)->default('not_tested');
            $table->foreignId('ccm_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('last_tested_at')->nullable();
            $table->timestamps();
        });

        Schema::create('control_risk', function (Blueprint $table) {
            $table->foreignId('control_id')->constrained()->cascadeOnDelete();
            $table->foreignId('risk_id')->constrained()->cascadeOnDelete();
            $table->primary(['control_id', 'risk_id']);
        });

        Schema::create('control_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('control_id')->constrained()->cascadeOnDelete();
            $table->timestamp('tested_at');
            $table->string('result', 8);
            $table->string('method', 16);
            $table->string('tester')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('source', 16)->default('ccm');
            $table->foreignId('ccm_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dedupe_key')->nullable()->index();
            $table->string('entity_type', 32)->nullable();
            $table->string('entity_id', 32)->nullable();
            $table->string('title');
            $table->text('detail')->nullable();
            $table->string('module', 48);
            $table->foreignId('business_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('severity', 16)->index();
            $table->string('status', 24)->default('open')->index();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('escalation_path')->nullable();
            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->timestamp('detected_at');
            $table->timestamp('ack_due_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->text('remediation_plan')->nullable();
            $table->text('closure_evidence')->nullable();
            $table->timestamp('closure_requested_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('false_positive')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['alerts', 'control_tests', 'control_risk', 'controls', 'ccm_rules', 'kris', 'risks'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
