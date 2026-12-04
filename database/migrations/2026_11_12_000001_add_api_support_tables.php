<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables and columns required by the public API consumed by the
 * OysterChecks web app (alert timeline, notifications, evidence, policy
 * history/attestation, API tokens and fields the web app displays).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Laravel Sanctum bearer tokens for platform users.
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::table('alerts', function (Blueprint $table) {
            $table->json('sla')->nullable()->after('escalation_level');
            $table->foreignId('owner_user_id')->nullable()->after('assignee_id')->constrained('users')->nullOnDelete();
        });

        Schema::create('alert_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('type', 32);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('severity', 16)->default('info');
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('link')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('evidence', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 32);
            $table->unsignedBigInteger('entity_id');
            $table->string('filename', 200);
            $table->string('mime', 128);
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64);
            $table->string('path');
            $table->foreignId('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('uploaded_by_name');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('policy_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('status', 16);
            $table->text('note')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('policy_acknowledgements', function (Blueprint $table) {
            $table->foreignId('policy_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('acknowledged_at')->useCurrent();
            $table->primary(['policy_id', 'user_id']);
        });

        Schema::table('policies', function (Blueprint $table) {
            $table->json('risk_ids')->nullable();
            $table->json('control_ids')->nullable();
            $table->json('obligation_ids')->nullable();
        });

        Schema::table('obligations', function (Blueprint $table) {
            $table->json('policy_ids')->nullable();
        });

        Schema::table('incidents', function (Blueprint $table) {
            $table->foreignId('closed_by_id')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
            $table->json('risk_ids')->nullable();
            $table->json('control_ids')->nullable();
            $table->json('obligation_ids')->nullable();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->date('dob')->nullable()->after('email');
            $table->string('department')->nullable()->after('job_title');
            $table->string('vetting_type', 16)->default('BPSS')->after('start_date');
        });

        Schema::table('programme_phases', function (Blueprint $table) {
            $table->unsignedTinyInteger('start_week')->nullable()->after('sequence');
            $table->unsignedTinyInteger('end_week')->nullable()->after('start_week');
        });

        Schema::table('integrations', function (Blueprint $table) {
            $table->string('method')->nullable()->after('category');
            $table->string('direction')->nullable()->after('method');
            $table->string('frequency')->nullable()->after('direction');
            $table->text('data_elements')->nullable()->after('frequency');
            $table->decimal('data_quality', 5, 1)->nullable()->after('records_synced');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('prev_hash', 64)->nullable()->after('ip_address');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $t) => $t->dropColumn('prev_hash'));
        Schema::table('integrations', fn (Blueprint $t) => $t->dropColumn(['method', 'direction', 'frequency', 'data_elements', 'data_quality']));
        Schema::table('programme_phases', fn (Blueprint $t) => $t->dropColumn(['start_week', 'end_week']));
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['dob', 'department', 'vetting_type']));
        Schema::table('incidents', function (Blueprint $t) {
            $t->dropConstrainedForeignId('closed_by_id');
            $t->dropColumn(['risk_ids', 'control_ids', 'obligation_ids']);
        });
        Schema::table('obligations', fn (Blueprint $t) => $t->dropColumn('policy_ids'));
        Schema::table('policies', fn (Blueprint $t) => $t->dropColumn(['risk_ids', 'control_ids', 'obligation_ids']));
        Schema::dropIfExists('policy_acknowledgements');
        Schema::dropIfExists('policy_history');
        Schema::dropIfExists('evidence');
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('alert_events');
        Schema::table('alerts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('owner_user_id');
            $t->dropColumn('sla');
        });
        Schema::dropIfExists('personal_access_tokens');
    }
};
