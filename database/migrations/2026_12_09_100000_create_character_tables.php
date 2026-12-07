<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('characters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('analysis_character_id')->nullable()->constrained()->nullOnDelete(); // source in the screenplay breakdown
            $table->foreignId('folder_id')->nullable()->constrained('project_folders')->nullOnDelete(); // 02 Characters / <Name>
            $table->string('name', 100);
            $table->string('role', 20)->default('supporting'); // lead | supporting | minor | background
            $table->string('age_range', 40)->nullable();       // only as stated by the story
            $table->text('description')->nullable();
            $table->text('personality')->nullable();
            $table->text('appearance')->nullable();
            $table->text('continuity_notes')->nullable();
            $table->string('status', 20)->default('draft');    // draft | under_review | approved
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'name']);
        });

        // Wardrobe / hair / makeup variations of one character ("looks").
        Schema::create('character_looks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->text('wardrobe')->nullable();
            $table->text('hair')->nullable();
            $table->text('makeup')->nullable();
            $table->text('accessories')->nullable();
            $table->json('scenes')->nullable();               // scene numbers where this look is used
            $table->boolean('is_default')->default(false);
            $table->string('status', 20)->default('draft');   // draft | under_review | approved
            $table->timestamp('approved_at')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['character_id', 'name']);
        });

        // Reference images: the asset stays in the Asset Library; this records its role for the character.
        Schema::create('character_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->foreignId('character_look_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30)->default('other');
            $table->boolean('is_primary')->default(false);
            $table->string('source', 20)->default('upload');   // upload | library | ai
            $table->timestamp('consent_confirmed_at')->nullable(); // required for photos of real people
            $table->foreignId('consent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->unique(['character_id', 'asset_id']);
        });

        // Provider-agnostic AI job record (fal.ai first). Reused by later modules.
        Schema::create('ai_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->nullableMorphs('subject');                  // e.g. App\Models\Character
            $table->string('purpose', 40);                      // character_portrait | ...
            $table->string('provider', 20)->default('fal');
            $table->string('model', 120);
            $table->text('prompt');
            $table->json('params')->nullable();
            $table->json('reference_asset_ids')->nullable();
            $table->string('status', 20)->default('queued')->index(); // queued | submitted | running | completed | failed | cancelled
            $table->string('provider_request_id', 120)->nullable();
            $table->string('status_url', 500)->nullable();
            $table->string('response_url', 500)->nullable();
            $table->string('cancel_url', 500)->nullable();
            $table->decimal('estimated_cost', 10, 4)->nullable();
            $table->string('error', 500)->nullable();
            $table->json('result_asset_ids')->nullable();
            $table->unsignedSmallInteger('polls')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_generations');
        Schema::dropIfExists('character_references');
        Schema::dropIfExists('character_looks');
        Schema::dropIfExists('characters');
    }
};
