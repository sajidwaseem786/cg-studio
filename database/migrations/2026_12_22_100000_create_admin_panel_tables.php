<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V1.40 Admin Panel (24 routes, reference/v1.40/CG_Studio_Admin_Panel_v1_40.html; Prompt W).
 * Admin roles, an append-only admin audit trail, platform settings, model availability, versioned prices,
 * preset moderation, visual catalogue revisions and support cases.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('admin_role', 30)->nullable()->after('email')->index(); // null = Studio user only
            $t->timestamp('suspended_at')->nullable()->after('admin_role');
        });

        Schema::create('admin_audits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('role', 30)->nullable();
            $t->string('action', 120);
            $t->string('target', 190)->nullable();
            $t->text('reason')->nullable();
            $t->json('changes')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index('created_at');
        });

        Schema::create('platform_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key', 60)->unique();
            $t->json('value')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('model_overrides', function (Blueprint $t) {
            $t->id();
            $t->string('model_key', 190)->unique(); // "<group>|<model id>"
            $t->string('status', 20)->default('enabled'); // enabled | disabled
            $t->boolean('schema_reviewed')->default(false);
            $t->text('notes')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('price_revisions', function (Blueprint $t) {
            $t->id();
            $t->string('model_key', 190)->index();
            $t->string('variant', 40)->nullable(); // resolution for per-resolution prices
            $t->decimal('old_price', 12, 5)->nullable();
            $t->decimal('new_price', 12, 5)->nullable(); // null = price unknown: blocks paid generation
            $t->string('reason', 500);
            $t->timestamp('effective_at')->index();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('library_presets', function (Blueprint $t) {
            $t->string('moderation_status', 20)->default('private')->after('is_public')->index(); // private | pending | public | rejected | flagged
            $t->text('moderation_note')->nullable()->after('moderation_status');
            $t->foreignId('moderated_by')->nullable()->after('moderation_note')->constrained('users')->nullOnDelete();
            $t->timestamp('moderated_at')->nullable()->after('moderated_by');
            $t->unsignedInteger('reports')->default(0)->after('moderated_at');
        });
        // Presets published before moderation existed stay public (decision 33).
        DB::table('library_presets')->where('is_public', true)->update(['moderation_status' => 'public']);

        Schema::create('visual_catalogue_revisions', function (Blueprint $t) {
            $t->id();
            $t->string('vc_id', 40)->index();
            $t->unsignedInteger('revision');
            $t->string('state', 20)->default('draft'); // draft | published | superseded | rejected
            $t->longText('svg')->nullable();
            $t->string('visual_status', 60)->nullable();
            $t->text('definition')->nullable();
            $t->text('instructions')->nullable();
            $t->string('reason', 500);
            $t->unsignedInteger('restores_revision')->nullable(); // rollback source
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['vc_id', 'revision']);
        });

        Schema::create('support_cases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('subject', 190);
            $t->string('reference', 120)->nullable(); // job / export / preset id
            $t->string('status', 20)->default('Open'); // Open | Escalated | Resolved
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_cases');
        Schema::dropIfExists('visual_catalogue_revisions');
        Schema::table('library_presets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('moderated_by');
            $t->dropColumn(['moderation_status', 'moderation_note', 'moderated_at', 'reports']);
        });
        Schema::dropIfExists('price_revisions');
        Schema::dropIfExists('model_overrides');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('admin_audits');
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['admin_role', 'suspended_at']);
        });
    }
};
