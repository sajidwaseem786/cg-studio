<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Multi-Camera Studio: one locked master performance per shot and 2–5 independent camera sources with an editorial cut list. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('multicam_setups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('shot_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('master_version_id')->nullable()->constrained('asset_versions')->nullOnDelete();
            $t->boolean('master_locked')->default(false);
            $t->unsignedInteger('master_revision')->default(0);
            $t->decimal('duration', 5, 2)->default(5);
            $t->unsignedSmallInteger('fps')->default(24);
            $t->text('shared_notes')->nullable();
            $t->json('cameras');   // [{id, name, angle, lens, height, distance, tilt, roll, size, movement, notes, take_asset_id, start_asset_id, end_asset_id, master_revision}]
            $t->json('cuts')->nullable(); // [{t, camera}]
            $t->boolean('cuts_reviewed')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('multicam_setups');
    }
};
