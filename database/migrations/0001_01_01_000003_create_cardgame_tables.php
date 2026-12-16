<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('game_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('room_code', 12)->unique();
            $table->enum('game_type', ['tien_len', 'to_tom']);
            $table->string('room_name', 80);
            $table->bigInteger('min_coins')->default(0);
            $table->unsignedTinyInteger('max_players')->default(4);
            $table->enum('status', ['waiting', 'playing', 'finished'])->default('waiting');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['status', 'game_type'], 'idx_rooms_status_game');
        });

        Schema::create('room_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('game_rooms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->unsignedTinyInteger('seat_no');
            $table->timestamp('joined_at')->useCurrent();

            $table->unique(['room_id', 'user_id'], 'uq_room_user');
            $table->unique(['room_id', 'seat_no'], 'uq_room_seat');
        });

        Schema::create('game_states', function (Blueprint $table) {
            $table->unsignedBigInteger('room_id')->primary();
            $table->json('state_json');
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->foreign('room_id')->references('id')->on('game_rooms')->cascadeOnDelete();
        });

        Schema::create('coin_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('admin_id')->nullable()->constrained('users');
            $table->bigInteger('amount');
            $table->bigInteger('balance_after');
            $table->string('reason', 255);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at'], 'idx_coin_user_date');
        });

        Schema::create('game_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->nullable()->constrained('game_rooms')->nullOnDelete();
            $table->enum('game_type', ['tien_len', 'to_tom']);
            $table->foreignId('winner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('summary')->nullable();
            $table->timestamp('played_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_history');
        Schema::dropIfExists('coin_transactions');
        Schema::dropIfExists('game_states');
        Schema::dropIfExists('room_players');
        Schema::dropIfExists('game_rooms');
    }
};
