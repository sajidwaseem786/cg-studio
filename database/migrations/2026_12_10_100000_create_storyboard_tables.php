<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // A storyboard sequence (e.g. "Sequence 01 · Return") covering one or more scenes.
        Schema::create('storyboards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('screenplay_analysis_id')->nullable()->constrained()->nullOnDelete(); // breakdown it was built from
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->json('scene_numbers')->nullable();
            $table->string('status', 20)->default('draft');   // draft | approved
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'name']);
        });

        // One panel = one planned shot. Its image is a normal Asset (so it is versioned).
        Schema::create('storyboard_panels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storyboard_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('analysis_scene_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scene_number', 10);
            $table->string('shot_number', 10);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('framing', 20)->default('ws');
            $table->string('angle', 20)->default('eye');
            $table->string('movement', 20)->default('static');
            $table->text('action')->nullable();
            $table->text('dialogue')->nullable();
            $table->json('characters')->nullable();
            $table->string('location', 150)->nullable();
            $table->string('time_of_day', 40)->nullable();
            $table->text('notes')->nullable();                  // director notes
            $table->decimal('duration_seconds', 5, 1)->default(3);
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('draft');    // draft | under_review | approved | rejected
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storyboard_panels');
        Schema::dropIfExists('storyboards');
    }
};
