<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The starter's example "tasks" feature is gone: the member area is for favourites and requests. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('tasks');
    }

    public function down(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }
};
