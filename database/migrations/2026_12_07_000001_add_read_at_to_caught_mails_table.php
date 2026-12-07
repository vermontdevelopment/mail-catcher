<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('caught_mails', function (Blueprint $table) {
            // Shared read state, the same for all users
            $table->timestamp('read_at')->nullable();
            $table->index('read_at');
        });
    }

    public function down(): void
    {
        Schema::table('caught_mails', function (Blueprint $table) {
            $table->dropIndex(['read_at']);
            $table->dropColumn('read_at');
        });
    }
};
