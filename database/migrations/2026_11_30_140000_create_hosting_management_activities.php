<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosting_management_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hosting_account_id')->constrained()->cascadeOnDelete();
            $table->string('action', 80);
            $table->string('result', 24)->default('started');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['hosting_account_id', 'created_at']);
            $table->index(['user_id', 'action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosting_management_activities');
    }
};
