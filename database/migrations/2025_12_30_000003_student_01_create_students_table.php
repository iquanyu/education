<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * student_01：学员档案（无 status 字段——四标签推导，2026-12-25 拍板 #15）。
 *
 * 老仓差异（优化）：
 * - 删除 status 三值混合字段（老仓全部「档案与报名不一致」bug 的病根）
 * - MySQL enum → string + PHP 枚举
 * - avatar 迁移时补（Phase 8 ETL 决定是否保留）
 * - 学员 × 课程唯一 active 报名的 enrollments 表 Phase 2 落地（铁律 3 消灭旁路写）
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('gender', 8)->default('male');
            $table->date('birth_date')->nullable();

            $table->foreignId('school_id')->nullable()->constrained('schools')->nullOnDelete();
            $table->string('grade', 16)->nullable()->comment('年级（中文，SchoolStage::grades() 词汇表）');
            $table->string('class_name', 32)->nullable()->comment('就读班级（如 3 班）');

            $table->foreignId('community_id')->nullable()->constrained('communities')->nullOnDelete();
            $table->string('address')->nullable();

            $table->string('parent_name')->nullable();
            $table->string('parent_phone', 20)->nullable();
            $table->string('parent_relation', 8)->default('mother');

            $table->string('source', 16)->default('other');
            $table->foreignId('referred_by_student_id')->nullable()
                ->comment('推荐人（转介绍来源学员）');
            $table->text('remark')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['school_id', 'grade', 'class_name']);
            $table->index('community_id');
            $table->index('parent_phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
