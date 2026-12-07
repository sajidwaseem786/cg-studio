<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('folder_id')->constrained('project_folders')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // uploader / owner
            $table->string('type', 20)->index();             // image | video | audio | document
            $table->string('title', 150);                    // human title, editable
            $table->string('base_name', 190);                // auto-generated name stem (unique per project)
            $table->string('original_filename', 255)->index(); // first uploaded filename, searchable
            $table->string('status', 20)->default('draft')->index(); // draft | processing | under_review | approved | rejected
            $table->text('description')->nullable();
            $table->json('tags')->nullable();

            // Filmmaking context. Free references until Modules 2–5 create real
            // script / character / scene / shot records; then these become FKs.
            $table->string('context', 30)->default('reference'); // screenplay | character | storyboard | scene | shot | start_frame | end_frame | generated_video | audio | final | reference
            $table->string('script_ref', 60)->nullable();
            $table->string('character_ref', 100)->nullable();
            $table->string('scene_ref', 30)->nullable();
            $table->string('shot_ref', 30)->nullable();

            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->unsignedBigInteger('approved_version_id')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'base_name']);
        });

        Schema::create('asset_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('disk', 30);
            $table->string('path', 255);
            $table->string('original_filename', 255)->index();
            $table->string('extension', 12);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['asset_id', 'version']);
        });

        // Directed asset-to-asset relationships, e.g. storyboard → start frame → generated video.
        Schema::create('asset_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('linked_asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('relation', 30);
            $table->timestamps();
            $table->unique(['asset_id', 'linked_asset_id', 'relation']);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('description', 255);
            $table->timestamps();
            $table->index(['project_id', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('storage_limit_bytes')->nullable(); // null = config default
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('storage_limit_bytes'));
        Schema::dropIfExists('activities');
        Schema::dropIfExists('asset_links');
        Schema::dropIfExists('asset_versions');
        Schema::dropIfExists('assets');
    }
};
