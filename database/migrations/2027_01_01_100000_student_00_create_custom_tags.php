<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 学员自定义标签（老仓 student_tags / student_student_tag 恢复）：
 * 与推导标签（在读/离校等四态）并存——推导标签由系统计算，
 * 自定义标签由门店手工打（VIP/重点/潜力股/老学员等运营分组）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('student_tags')) {
            Schema::create('student_tags', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 32)->unique();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('student_student_tag')) {
            Schema::create('student_student_tag', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('student_id')->constrained()->cascadeOnDelete();
                $table->foreignId('student_tag_id')->constrained('student_tags')->cascadeOnDelete();
                $table->unique(['student_id', 'student_tag_id']);
            });
        }

        // 字典与分配数据由 migrate:legacy / 手工导入（迁移只建结构）
    }

    public function down(): void
    {
        Schema::dropIfExists('student_student_tag');
        Schema::dropIfExists('student_tags');
    }
};
