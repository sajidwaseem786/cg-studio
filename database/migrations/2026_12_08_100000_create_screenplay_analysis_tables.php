<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // One analysis run of one exact screenplay file version.
        Schema::create('screenplay_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();          // the screenplay asset
            $table->foreignId('asset_version_id')->constrained()->cascadeOnDelete();  // exact version analysed
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 30)->default('rules');      // rules | ai (future, fal.ai)
            $table->json('settings')->nullable();
            $table->string('status', 20)->default('queued')->index(); // queued | processing | ready | failed | approved | superseded
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('progress_label', 120)->nullable();
            $table->string('error', 500)->nullable();
            $table->string('title', 150)->nullable();             // screenplay title found on title page
            $table->longText('script_text')->nullable();          // normalized screenplay text
            $table->json('stats')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('breakdown_asset_id')->nullable()->constrained('assets')->nullOnDelete(); // CSV breakdown
            $table->foreignId('report_asset_id')->nullable()->constrained('assets')->nullOnDelete();    // readable report
            $table->timestamps();
        });

        Schema::create('analysis_scenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('screenplay_analysis_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('number', 10);                // "1", "12A"
            $table->string('heading', 255);
            $table->string('setting', 10)->nullable();   // INT | EXT | INT/EXT
            $table->string('location', 150)->nullable();
            $table->string('time_of_day', 40)->nullable();
            $table->text('summary')->nullable();
            $table->json('characters')->nullable();      // names
            $table->json('props')->nullable();           // names
            $table->unsignedInteger('line_start')->default(0);
            $table->unsignedInteger('line_end')->default(0);
            $table->unsignedSmallInteger('dialogue_lines')->default(0);
            $table->decimal('est_pages', 6, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('analysis_characters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('screenplay_analysis_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->string('first_scene', 10)->nullable();
            $table->unsignedSmallInteger('scene_count')->default(0);
            $table->unsignedSmallInteger('dialogue_lines')->default(0);
            $table->boolean('included')->default(true);  // false = not a real character (e.g. parser mistake)
            $table->timestamps();
            $table->unique(['screenplay_analysis_id', 'name']);
        });

        Schema::create('analysis_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('screenplay_analysis_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('setting', 10)->nullable();
            $table->json('times')->nullable();
            $table->unsignedSmallInteger('scene_count')->default(0);
            $table->timestamps();
        });

        Schema::create('analysis_props', function (Blueprint $table) {
            $table->id();
            $table->foreignId('screenplay_analysis_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('scene_count')->default(0);
            $table->timestamps();
            $table->unique(['screenplay_analysis_id', 'name']);
        });

        Schema::create('analysis_continuity_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('screenplay_analysis_id')->constrained()->cascadeOnDelete();
            $table->foreignId('analysis_scene_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 20)->default('general'); // wardrobe | prop | character | time | general
            $table->string('subject', 100)->nullable();
            $table->string('note', 500);
            $table->string('source', 10)->default('auto');      // auto | user
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analysis_continuity_notes');
        Schema::dropIfExists('analysis_props');
        Schema::dropIfExists('analysis_locations');
        Schema::dropIfExists('analysis_characters');
        Schema::dropIfExists('analysis_scenes');
        Schema::dropIfExists('screenplay_analyses');
    }
};
