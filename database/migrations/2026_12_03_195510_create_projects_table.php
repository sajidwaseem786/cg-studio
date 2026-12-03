<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // New Project: Production details + Technical settings
            $table->string('title', 150);
            $table->string('type', 30);                          // short_film | feature_film | series_episode | documentary
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('primary_language', 5)->default('en'); // en | fr | ht | es
            $table->string('aspect_ratio', 10)->default('16:9');  // 16:9 | 2.39:1 | 9:16
            $table->unsignedTinyInteger('frame_rate')->default(24); // 24 | 25 | 30
            $table->foreignId('genre_preset_id')->nullable()->constrained('presets')->nullOnDelete();

            // Additional project setup
            $table->foreignId('target_audience_preset_id')->nullable()->constrained('presets')->nullOnDelete();
            $table->foreignId('brief_preset_id')->nullable()->constrained('presets')->nullOnDelete();
            $table->foreignId('visual_approach_preset_id')->nullable()->constrained('presets')->nullOnDelete();
            $table->unsignedInteger('target_budget_coins')->default(1000);
            $table->date('target_delivery_date')->nullable();
            $table->string('visibility', 20)->default('private'); // private | invite_only

            $table->string('status', 20)->default('draft')->index(); // draft | active | archived
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
