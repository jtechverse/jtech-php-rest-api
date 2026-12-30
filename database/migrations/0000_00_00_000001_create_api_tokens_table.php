<?php

use Jtech\Database\Migration;
use Jtech\Database\Connection;
use Jtech\Database\Schema;
use Jtech\Database\Blueprint;

return new class extends Migration {
    protected ?string $connection = null;

    public function up(Connection $conn): void
    {
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('user_id')->foreign('user_id', 'id', 'users')->unique();
            $table->string('token', 300)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(Connection $conn): void
    {
        Schema::dropIfExists('api_tokens');
    }
};
