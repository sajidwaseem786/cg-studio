<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** V1.40.1 I12 Character Voice Studio (H00 data structures). Additive only: dropping these tables restores V1.40. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();   // where recordings are stored
            $t->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('primary_language', 10)->default('en');
            $t->json('secondary_languages')->nullable();
            $t->string('accent', 120)->nullable();
            $t->json('characteristics')->nullable();
            $t->string('method', 20)->default('instant');                   // instant | professional
            $t->string('provider_model')->nullable();                       // config key of voice_studio.providers
            $t->string('status', 30)->default('draft');
            $t->unsignedTinyInteger('step')->default(1);
            $t->json('checklist')->nullable();
            $t->json('script')->nullable();                                 // selected sentences + custom lines
            $t->string('provider_voice_id')->nullable();                    // provider-side id; never transferable between providers
            $t->unsignedInteger('voice_version')->default(0);
            $t->foreignId('ai_generation_id')->nullable()->constrained('ai_generations')->nullOnDelete();
            $t->foreignId('preview_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $t->json('review')->nullable();                                 // assessment, decision, reasons, actions
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
        });
        Schema::create('voice_authorizations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('voice_profile_id')->constrained()->cascadeOnDelete();
            $t->string('speaker_name');
            $t->string('relationship', 40);                                 // self | performer | estate
            $t->text('consent_statement');
            $t->foreignId('consent_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $t->boolean('project_usage')->default(true);
            $t->boolean('commercial_usage')->default(false);
            $t->boolean('cross_project_usage')->default(false);
            $t->boolean('sharing_permission')->default(false);
            $t->date('expires_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoked_reason', 500)->nullable();
            $t->foreignId('recorded_by')->constrained('users');
            $t->json('history')->nullable();                                // audit trail
            $t->timestamps();
        });
        Schema::create('voice_samples', function (Blueprint $t) {
            $t->id();
            $t->foreignId('voice_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();                 // original, never modified
            $t->foreignId('processed_asset_id')->nullable()->constrained('assets')->nullOnDelete(); // separate processed version
            $t->string('name');
            $t->string('source', 20);                                       // record | upload | quick_load
            $t->string('category', 30)->default('neutral');
            $t->text('transcript')->nullable();
            $t->string('language', 10)->default('en');
            $t->decimal('duration', 8, 2)->default(0);
            $t->json('metrics')->nullable();
            $t->json('checks')->nullable();                                 // manual confirmations (single speaker, no music)
            $t->string('status', 20)->default('needs_improvement');         // ready | needs_improvement | rejected
            $t->json('issues')->nullable();
            $t->unsignedInteger('session')->default(1);
            $t->timestamps();
        });
        Schema::table('characters', function (Blueprint $t) {
            $t->foreignId('default_voice_preset_id')->nullable()->after('voice')->constrained('library_presets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('characters', fn (Blueprint $t) => $t->dropConstrainedForeignId('default_voice_preset_id'));
        Schema::dropIfExists('voice_samples');
        Schema::dropIfExists('voice_authorizations');
        Schema::dropIfExists('voice_profiles');
    }
};
