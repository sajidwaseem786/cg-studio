<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * V1.40 Director & Collaboration: subscription plan (simulated), coin ledger split by source lot
 * (non-transferable starting allowance vs purchased), project allocations, coin requests,
 * scene explanations and department briefs (Don't Spoil the Story).
 * No real payments are processed — every purchase / plan change is a local simulation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->unsignedTinyInteger('plan')->default(0)->after('password');
            $t->json('plans_granted')->nullable()->after('plan');
            $t->unsignedInteger('starter_coins')->default(0)->after('plans_granted');
            $t->unsignedInteger('purchased_coins')->default(0)->after('starter_coins');
        });

        Schema::create('coin_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 60);          // Starting allowance, Simulated top-up, Allocated, Reclaimed, Generation, Team generation…
            $t->string('source', 60);        // Non-transferable, Purchased, Starting allowance, Allocated purchased
            $t->integer('amount');           // signed
            $t->string('detail')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });

        Schema::create('coin_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete(); // funding owner
            $t->string('kind', 30);          // Team member, Department, Assignment
            $t->string('recipient');
            $t->unsignedInteger('remaining')->default(0);
            $t->unsignedInteger('used')->default(0);
            $t->unsignedInteger('threshold')->default(100);
            $t->timestamps();
        });

        Schema::create('coin_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('coin_allocation_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20);          // spend | allocation
            $t->unsignedInteger('amount');
            $t->string('reason');
            $t->string('status', 20)->default('Pending');
            $t->timestamps();
        });

        Schema::create('scene_explanations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('scope', 20);         // sequence, scene, action, shot, asset
            $t->string('target_key', 120);   // scope|scene|target
            $t->string('mode', 20)->default('Hybrid');
            $t->text('notes')->nullable();
            $t->text('private_notes')->nullable();
            $t->json('versions')->nullable();
            $t->json('approved')->nullable();
            $t->timestamps();
            $t->unique(['project_id', 'target_key']);
        });

        Schema::table('projects', function (Blueprint $t) {
            $t->boolean('protect_story')->default(true);
        });

        Schema::create('department_briefs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('scene_key', 60)->nullable();
            $t->string('scene_rev', 60)->nullable(); // scene fingerprint when published
            $t->string('scope', 20);
            $t->string('target', 60);
            $t->string('target_label')->nullable();
            $t->string('department', 60);
            $t->string('member');
            $t->json('data');
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });

        Schema::create('brief_context_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('department_brief_id')->nullable()->constrained()->nullOnDelete();
            $t->string('member');
            $t->text('text');
            $t->string('status', 40)->default('Pending');
            $t->timestamps();
        });

        // Existing accounts receive the Free starting allowance once.
        foreach (DB::table('users')->pluck('id') as $id) {
            DB::table('users')->where('id', $id)->update(['plans_granted' => json_encode([0]), 'starter_coins' => 150]);
            DB::table('coin_transactions')->insert([
                'user_id' => $id, 'kind' => 'Starting allowance', 'source' => 'Non-transferable', 'amount' => 150,
                'detail' => 'Free registration', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('brief_context_requests');
        Schema::dropIfExists('department_briefs');
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn('protect_story'));
        Schema::dropIfExists('scene_explanations');
        Schema::dropIfExists('coin_requests');
        Schema::dropIfExists('coin_allocations');
        Schema::dropIfExists('coin_transactions');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['plan', 'plans_granted', 'starter_coins', 'purchased_coins']));
    }
};
