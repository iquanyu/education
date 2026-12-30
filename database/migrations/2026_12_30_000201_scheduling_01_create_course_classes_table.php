<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scheduling 域：班级表。
 *
 * 优化点（老仓→新仓）：
 * - 排课统一为 class_dates json（老仓 date_range + pattern 双轨生成，读侧展开复杂）；
 * - status 三值 active/inactive/finished（矩阵实体 3：inactive=停课区间派生缓存，
 *   停课/复课动作唯一写入口，Phase 2 落地动作）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100)->comment('班级名称，如 1班');
            $table->foreignId('classroom_id')->nullable()->constrained()->nullOnDelete();
            $table->time('start_time')->comment('上课开始时间');
            $table->time('end_time')->comment('上课结束时间');
            $table->unsignedInteger('max_students')->default(0)->comment('最大学员数，0=不限');
            $table->json('class_dates')->comment('上课日期列表（统一具体日期）');
            $table->json('excluded_dates')->nullable()->comment('历史排除日期（改期留痕）');
            $table->string('status', 16)->default('active')->comment('active/inactive/finished');
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['course_id', 'status']);
            $table->index('classroom_id');
            $table->index('teacher_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_classes');
    }
};
