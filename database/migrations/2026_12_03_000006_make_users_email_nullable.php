<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Email is optional for users: allow NULL, and turn any empty strings into NULL so
 * the unique index doesn't clash between users with no email.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });

        DB::table('users')->where('email', '')->update(['email' => null]);
    }

    public function down(): void
    {
        // Leave the column nullable: users without an email may exist by now.
    }
};
