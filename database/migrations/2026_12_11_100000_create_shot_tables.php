<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 5 — Cinematic Production Studio.
 * shots: the production shot list (from approved storyboards or added by hand) with
 * cinematography, start/end frames, camera path, lighting, exposure and calibration.
 * bridge_shots: optional link between the last shot of one sequence and the first of the next.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('storyboard_id')->nullable()->constrained()->nullOnDelete(); // sequence
            $table->foreignId('storyboard_panel_id')->nullable()->constrained()->nullOnDelete(); // storyboard reference
            $table->foreignId('analysis_scene_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scene_number', 10);
            $table->string('shot_number', 10);
            $table->unsignedInteger('position')->default(0);
            $table->string('purpose')->nullable();
            $table->string('subject')->nullable();
            $table->string('framing', 10)->default('ms');
            $table->string('angle', 10)->default('eye');
            $table->decimal('lens_mm', 6, 1)->nullable();
            $table->string('movement', 20)->default('static');
            $table->decimal('duration_seconds', 6, 2)->default(3);
            $table->text('action')->nullable();
            $table->text('dialogue')->nullable();
            $table->json('characters')->nullable();
            $table->string('location')->nullable();
            $table->string('time_of_day')->nullable();
            $table->text('director_notes')->nullable();
            $table->foreignId('start_frame_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->foreignId('end_frame_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->json('camera_path')->nullable();
            $table->json('lighting')->nullable();
            $table->json('exposure')->nullable();
            $table->json('calibration')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'position']);
        });

        Schema::create('bridge_shots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_storyboard_id')->constrained('storyboards')->cascadeOnDelete();
            $table->foreignId('to_storyboard_id')->constrained('storyboards')->cascadeOnDelete();
            $table->foreignId('from_shot_id')->nullable()->constrained('shots')->nullOnDelete(); // its END frame is used
            $table->foreignId('to_shot_id')->nullable()->constrained('shots')->nullOnDelete();   // its START frame is used
            $table->string('mode', 20)->default('skip'); // skip = direct cut, bridge = plan a bridging shot
            $table->decimal('duration_seconds', 5, 2)->nullable();
            $table->json('continuity')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['from_storyboard_id', 'to_storyboard_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bridge_shots');
        Schema::dropIfExists('shots');
    }
};
