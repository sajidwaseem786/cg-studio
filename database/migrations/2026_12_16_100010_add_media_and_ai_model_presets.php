<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('library_presets', function (Blueprint $table) {
            $table->json('meta')->nullable()->after('svg');   // Director Vision profile: framing, angle, movement, lens, lighting, exposure
            $table->json('media')->nullable()->after('meta');  // reference media paths: image / audio / video
        });

        // AI Generation Presets: the model each user picked per task (used as the default in the creation screens).
        Schema::create('ai_model_presets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('task', 40);
            $table->string('model');
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'task']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_model_presets');
        Schema::table('library_presets', fn (Blueprint $t) => $t->dropColumn(['meta', 'media']));
    }
};
