<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 7 — Review, Upscaling & Post-production.
 * - review_comments: notes and decisions on a take (optionally at a time code), per shot / bridge.
 * - upscale_jobs + upscale_items: one job per request (beat, sequence, scene or movie); one item per clip.
 *   Items are the internal chunks: each is sent, checked, retried and saved on its own, so a two-hour
 *   movie never runs as one blocking task and a failure never loses finished clips (checkpoints).
 * - shots / bridge_shots.master_asset_id: the upscaled master (each upscale is a new version).
 * - title_animations: AI or uploaded title cards stored as assets.
 * - resolve_exports: DaVinci Resolve handoff packages (FCPXML + media + cue sheets), never with transitions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->morphs('subject');                       // Shot or BridgeShot
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('asset_version_id')->nullable()->constrained()->nullOnDelete(); // the take it is about
            $table->decimal('timecode_seconds', 8, 2)->nullable();
            $table->string('kind', 20)->default('comment');  // comment | approved | rejected | changes | regenerate
            $table->text('body')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('upscale_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scope', 20);                     // beat | sequence | scene | movie
            $table->json('scope_ref')->nullable();
            $table->string('scope_label', 200);
            $table->string('model', 120);
            $table->json('settings')->nullable();
            $table->string('status', 24)->default('queued'); // queued | running | paused | completed | completed_with_errors | cancelled
            $table->unsignedInteger('items_total')->default(0);
            $table->unsignedInteger('items_done')->default(0);
            $table->unsignedInteger('items_failed')->default(0);
            $table->unsignedInteger('items_skipped')->default(0);
            $table->decimal('seconds_total', 10, 2)->default(0);
            $table->decimal('estimated_cost', 10, 4)->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();   // last checkpoint; a stale one is resumed by the watchdog
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('upscale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upscale_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->morphs('subject');                       // Shot or BridgeShot
            $table->string('label', 160);
            $table->foreignId('source_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->foreignId('source_version_id')->nullable()->constrained('asset_versions')->nullOnDelete(); // pinned take
            $table->decimal('duration_seconds', 8, 2)->nullable();
            $table->unsignedSmallInteger('source_height')->nullable();
            $table->decimal('upscale_factor', 4, 2)->nullable();
            $table->string('status', 20)->default('pending'); // pending | running | completed | failed | skipped | cancelled
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->foreignId('ai_generation_id')->nullable()->constrained('ai_generations')->nullOnDelete();
            $table->foreignId('result_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->foreignId('result_version_id')->nullable()->constrained('asset_versions')->nullOnDelete();
            $table->decimal('estimated_cost', 10, 4)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['upscale_job_id', 'status']);
        });

        Schema::table('shots', function (Blueprint $table) {
            $table->foreignId('master_asset_id')->nullable()->after('video_asset_id')->constrained('assets')->nullOnDelete();
        });
        Schema::table('bridge_shots', function (Blueprint $table) {
            $table->foreignId('master_asset_id')->nullable()->after('video_asset_id')->constrained('assets')->nullOnDelete();
        });

        Schema::create('title_animations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->string('subtitle', 160)->nullable();
            $table->string('placement', 20)->default('opening'); // opening | end | chapter
            $table->string('style', 30)->default('storybook');
            $table->decimal('duration_seconds', 5, 2)->default(5);
            $table->text('notes')->nullable();
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete(); // versions = takes
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('resolve_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scope', 20);
            $table->json('scope_ref')->nullable();
            $table->string('scope_label', 200);
            $table->json('settings')->nullable();
            $table->string('status', 20)->default('queued'); // queued | building | ready | failed
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedInteger('clips_total')->default(0);
            $table->unsignedInteger('missing_count')->default(0);
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->json('report')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resolve_exports');
        Schema::dropIfExists('title_animations');
        Schema::table('bridge_shots', fn (Blueprint $t) => $t->dropConstrainedForeignId('master_asset_id'));
        Schema::table('shots', fn (Blueprint $t) => $t->dropConstrainedForeignId('master_asset_id'));
        Schema::dropIfExists('upscale_items');
        Schema::dropIfExists('upscale_jobs');
        Schema::dropIfExists('review_comments');
    }
};
