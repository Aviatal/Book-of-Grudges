<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tokens', function (Blueprint $table) {
            // Bieżąca Żywotność NPC; null = pełna (wartość Żyw z karty)
            $table->unsignedSmallInteger('current_wounds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tokens', function (Blueprint $table) {
            $table->dropColumn('current_wounds');
        });
    }
};
