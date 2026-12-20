<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V1.41.2 missing requirements (client implementation directive): AM-022, AM-024–031, AM-035, AM-040 (H3 Max), AM-043.
 * Only additive: existing rows are kept, existing characters get readable codes (CHR-001 …) in creation order.
 */
return new class extends Migration
{
    public function up(): void
    {
        // AM-028: project-scoped readable identifiers, never reused (the counter only grows).
        Schema::create('display_sequences', function (Blueprint $t) {
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('prefix', 6);
            $t->unsignedInteger('last')->default(0);
            $t->primary(['project_id', 'prefix']);
        });

        Schema::table('characters', function (Blueprint $t) {
            $t->string('display_code', 12)->nullable()->after('id');
            $t->json('origin')->nullable()->after('continuity_notes');       // AM-030 field => source (screenplay | manual)
            $t->unique(['project_id', 'display_code']);
        });

        // AM-035: richer look fields (identity stays on the character).
        Schema::table('character_looks', function (Blueprint $t) {
            $t->string('facial_hair', 191)->nullable()->after('hair');
            $t->string('conditions', 255)->nullable()->after('accessories'); // wet, injured, dirty …
        });

        Schema::create('look_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('character_id')->constrained()->cascadeOnDelete();
            $t->foreignId('character_look_id')->constrained()->cascadeOnDelete();
            $t->string('scope', 6);                    // scene | shot
            $t->string('scope_key', 40);               // scene number, or shot id
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['character_id', 'scope', 'scope_key']);
        });

        // AM-022 / AM-030: project environments and props (the screenplay breakdown only lists names).
        Schema::create('environments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('analysis_location_id')->nullable()->constrained()->nullOnDelete();
            $t->string('display_code', 12)->nullable();
            $t->string('name', 150);
            $t->text('description')->nullable();
            $t->json('settings')->nullable();          // country, region, era, terrain, dimensions, … continuity rules
            $t->json('origin')->nullable();
            $t->string('view_selection', 6)->default('custom'); // all | none | custom (generation only, not continuity)
            $t->json('selected_views')->nullable();
            $t->foreignId('master_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $t->boolean('is_location_preset')->default(false);
            $t->timestamps();
            $t->unique(['project_id', 'display_code']);
        });

        Schema::create('environment_views', function (Blueprint $t) {
            $t->id();
            $t->foreignId('environment_id')->constrained()->cascadeOnDelete();
            $t->string('view_key', 40);
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete(); // versioned asset (approved_version_id)
            $t->timestamps();
            $t->unique(['environment_id', 'view_key']);
        });

        Schema::create('props', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('analysis_prop_id')->nullable()->constrained()->nullOnDelete();
            $t->string('display_code', 12)->nullable();
            $t->string('name', 150);
            $t->text('description')->nullable();
            $t->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $t->json('scenes')->nullable();
            $t->json('origin')->nullable();
            $t->timestamps();
            $t->unique(['project_id', 'display_code']);
        });

        // AM-025 / AM-027: screenplay imports (original text kept, duplicates detected by hash).
        Schema::create('screenplay_imports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('source_name', 191)->nullable();
            $t->string('format', 12);                  // standard | markdown | cssp | pasted
            $t->string('detected_format', 12);
            $t->char('content_hash', 64)->index();
            $t->char('normalized_hash', 64)->index();
            $t->longText('original_text');
            $t->json('parsed')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('duplicate_of_id')->nullable()->constrained('screenplay_imports')->nullOnDelete();
            $t->foreignId('screenplay_analysis_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 12)->default('preview'); // preview | committed | cancelled | removed
            $t->timestamp('removed_at')->nullable();
            $t->timestamps();
        });

        // AM-024 / AM-029 / §07: canonical preset versions and layered assignments.
        Schema::table('library_presets', function (Blueprint $t) {
            $t->unsignedInteger('version')->default(1)->after('value');
        });

        Schema::create('preset_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();  // user default layer
            $t->string('level', 10);                   // manual | shot | scene | sequence | project | user | system
            $t->string('scope_key', 40)->nullable();   // shot id, scene number, storyboard id
            $t->foreignId('library_preset_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('preset_version')->nullable();
            $t->json('values');                        // property => value
            $t->boolean('locked')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['project_id', 'level', 'scope_key']);
        });

        // AM-043: completion of the five main stages (separate from the six planning approvals).
        Schema::create('workflow_completions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('stage', 20);
            $t->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->json('snapshot')->nullable();
            $t->timestamps();
            $t->unique(['project_id', 'stage']);
        });

        // AM-040 H3 Max Reference Director: bounded, reconciled real-time sessions.
        Schema::create('realtime_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('driver', 12);                  // mock | live
            $t->string('idempotency_key', 64)->unique();
            $t->string('provider_session_id', 120)->nullable();
            $t->string('status', 12);                  // reserved | live | stopped | failed
            $t->string('end_reason', 40)->nullable();
            $t->json('references')->nullable();
            $t->json('settings')->nullable();
            $t->unsignedSmallInteger('max_seconds');
            $t->decimal('consumed_seconds', 8, 2)->default(0);
            $t->unsignedInteger('reserved_coins')->default(0);
            $t->json('reserve_split')->nullable();
            $t->unsignedInteger('charged_coins')->nullable();
            $t->decimal('usd_per_second', 8, 4)->nullable(); // admin only
            $t->timestamp('started_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->timestamps();
        });

        // Existing characters receive codes in creation order (relationships keep their numeric ids).
        foreach (DB::table('characters')->orderBy('project_id')->orderBy('id')->get(['id', 'project_id']) as $c) {
            $seq = DB::table('display_sequences')->where(['project_id' => $c->project_id, 'prefix' => 'CHR'])->value('last') ?? 0;
            $seq++;
            DB::table('display_sequences')->updateOrInsert(['project_id' => $c->project_id, 'prefix' => 'CHR'], ['last' => $seq]);
            DB::table('characters')->where('id', $c->id)->update(['display_code' => sprintf('CHR-%03d', $seq)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('realtime_sessions');
        Schema::dropIfExists('workflow_completions');
        Schema::dropIfExists('preset_assignments');
        Schema::table('library_presets', fn (Blueprint $t) => $t->dropColumn('version'));
        Schema::dropIfExists('screenplay_imports');
        Schema::dropIfExists('props');
        Schema::dropIfExists('environment_views');
        Schema::dropIfExists('environments');
        Schema::dropIfExists('look_assignments');
        Schema::table('character_looks', fn (Blueprint $t) => $t->dropColumn(['facial_hair', 'conditions']));
        Schema::table('characters', function (Blueprint $t) {
            $t->dropUnique(['project_id', 'display_code']);
            $t->dropColumn(['display_code', 'origin']);
        });
        Schema::dropIfExists('display_sequences');
    }
};
