<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hero_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hero_id')->constrained('heroes')->cascadeOnDelete();
            $table->string('type');
            $table->json('payload');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['hero_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hero_notifications');
    }
};
