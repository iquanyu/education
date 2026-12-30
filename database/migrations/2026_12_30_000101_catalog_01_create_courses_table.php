<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalog 域：课程表（矩阵 #16：status 只剩 active/finished，is_enrollable 目录开关）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->string('course_type', 16)->default('spring_autumn')->comment('spring_autumn 春秋 / winter_summer 寒暑');
            $table->string('grade_type', 16)->default('general')->comment('specific 绑定年级 / general 通用');
            $table->string('grade', 32)->nullable()->comment('绑定年级（grade_type=specific 时必填）');
            $table->unsignedSmallInteger('total_lessons')->default(35);
            $table->unsignedSmallInteger('lesson_duration')->default(90)->comment('单节时长（分钟）');
            $table->decimal('lesson_price', 10, 2)->default(40)->comment('单节费用');
            $table->decimal('total_price', 10, 2)->nullable()->comment('课程总价（可手填覆盖计算值）');
            $table->string('status', 16)->default('active')->comment('active / finished（生命周期；inactive 拆为 is_enrollable，矩阵 #16）');
            $table->boolean('is_enrollable')->default(true)->comment('目录开关：false=停止招生，已有班级照常上课');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'is_enrollable']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
