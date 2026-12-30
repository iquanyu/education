<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 考勤记录（事实采集；缺席即漏点名，无 absent 状态——矩阵 §6-C 有意设计）
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_class_id')->constrained('course_classes')->cascadeOnDelete();
            $table->date('class_date');
            // present/leave/makeup；makeup 只能经补课流程写入（服务层锁定守卫）
            $table->string('status', 12)->default('present');
            $table->time('check_in_time')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();

            // 幂等写入的基础：同一学员同一班级同一日期至多一条
            $table->unique(['student_id', 'course_class_id', 'class_date']);
            $table->index('class_date');
            $table->index('status');
        });

        // 考勤状态变更历史（from_status 为空 = 首次录入；改签留痕）
        Schema::create('attendance_record_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_class_id')->constrained('course_classes')->cascadeOnDelete();
            $table->date('class_date');
            $table->string('from_status', 12)->nullable();
            $table->string('to_status', 12);
            $table->text('remark')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            // 显式命名：默认生成的索引名超过 MySQL 64 字符标识符上限
            $table->index(['attendance_record_id', 'created_at'], 'att_hist_record_created_idx');
            $table->index(['course_class_id', 'class_date'], 'att_hist_class_date_idx');
        });

        // 补课安排（只能同日跨班；课次只在补入班扣一次）
        Schema::create('makeup_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('original_class_id')->constrained('course_classes')->cascadeOnDelete();
            $table->date('original_date');
            $table->foreignId('makeup_class_id')->constrained('course_classes')->cascadeOnDelete();
            $table->date('makeup_date');
            // pending/completed/cancelled
            $table->string('status', 12)->default('pending');
            $table->timestamps();

            $table->index(['student_id', 'original_class_id', 'original_date']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('makeup_classes');
        Schema::dropIfExists('attendance_record_histories');
        Schema::dropIfExists('attendance_records');
    }
};
