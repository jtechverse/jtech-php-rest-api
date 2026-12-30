<?php

use Jtech\Database\Migration;
use Jtech\Database\Connection;
use Jtech\Database\Schema;
use Jtech\Database\Blueprint;

return new class extends Migration {
    protected ?string $connection = null;

    public function up(Connection $conn): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->string('name');
            $t->string('username')->nullable()->unique();
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role', 20)->default('user');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(Connection $conn): void
    {
        Schema::dropIfExists('users');
    }
};
