<?php

use Jtech\Database\Migration;
use Jtech\Database\Connection;
use Jtech\Database\Schema;
use Jtech\Database\Blueprint;

return new class extends Migration {
    protected ?string $connection = null;

    public function up(Connection $conn): void
    {
        Schema::create('rate_limits', function (Blueprint $table) {
            $table->id();
            $table->string('rate_key', 64)->unique();
            $table->integer('attempts')->default(0);
            $table->bigInteger('reset_at', unsigned: true);
        });
    }

    public function down(Connection $conn): void
    {
        Schema::dropIfExists('rate_limits');
    }
};
