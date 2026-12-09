<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Optional project cover chosen from the project's approved images (else picked automatically). */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('cover_asset_id')->nullable()->after('visibility')->constrained('assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cover_asset_id');
        });
    }
};
