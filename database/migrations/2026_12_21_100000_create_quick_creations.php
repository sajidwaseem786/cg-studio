<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quick Creation (routes 02–08 + My creations). Standalone creations live in one hidden personal
 * workspace per user (projects.kind = 'quick'), so media reuse the versioned asset store, private
 * file access and the generation queue. That workspace never appears in Projects.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $t) {
            $t->string('kind', 12)->default('film')->after('user_id')->index();
        });
        Schema::create('quick_creations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete(); // the hidden Quick Creation workspace
            $t->string('kind', 16);       // image, video, character, environment, performance, audio
            $t->string('title', 150);
            $t->string('status', 20)->default('pending'); // uploaded, generating, pending, approved, rejected, failed, cancelled, draft
            $t->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('ai_generation_id')->nullable()->constrained()->nullOnDelete();
            $t->json('data')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quick_creations');
        Schema::table('projects', function (Blueprint $t) {
            $t->dropIndex(['kind']);
            $t->dropColumn('kind');
        });
    }
};
