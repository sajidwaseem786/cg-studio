<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V1.43 AM-045I (one-click project prompt injection) + AM-047 (automatic production preparation).
 * Additive and reversible: new tables only, nothing existing is altered or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Versioned Create / Analyse writing templates (Admin Panel → Prompt templates).
        Schema::create('prompt_templates', function (Blueprint $t) {
            $t->id();
            $t->string('key', 20);                       // create | analyse
            $t->unsignedInteger('version');
            $t->longText('body');
            $t->string('status', 12)->default('draft');   // draft | published | retired
            $t->string('notes', 500)->nullable();
            $t->unsignedInteger('rollback_of')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['key', 'version']);
        });

        // One composer per person per project (never shared across projects).
        Schema::create('prompt_drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('mode', 10)->nullable();
            $t->longText('composer')->nullable();          // editable instructions (managed block + the director's own text)
            $t->longText('source')->nullable();            // source writing, kept separately
            $t->json('attachments')->nullable();           // asset ids of permitted attachments in this project
            $t->string('managed_hash', 64)->nullable();     // hash of the managed block as last inserted
            $t->unsignedInteger('template_version')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->unique(['project_id', 'user_id']);
        });

        // A validated preparation document (from screenplay extraction, an external response or the integrated assistant).
        Schema::create('prepared_imports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('origin', 20);                     // screenplay | external | integrated
            $t->string('mode', 10);                       // create | analyse
            $t->string('contract_version', 30);
            $t->string('content_hash', 64)->index();
            $t->string('source_hash', 64)->nullable();
            $t->longText('source_text')->nullable();
            $t->json('document');
            $t->json('pins')->nullable();                 // template, source, preset and schema versions
            $t->json('warnings')->nullable();
            $t->json('resolutions')->nullable();          // uncertain cue decisions
            $t->json('choices')->nullable();              // the director's Quick Fill choices
            $t->json('report')->nullable();               // what Quick Fill changed
            $t->string('status', 14)->default('preview');  // preview | applied | rolled_back | discarded
            $t->unsignedInteger('revision')->default(1);
            $t->foreignId('previous_id')->nullable()->constrained('prepared_imports')->nullOnDelete();
            $t->unsignedBigInteger('duplicate_of_id')->nullable();
            $t->unsignedBigInteger('operation_id')->nullable();
            $t->timestamp('applied_at')->nullable();
            $t->timestamp('rolled_back_at')->nullable();
            $t->timestamps();
        });

        // One record prepared by Quick Fill: what was written, what it replaced, provenance and approval.
        Schema::create('prepared_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prepared_import_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('department', 20);
            $t->string('ref', 40);
            $t->string('label', 200);
            $t->string('entity_type', 40)->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->boolean('created_entity')->default(false);
            $t->json('fields');                            // field => {value, previous, origin, evidence}
            $t->string('origin', 12);                      // extracted | suggested | inherited | manual | locked
            $t->string('status', 12)->default('draft');     // draft | approved | conflict | missing
            $t->json('issues')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->index(['entity_type', 'entity_id']);
        });

        // One quoted, confirmed request to the integrated writing assistant (one charge at most).
        Schema::create('ai_text_operations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->uuid('quote_id')->nullable();
            $t->string('idempotency_key', 80)->unique();
            $t->string('driver', 10);
            $t->string('model', 80);
            $t->string('operation', 20);
            $t->string('input_hash', 64);
            $t->string('status', 12);                     // reserved | sent | completed | partial | failed | uncertain | cancelled
            $t->unsignedInteger('reserved_coins')->default(0);
            $t->json('reserve_split')->nullable();
            $t->unsignedInteger('charged_coins')->nullable();
            $t->decimal('usd_estimate', 10, 4)->nullable();
            $t->decimal('usd_actual', 10, 4)->nullable();
            $t->json('usage')->nullable();
            $t->string('provider_response_id', 120)->nullable();
            $t->longText('output')->nullable();
            $t->string('error', 500)->nullable();
            $t->unsignedBigInteger('prepared_import_id')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_text_operations');
        Schema::dropIfExists('prepared_items');
        Schema::dropIfExists('prepared_imports');
        Schema::dropIfExists('prompt_drafts');
        Schema::dropIfExists('prompt_templates');
    }
};
