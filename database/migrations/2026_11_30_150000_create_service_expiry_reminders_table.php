<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_expiry_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_service_id')->constrained()->cascadeOnDelete();
            $table->date('expiry_date');
            $table->unsignedSmallInteger('days_before_expiry');
            $table->string('status', 20)->default('pending');
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->timestamps();
            $table->unique(
                ['user_service_id', 'expiry_date', 'days_before_expiry'],
                'service_expiry_reminders_service_date_days_unique'
            );
            $table->index(['status', 'expiry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_expiry_reminders');
    }
};
