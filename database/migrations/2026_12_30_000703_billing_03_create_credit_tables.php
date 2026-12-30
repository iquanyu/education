<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 课次余额账本（学员×课程一行；余额 ≡ 流水汇总，复式不变量的投影侧）
        Schema::create('student_course_credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            // 可负：负数 = 欠课（已上课未缴费）
            $table->integer('lesson_credit')->default(0);
            $table->timestamps();

            $table->unique(['student_id', 'course_id']);
        });

        // 课次流水（事实侧；一切变动必经 CreditLedgerService::applyDelta）
        Schema::create('student_credit_ledgers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_class_id')->nullable()->constrained('course_classes')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('attendance_id')->nullable()->constrained('attendance_records')->nullOnDelete();
            // opening/purchase/consume/adjust/carry/refund/expire
            $table->string('type', 12);
            // 可负：消耗/退费/冲正/过期为负
            $table->integer('lessons_delta');
            $table->text('remark')->nullable();
            $table->date('expires_at')->nullable()->comment('有效期（credit_validity_months）');
            // 自引用：冲正指向原 opening / 过期指向来源 lot
            $table->foreignId('source_ledger_id')->nullable()->constrained('student_credit_ledgers')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // 一条考勤同类型流水唯一（防重复扣次的库级防线）
            $table->unique(['attendance_id', 'type']);
            $table->index(['student_id', 'created_at']);
            $table->index(['expires_at', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_credit_ledgers');
        Schema::dropIfExists('student_course_credits');
    }
};
