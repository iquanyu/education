<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * directory_01：学校（学员就读学校）+ 小区 + 教室三档案。
 *
 * 老仓差异（优化）：
 * - MySQL enum 列 → string + PHP 枚举
 * - classrooms.facilities text 手动 JSON → json 列
 * - 补 softDeletes 统一回收站约定（老仓 add_soft_deletes_to_tables 后补迁移，新仓直接进建表）
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('district')->nullable();
            $table->string('address')->nullable();
            $table->string('type', 16)->default('primary');
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('name');
            $table->index('district');
        });

        Schema::create('communities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('name');
        });

        Schema::create('classrooms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('building')->nullable()->comment('楼栋');
            $table->integer('floor')->nullable()->comment('楼层');
            $table->unsignedInteger('capacity')->default(0)->comment('容纳人数');
            $table->json('facilities')->nullable()->comment('设施设备');
            $table->text('remark')->nullable();
            $table->string('status', 16)->default('available');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classrooms');
        Schema::dropIfExists('communities');
        Schema::dropIfExists('schools');
    }
};
