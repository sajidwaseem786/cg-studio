<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visual_catalogue_entries', function (Blueprint $t) {
            $t->string('definition_source', 20)->nullable()->after('definition'); // client | studio
        });
    }

    public function down(): void
    {
        Schema::table('visual_catalogue_entries', fn (Blueprint $t) => $t->dropColumn('definition_source'));
    }
};
