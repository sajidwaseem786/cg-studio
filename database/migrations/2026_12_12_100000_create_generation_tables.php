<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 — AI Video, Image & Audio Generation.
 * - shots.video_asset_id: the shot's video; every take (AI, performance capture or upload) is a version of it.
 * - characters.voice: default voice for the character (used by every audio track unless overridden).
 * - shot_audio_tracks: one independent audio/voice track per character per shot.
 * - performance_captures: a ≤30 s recorded performance turned into AI video for one shot (no segmentation).
 * - ai_generations: retry lineage; asset_versions: which generation produced the version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shots', function (Blueprint $table) {
            $table->foreignId('video_asset_id')->nullable()->after('end_frame_asset_id')->constrained('assets')->nullOnDelete();
        });
        Schema::table('characters', function (Blueprint $table) {
            $table->json('voice')->nullable();
        });
        Schema::table('ai_generations', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->foreignId('retry_of_id')->nullable()->constrained('ai_generations')->nullOnDelete();
        });
        Schema::table('asset_versions', function (Blueprint $table) {
            $table->foreignId('ai_generation_id')->nullable()->constrained('ai_generations')->nullOnDelete();
        });

        Schema::create('shot_audio_tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $table->string('character_name', 120);
            $table->text('text')->nullable();               // the line(s) to speak
            $table->json('voice')->nullable();              // override of the character's default voice
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete(); // audio file (versions = takes)
            $table->decimal('offset_seconds', 6, 2)->default(0); // where the line starts in the shot
            $table->unsignedTinyInteger('volume')->default(100);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('performance_captures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_asset_id')->nullable()->constrained('assets')->nullOnDelete();   // recorded performance (kept)
            $table->foreignId('identity_asset_id')->nullable()->constrained('assets')->nullOnDelete(); // who it becomes
            $table->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('duration_seconds', 6, 2)->nullable();
            $table->string('duration_source', 20)->nullable(); // file | browser
            $table->json('calibration')->nullable();          // snapshot of the shot calibration at capture time
            $table->boolean('consent')->default(false);
            $table->timestamp('consent_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('ai_generation_id')->nullable()->constrained('ai_generations')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_captures');
        Schema::dropIfExists('shot_audio_tracks');
        Schema::table('asset_versions', fn (Blueprint $t) => $t->dropConstrainedForeignId('ai_generation_id'));
        Schema::table('ai_generations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('retry_of_id');
            $t->dropColumn('attempt');
        });
        Schema::table('characters', fn (Blueprint $t) => $t->dropColumn('voice'));
        Schema::table('shots', fn (Blueprint $t) => $t->dropConstrainedForeignId('video_asset_id'));
    }
};
