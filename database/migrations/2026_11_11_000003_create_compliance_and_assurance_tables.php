<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('obligations', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('source_type', 24);
            $table->string('framework', 64);
            $table->string('regulator', 64)->nullable();
            $table->string('jurisdiction', 8)->default('UK');
            $table->foreignId('business_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('not_assessed');
            $table->timestamp('last_assessed_at')->nullable();
            $table->timestamp('next_review_at')->nullable();
            $table->timestamps();
        });

        Schema::create('control_obligation', function (Blueprint $table) {
            $table->foreignId('control_id')->constrained()->cascadeOnDelete();
            $table->foreignId('obligation_id')->constrained()->cascadeOnDelete();
            $table->primary(['control_id', 'obligation_id']);
        });

        Schema::create('regulatory_reports', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('regulator', 64);
            $table->string('frequency', 16);
            $table->timestamp('due_at');
            $table->boolean('automated')->default(false);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('state', 16)->default('upcoming');
            $table->timestamp('prepared_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 48)->nullable();
            $table->timestamps();
        });

        Schema::create('policies', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('status', 16)->default('draft');
            $table->string('jurisdiction', 8)->default('UK');
            $table->json('frameworks')->nullable();
            $table->timestamp('review_date')->nullable();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('ack_count')->default(0);
            $table->unsignedInteger('ack_target')->default(0);
            $table->timestamps();
        });

        Schema::create('assurance_activities', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('line');
            $table->string('provider', 24);
            $table->string('title');
            $table->string('activity_type', 16);
            $table->timestamp('planned_start')->nullable();
            $table->timestamp('planned_end')->nullable();
            $table->string('status', 16)->default('planned');
            $table->string('rating', 24)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('assurance_activity_control', function (Blueprint $table) {
            $table->foreignId('assurance_activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('control_id')->constrained()->cascadeOnDelete();
            $table->primary(['assurance_activity_id', 'control_id']);
        });

        Schema::create('audit_engagements', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->string('title');
            $table->text('scope')->nullable();
            $table->foreignId('business_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('planned');
            $table->timestamp('planned_start')->nullable();
            $table->timestamp('planned_end')->nullable();
            $table->string('rating', 24)->nullable();
            $table->timestamps();
        });

        Schema::create('audit_findings', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 16)->unique();
            $table->foreignId('audit_engagement_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('rating', 8);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('business_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->text('management_response')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->string('status', 8)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->text('closure_evidence')->nullable();
            $table->timestamps();
        });

        Schema::create('csa_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('control_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period', 7); // YYYY-MM
            $table->timestamp('due_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('result', 24)->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['csa_submissions', 'audit_findings', 'audit_engagements', 'assurance_activity_control', 'assurance_activities', 'policies', 'regulatory_reports', 'control_obligation', 'obligations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
