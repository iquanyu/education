<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * access_02：角色列（老仓 add_role_to_users 迁移的域前缀版）。
 *
 * 老仓 MySQL enum 列改为 string + PHP 枚举（优化点：枚举演进不锁死库结构）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->nullable()->after('password');
            $table->string('phone', 20)->nullable()->after('role');
            $table->unique(['phone']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'phone']);
        });
    }
};
