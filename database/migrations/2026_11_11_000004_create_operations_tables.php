<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---- Financial crime (AML) ------------------------------------------
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('name');
            $table->string('type', 16);
            $table->date('dob')->nullable();
            $table->string('country', 2);
            $table->string('business_type', 48)->nullable();
            $table->string('risk_rating', 16)->default('standard');
            $table->string('kyc_status', 16)->default('pending');
            $table->timestamp('kyc_verified_at')->nullable();
            $table->timestamp('kyc_expires_at')->nullable();
            $table->boolean('pep')->default(false);
            $table->string('sanctions_status', 24)->default('pending');
            $table->boolean('adverse_media')->default(false);
            $table->string('edd_status', 16)->default('not_required');
            $table->timestamp('edd_completed_at')->nullable();
            $table->foreignId('business_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3)->default('GBP');
            $table->string('direction', 3);
            $table->string('counterparty');
            $table->string('counterparty_country', 2);
            $table->timestamp('occurred_at');
            $table->string('screening_status', 16)->default('pending');
            $table->timestamps();
        });

        Schema::create('aml_cases', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('alert_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);
            $table->unsignedTinyInteger('score')->default(0);
            $table->json('score_factors')->nullable();
            $table->string('status', 16)->default('new');
            $table->foreignId('analyst_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at');
            $table->text('sar_grounds')->nullable();
            $table->timestamp('sar_decision_at')->nullable();
            $table->timestamp('sar_submitted_at')->nullable();
            $table->string('nca_reference', 32)->nullable();
            $table->text('outcome')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        // ---- Incidents & remediation actions ---------------------------------
        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type', 24);
            $table->string('severity', 16);
            $table->string('status', 16)->default('open');
            $table->foreignId('business_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reported_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->string('rca_method', 16)->nullable();
            $table->text('root_cause')->nullable();
            $table->boolean('notifiable')->default(false);
            $table->string('regulator', 64)->nullable();
            $table->timestamp('notification_due_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->text('lessons_learned')->nullable();
            $table->foreignId('source_alert_id')->nullable()->constrained('alerts')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('remediation_actions', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('title');
            $table->string('source_type', 16);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at')->nullable();
            $table->string('status', 16)->default('open');
            $table->timestamp('completed_at')->nullable();
            $table->text('evidence_note')->nullable();
            $table->timestamps();
        });

        // ---- Third parties ----------------------------------------------------
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('name');
            $table->string('services');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('country', 2);
            $table->string('tier', 16)->default('medium');
            $table->boolean('data_access')->default(false);
            $table->decimal('annual_spend', 16, 2)->default(0);
            $table->string('dd_status', 16)->default('pending');
            $table->unsignedTinyInteger('questionnaire_score')->nullable();
            $table->string('sanctions_status', 24)->default('pending');
            $table->json('monitoring_flags')->nullable();
            $table->string('status', 16)->default('onboarding');
            $table->timestamp('last_review_at')->nullable();
            $table->timestamp('next_review_at')->nullable();
            $table->timestamp('contract_renewal_at')->nullable();
            $table->boolean('dpa_in_place')->default(false);
            $table->timestamps();
        });

        // ---- People & security ------------------------------------------------
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('job_title');
            $table->foreignId('business_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('regulated_role')->default(false);
            $table->date('start_date')->nullable();
            $table->string('vetting_status', 16)->default('pending');
            $table->json('checks_completed')->nullable();
            $table->timestamp('vetting_cleared_at')->nullable();
            $table->timestamp('terminated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('access_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('account', 64);
            $table->string('holder_name');
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('system', 48);
            $table->json('groups')->nullable();
            $table->boolean('privileged')->default(false);
            $table->timestamp('last_reviewed_at')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamps();
        });

        // ---- ESG, programme, integrations --------------------------------------
        Schema::create('esg_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('framework', 16);
            $table->string('pillar', 1);
            $table->string('name');
            $table->string('unit', 16)->nullable();
            $table->decimal('value', 14, 2)->nullable();
            $table->decimal('target', 14, 2)->nullable();
            $table->boolean('lower_is_better')->default(false);
            $table->string('period', 16);
            $table->string('status', 16)->default('no_data');
            $table->text('evidence_note')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('programme_phases', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('sequence');
            $table->string('name');
            $table->string('gate')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 16)->default('not_started');
            $table->timestamp('signed_off_at')->nullable();
            $table->string('signed_off_by')->nullable();
            $table->timestamps();
        });

        Schema::create('programme_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programme_phase_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at')->nullable();
            $table->boolean('done')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('key', 48)->unique();
            $table->string('name');
            $table->string('vendor')->nullable();
            $table->string('category', 32);
            $table->text('description')->nullable();
            $table->string('status', 16)->default('disconnected');
            $table->string('endpoint_url')->nullable();
            $table->text('api_key')->nullable(); // stored encrypted
            $table->unsignedInteger('sync_interval_minutes')->default(15);
            $table->unsignedBigInteger('records_synced')->default(0);
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['integrations', 'programme_tasks', 'programme_phases', 'esg_metrics', 'access_accounts', 'employees', 'suppliers', 'remediation_actions', 'incidents', 'aml_cases', 'transactions', 'customers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
