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
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username', 40)->unique();
            $table->string('password_hash', 255);
            $table->string('display_name', 60);
            $table->bigInteger('coins')->default(100000);
            $table->enum('role', ['user', 'admin'])->default('user');
            $table->enum('status', ['active', 'locked'])->default('active');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['role', 'status'], 'idx_users_role_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
