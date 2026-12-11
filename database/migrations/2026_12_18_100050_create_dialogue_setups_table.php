<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * I11 multi-speaker dialogue setup per shot: speaker screen order, shot-only line overrides (the screenplay /
 * dialogue tracks are never mutated), line inclusion, manual time-stamped identity anchors and the source take.
 * Identity keys are character ids (never card position).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dialogue_setups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('shot_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('source_asset_version_id')->nullable()->constrained('asset_versions')->nullOnDelete();
            $t->json('speaker_order')->nullable();   // [speaker key]
            $t->json('overrides')->nullable();       // {track_id: {text, start, duration, voice}}
            $t->json('use')->nullable();             // {track_id: false}
            $t->json('anchors')->nullable();         // {speaker key: [{time, x, y}]}
            $t->boolean('hide_tags')->default(false);
            $t->boolean('reuse_rejected')->default(false);
            $t->text('notes')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dialogue_setups');
    }
};
