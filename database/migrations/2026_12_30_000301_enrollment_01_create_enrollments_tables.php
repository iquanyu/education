<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 报名表（老仓 course_class_student 改名，矩阵 §4）
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_class_id')->constrained('course_classes')->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // active/finished/dropped；学员×课程至多一条 active 由服务层
            // 断言守卫（拍板 #1，MySQL 无部分索引无法库级约束）
            $table->string('status', 16)->default('active')->index();
            // trial/pending_payment/paid/overdue（口径保留，计费 Phase 4 接线）
            $table->string('payment_status', 32)->default('pending_payment');
            $table->date('trial_at')->nullable()->comment('试听发生日');
            $table->string('trial_source', 32)->nullable()->comment('试听来源');
            $table->date('enrolled_at')->nullable()->comment('报名日期');
            $table->date('confirmed_at')->nullable()->comment('确认报名日期');
            $table->date('due_date')->nullable()->comment('缴费截止日期');
            $table->date('dropped_at')->nullable()->comment('退班日期（留痕）');
            $table->string('drop_reason', 200)->nullable()->comment('退班原因（留痕）');
            $table->text('remark')->nullable();
            $table->timestamps();

            // 同一班级同一学员只允许一条报名记录（含历史）
            $table->unique(['course_class_id', 'student_id']);
            $table->index(['student_id', 'course_id', 'status']);
        });

        // 转班记录（Phase 2 只挪报名关系；跨课程余额迁移 Phase 4 接线）
        Schema::create('class_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_class_id')->constrained('course_classes')->restrictOnDelete();
            $table->foreignId('to_class_id')->constrained('course_classes')->restrictOnDelete();
            $table->foreignId('from_course_id')->constrained('courses')->restrictOnDelete();
            $table->foreignId('to_course_id')->constrained('courses')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->date('effective_on');
            $table->timestamps();

            $table->index(['student_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_transfers');
        Schema::dropIfExists('enrollments');
    }
};
