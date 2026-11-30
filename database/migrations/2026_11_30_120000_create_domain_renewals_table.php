<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_item_id')->unique()
                ->constrained('service_order_items')->cascadeOnDelete();
            $table->foreignId('domain_registration_id')
                ->constrained('domain_registrations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 40)->default('awaiting_payment');
            $table->timestamp('old_expires_at')->nullable();
            $table->timestamp('new_expires_at')->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->string('registrar_order_id')->nullable()->index();
            $table->string('registrar_request_id')->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->text('last_error_message')->nullable();
            $table->json('registrar_metadata')->nullable();
            $table->timestamp('notification_sent_at')->nullable();
            $table->timestamps();
            $table->index(['domain_registration_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_renewals');
    }
};
