<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_history', function (Blueprint $table): void {
            $table->unsignedBigInteger('pot_amount')->default(0);
            $table->unsignedBigInteger('commission_amount')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('game_history', function (Blueprint $table): void {
            $table->dropColumn(['pot_amount', 'commission_amount']);
        });
    }
};
