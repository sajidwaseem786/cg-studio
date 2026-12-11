<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * I10 visual annotations: vector marks tied to an exact frame asset version (never baked into pixels).
 * Coordinates use the 1000x600 annotation viewBox; the source image dimensions are stored alongside.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('frame_annotations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('shot_id')->constrained()->cascadeOnDelete();
            $t->string('frame', 8);                        // start | end
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->foreignId('asset_version_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('source_width')->nullable();
            $t->unsignedInteger('source_height')->nullable();
            $t->json('marks');
            $t->json('findings')->nullable();
            $t->text('notes')->nullable();
            $t->text('prompt_edit')->nullable();          // null = automatic prompt
            $t->boolean('reuse_source')->default(false);
            $t->string('status', 20)->default('draft');   // draft | saved (Reject & Correct) | quoted | used
            $t->json('correction')->nullable();           // frozen snapshot at Reject & Correct
            $t->foreignId('ai_generation_id')->nullable()->constrained('ai_generations')->nullOnDelete();
            $t->timestamps();
            $t->unique('asset_version_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frame_annotations');
    }
};
