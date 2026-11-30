<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'login_alias')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('login_alias')->nullable()->unique();
            });
        }

        DB::table('users')
            ->where('email', 'admin@gmail.com')
            ->where('role', 'bendahara')
            ->update(['login_alias' => 'bendahara@gmail.com']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'login_alias')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique(['login_alias']);
                $table->dropColumn('login_alias');
            });
        }
    }
};
