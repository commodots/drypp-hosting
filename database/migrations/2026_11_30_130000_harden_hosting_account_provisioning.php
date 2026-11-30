<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hosting_accounts', function (Blueprint $table) {
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('activation_notified_at')->nullable();
            $table->unique('cpanel_username');
        });
    }

    public function down(): void
    {
        Schema::table('hosting_accounts', function (Blueprint $table) {
            $table->dropUnique(['cpanel_username']);
            $table->dropColumn(['activated_at', 'activation_notified_at']);
        });
    }
};
