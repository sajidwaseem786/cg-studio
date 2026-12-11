<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Central visual catalogue (V1.37 snapshot shipped with V1.40): canonical entries + field aliases. Read-only in the Studio. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visual_catalogue_entries', function (Blueprint $t) {
            $t->id();
            $t->string('vc_id', 40)->unique();
            $t->string('key')->index();
            $t->string('name');
            $t->string('category', 80)->index();
            $t->string('status', 60)->nullable();
            $t->string('origin', 120)->nullable();
            $t->string('revision', 20)->nullable();
            $t->longText('svg')->nullable();
            $t->text('animation')->nullable();
            $t->boolean('animation_required')->default(false);
            $t->text('audio')->nullable();
            $t->boolean('audio_required')->default(false);
            $t->text('definition')->nullable();
            $t->text('instructions')->nullable();
            $t->string('hash', 64);
            $t->timestamps();
        });
        Schema::create('visual_catalogue_aliases', function (Blueprint $t) {
            $t->id();
            $t->string('alias')->unique();
            $t->string('vc_id', 40)->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visual_catalogue_aliases');
        Schema::dropIfExists('visual_catalogue_entries');
    }
};
