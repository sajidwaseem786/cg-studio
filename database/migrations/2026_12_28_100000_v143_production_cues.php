<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V1.43 owner decision 1 (22 Dec 2026): accepted sound, music and blocking drafts are saved as production records.
 * The schema had no audio / SFX / music cue or blocking-note table (shot_audio_tracks hold spoken lines only and
 * previz_worlds hold one shot's geometric rehearsal state), so this adds one table. New table only — reversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_cues', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('department', 20);                 // sound | music | blocking
            $t->string('kind', 20)->nullable();           // sfx | ambience | foley (sound)
            $t->string('natural_key', 120);               // stable key across imports, e.g. "sound:2#1"
            $t->string('scene_number', 10)->nullable();
            $t->foreignId('analysis_scene_id')->nullable()->constrained('analysis_scenes')->nullOnDelete();
            $t->foreignId('shot_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $t->text('text');                              // the cue, music direction or blocking note
            $t->text('rehearsal')->nullable();             // optional 3D rehearsal guidance (blocking)
            $t->foreignId('source_version_id')->nullable()->constrained('asset_versions')->nullOnDelete(); // screenplay revision
            $t->foreignId('prepared_import_id')->nullable()->constrained()->nullOnDelete();
            $t->json('origin')->nullable();                // field => prepared | manual
            $t->string('status', 20)->default('draft');   // draft | approved
            $t->timestamps();
            $t->unique(['project_id', 'natural_key']);
            $t->index(['project_id', 'department', 'scene_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_cues');
    }
};
