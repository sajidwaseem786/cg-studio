<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Creative preset library of the Preset Settings page (prototype V1.23 "p20").
    // user_id null = standard preset (free, shared by everyone); otherwise a user's custom preset.
    public function up(): void
    {
        Schema::create('library_presets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('category', 30)->index();       // camera, visual, character, …
            $table->string('field', 80)->index();          // control it applies to, e.g. camera|angle
            $table->string('field_label');                 // e.g. Camera angle
            $table->string('name');
            $table->text('value');                         // the reusable selection / instruction
            $table->json('tags')->nullable();
            $table->mediumText('svg')->nullable();         // schematic art; null = drawn from the category
            $table->boolean('is_public')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_presets');
    }
};
