<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V1.41 Enhanced Production Workflow (AM-001 … AM-017): shared data contracts.
 * Financial (coin_transactions) and audit (admin_audits, activities) records stay independent of the
 * deletable job history; history purge only marks ai_generations rows and clears their prompt text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_generations', function (Blueprint $t) {
            $t->string('display_id', 20)->nullable()->unique()->after('id');       // AM-017 JOB-YYYYMM-000001
            $t->string('idempotency_key', 64)->nullable()->unique()->after('display_id');
            $t->uuid('quote_id')->nullable()->after('idempotency_key');
            $t->foreignId('depends_on_id')->nullable()->after('retry_of_id');       // AM-005 dependency-aware scheduling
            $t->string('stage', 30)->nullable()->after('status');                   // AM-002 shared progress
            $t->json('stage_log')->nullable()->after('stage');
            $t->unsignedTinyInteger('progress')->nullable()->after('stage_log');   // provider percentage only when reported
            $t->string('route_mode', 20)->nullable()->after('provider');
            $t->json('route_log')->nullable()->after('route_mode');
            $t->integer('coins')->nullable()->after('estimated_cost');
            $t->string('coin_state', 12)->nullable()->after('coins');               // reserved | settled | released
            $t->decimal('provider_cost', 10, 4)->nullable()->after('coin_state');   // reported by the provider (admin only)
            $t->timestamp('purged_at')->nullable()->index();
        });

        Schema::create('job_sequences', function (Blueprint $t) {
            $t->char('period', 6)->primary();       // YYYYMM (UTC)
            $t->unsignedInteger('last')->default(0);
        });

        Schema::create('generation_quotes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('purpose', 40);
            $t->string('model', 191);
            $t->string('input_hash', 64);
            $t->integer('coins')->nullable();
            $t->decimal('usd', 10, 4)->nullable();  // server only, never sent to filmmakers
            $t->string('price_fingerprint', 32)->nullable();
            $t->string('status', 12)->default('open');   // open | used | expired
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('ai_catalogue_models', function (Blueprint $t) {  // AM-004
            $t->id();
            $t->string('canonical_id', 120)->unique();
            $t->string('model_key', 191)->unique();           // group|id used by the Studio configuration
            $t->string('label', 150);
            $t->string('category', 40);
            $t->string('lifecycle', 20)->default('active');   // draft | active | deprecated | retired
            $t->boolean('enabled')->default(true);
            $t->boolean('is_default')->default(false);
            $t->string('primary_provider', 20)->default('fal');
            $t->string('primary_endpoint', 191);
            $t->string('secondary_provider', 20)->nullable();
            $t->string('secondary_endpoint', 191)->nullable();
            $t->json('inputs')->nullable();
            $t->json('outputs')->nullable();
            $t->json('constraints')->nullable();
            $t->string('preview', 300)->nullable();
            $t->json('eligibility')->nullable();               // subscription plans allowed (null = all)
            $t->decimal('unit_cost', 10, 4)->nullable();       // admin only
            $t->string('cost_unit', 30)->nullable();
            $t->integer('coins')->nullable();                  // fixed coin price per unit (null = converted)
            $t->timestamp('verified_at')->nullable();
            $t->string('verified_note', 500)->nullable();
            $t->timestamps();
        });

        Schema::table('assets', function (Blueprint $t) {
            $t->unsignedTinyInteger('rating')->nullable()->after('status');      // AM-006
            $t->string('display_name', 191)->nullable()->after('title');         // AM-012 (never changed after approval)
            $t->json('origin')->nullable()->after('context');                    // AM-007 / AM-014 provenance
        });

        Schema::table('asset_versions', function (Blueprint $t) {
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->decimal('duration_seconds', 8, 3)->nullable();
            $t->decimal('fps', 6, 3)->nullable();
            $t->boolean('has_audio')->nullable();
            $t->json('provenance')->nullable();                                  // survives history purge
        });

        Schema::create('transfer_events', function (Blueprint $t) {  // AM-007 / AM-014
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('source_asset_id')->nullable();
            $t->foreignId('target_asset_id')->nullable();
            $t->foreignId('from_project_id')->nullable();
            $t->foreignId('to_project_id')->nullable();
            $t->string('mode', 10);          // copy | move | import
            $t->string('status', 12);        // done | refused | failed
            $t->string('detail', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('history_preferences', function (Blueprint $t) {  // AM-017
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $t->boolean('auto_delete')->default(true);
            $t->timestamps();
            $t->unique(['user_id', 'project_id']);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('quick_prefix', 40)->nullable();      // AM-012 personal pre-name
            $t->json('media_prefs')->nullable();             // AM-006 card mode / metadata visibility
        });

        Schema::table('resolve_exports', function (Blueprint $t) {
            $t->string('target', 12)->default('resolve')->after('user_id');  // resolve | invideo (AM-008)
        });
    }

    public function down(): void
    {
        Schema::table('resolve_exports', fn (Blueprint $t) => $t->dropColumn('target'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['quick_prefix', 'media_prefs']));
        Schema::dropIfExists('history_preferences');
        Schema::dropIfExists('transfer_events');
        Schema::table('asset_versions', fn (Blueprint $t) => $t->dropColumn(['width', 'height', 'duration_seconds', 'fps', 'has_audio', 'provenance']));
        Schema::table('assets', fn (Blueprint $t) => $t->dropColumn(['rating', 'display_name', 'origin']));
        Schema::dropIfExists('ai_catalogue_models');
        Schema::dropIfExists('generation_quotes');
        Schema::dropIfExists('job_sequences');
        Schema::table('ai_generations', function (Blueprint $t) {
            $t->dropUnique(['display_id']);
            $t->dropUnique(['idempotency_key']);
            $t->dropIndex(['purged_at']);
            $t->dropColumn(['display_id', 'idempotency_key', 'quote_id', 'depends_on_id', 'stage', 'stage_log', 'progress', 'route_mode', 'route_log',
                'coins', 'coin_state', 'provider_cost', 'purged_at']);
        });
    }
};
