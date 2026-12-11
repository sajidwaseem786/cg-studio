<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * V1.40 Team & Collaboration: invitations with department roles (grants), task assignments with
 * Director Vision notes, and exclusive section editing leases with an audit trail.
 * No email is sent and invited people get no account access yet — multi-user access is a later phase.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('email');
            $t->string('status', 20)->default('Pending'); // Pending, Accepted, Cancelled, Expired
            $t->json('grants');                            // [{dept, role, level}]
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
            $t->index(['project_id', 'email']);
        });

        Schema::create('project_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_member_id')->nullable()->constrained()->nullOnDelete();
            $t->string('task', 60);
            $t->string('scope', 120);
            $t->text('notes');
            $t->boolean('protect')->default(true);
            $t->string('status', 20)->default('Assigned');
            $t->timestamps();
        });

        Schema::create('section_locks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('section', 20);
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('until');
            $t->timestamps();
            $t->unique(['project_id', 'section']);
        });

        Schema::create('lock_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('section', 20);
            $t->string('owner');
            $t->string('actor');
            $t->string('reason', 80);
            $t->string('note')->nullable();
            $t->timestamps();
        });

        Schema::table('projects', function (Blueprint $t) {
            $t->boolean('collaboration_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn('collaboration_enabled'));
        Schema::dropIfExists('lock_events');
        Schema::dropIfExists('section_locks');
        Schema::dropIfExists('project_assignments');
        Schema::dropIfExists('project_members');
    }
};
