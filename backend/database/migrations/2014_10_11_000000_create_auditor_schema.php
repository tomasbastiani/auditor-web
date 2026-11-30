<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema de negocio de Auditor Web (sección 5 del SPEC).
 * Todas las tablas de negocio llevan agency_id para el aislamiento multi-agencia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agencies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('timezone')->default('America/Argentina/Buenos_Aires');
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 7)->default('#1E40AF');
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('website')->nullable();
            $table->string('currency', 3)->default('USD');
            $table->decimal('hourly_rate', 10, 2)->default(30.00);
            $table->unsignedInteger('weekly_capacity_hours')->default(10);
            $table->unsignedInteger('monthly_audit_limit')->default(50);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role', 20)->default('member');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('prospects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('company')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('lead')->index();
            $table->timestamps();
        });

        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prospect_id')->nullable()->constrained()->nullOnDelete();
            $table->string('domain');
            $table->string('start_url', 2048);
            $table->string('label')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'domain']);
        });

        Schema::create('audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('url', 2048);
            $table->string('status', 20)->default('queued')->index();
            $table->string('progress_step')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('scores')->nullable();
            $table->json('tech_stack')->nullable();
            $table->json('metrics')->nullable();
            $table->text('executive_summary')->nullable();
            $table->string('ai_driver', 20)->nullable();
            $table->unsignedInteger('ai_tokens_in')->nullable();
            $table->unsignedInteger('ai_tokens_out')->nullable();
            $table->decimal('ai_cost', 10, 6)->nullable();
            $table->json('ai_meta')->nullable();
            $table->string('raw_path')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'created_at']);
        });

        Schema::create('audit_screenshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_id')->constrained()->cascadeOnDelete();
            $table->string('device', 10);
            $table->string('path');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->timestamps();
            $table->unique(['audit_id', 'device']);
        });

        Schema::create('finding_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('code', 100);
            $table->string('dimension', 30)->index();
            $table->string('default_title');
            $table->text('default_business_explanation');
            $table->text('default_fix');
            $table->unsignedTinyInteger('impact');
            $table->unsignedTinyInteger('effort');
            $table->decimal('hours_min', 6, 2);
            $table->decimal('hours_max', 6, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['agency_id', 'code']);
        });

        Schema::create('findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('audit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('finding_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dimension', 30);
            $table->string('code', 100)->index();
            $table->string('title');
            $table->text('business_explanation');
            $table->text('technical_detail')->nullable();
            $table->text('fix_suggestion')->nullable();
            $table->string('severity', 10);
            $table->unsignedTinyInteger('impact');
            $table->unsignedTinyInteger('effort');
            $table->decimal('hours_min', 6, 2);
            $table->decimal('hours_max', 6, 2);
            $table->decimal('cost_min', 10, 2)->default(0);
            $table->decimal('cost_max', 10, 2)->default(0);
            $table->decimal('priority_score', 8, 3)->default(0);
            $table->unsignedInteger('priority_rank')->nullable();
            $table->string('source', 12)->default('rule');
            $table->boolean('is_suggestion')->default(false);
            $table->json('evidence')->nullable();
            $table->string('status', 12)->default('open');
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['audit_id', 'priority_rank']);
        });

        Schema::create('roadmap_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_id')->constrained()->cascadeOnDelete();
            // week_number 0 = "Más adelante"
            $table->unsignedSmallInteger('week_number');
            $table->foreignId('finding_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order');
            $table->timestamps();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('audit_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('pdf_path')->nullable();
            $table->string('pdf_status', 12)->nullable();
            $table->timestamp('pdf_generated_at')->nullable();
            $table->string('share_token', 32)->nullable()->unique();
            $table->boolean('share_enabled')->default(false);
            $table->boolean('show_costs')->default(true);
            $table->timestamp('share_expires_at')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamps();
        });

        Schema::create('usage_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['usage_events', 'reports', 'roadmap_items', 'findings', 'finding_types', 'audit_screenshots', 'audits', 'sites', 'prospects', 'users', 'agencies'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
