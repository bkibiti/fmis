<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Baseline: the `users` table as it already existed before the app adopted migrations.
 * Dated before the first real migration so a fresh install gets it first; on the live
 * database it is recorded as already applied and this never runs there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            return;
        }

        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 100);
            $table->string('username', 20)->unique();
            $table->string('position', 100)->nullable();
            $table->string('email')->nullable(false);
            $table->string('mobile', 45)->nullable();
            $table->string('password');
            $table->tinyInteger('status')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
