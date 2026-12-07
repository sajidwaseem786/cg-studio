<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('project_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('project_folders')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('code', 10)->nullable(); // default root folders: SCR | CHR | STB | SHT | AUD | FIN
            $table->string('purpose', 255)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['project_id', 'parent_id', 'name']);
        });

        // Backfill the six default folders for projects created before Module 1.
        $now = now();
        foreach (DB::table('projects')->pluck('id') as $projectId) {
            foreach (config('cgstudio.default_folders') as $i => $f) {
                DB::table('project_folders')->insert([
                    'project_id' => $projectId, 'name' => $f['name'], 'code' => $f['code'], 'purpose' => $f['purpose'],
                    'position' => $i + 1, 'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_folders');
    }
};
