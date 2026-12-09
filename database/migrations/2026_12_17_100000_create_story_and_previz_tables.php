<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Story & Synopsis: versioned story brief. Saving an approved version starts a new draft version.
        Schema::create('project_stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft');   // draft | approved
            $table->string('logline', 500)->nullable();
            $table->text('synopsis')->nullable();
            $table->string('themes', 500)->nullable();
            $table->string('direction', 40)->nullable();      // creative direction card
            $table->string('working_title', 150)->nullable();
            $table->string('genre', 40)->nullable();
            $table->string('tone', 255)->nullable();
            $table->string('audience', 255)->nullable();
            $table->text('theme_message')->nullable();
            $table->string('structure', 30)->default('Three act');
            $table->text('beats')->nullable();
            $table->text('constraints')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'version']);
        });

        // 3D World & Action Previz: blocking state per shot, and recorded motion reference versions.
        Schema::create('previz_worlds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shot_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('state');
            $table->unsignedInteger('block_rev')->default(0);
            $table->timestamps();
        });

        Schema::create('previz_motions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asset_version_id')->constrained('asset_versions')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('name', 150);
            $table->string('source', 40);                 // Local geometric proxy | Imported reference | Screen capture
            $table->decimal('duration', 6, 2);
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->unsignedInteger('block_rev')->default(0);
            $table->json('snapshot')->nullable();          // world, action, move, keys, blocking, fps
            $table->timestamps();
        });

        Schema::table('shots', function (Blueprint $table) {
            $table->foreignId('previz_motion_id')->nullable()->after('master_asset_id')->constrained('previz_motions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shots', fn (Blueprint $t) => $t->dropConstrainedForeignId('previz_motion_id'));
        Schema::dropIfExists('previz_motions');
        Schema::dropIfExists('previz_worlds');
        Schema::dropIfExists('project_stories');
    }
};
