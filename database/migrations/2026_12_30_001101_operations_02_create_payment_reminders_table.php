<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operations 域：催费提醒（老仓 payment_reminders 移植）。
 *
 * 新仓站内信口径：channel 只记 clipboard（催缴文案复制给家长），
 * 无邮件外发；remind/extend 双动作 + 承诺还款日留痕。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_class_id')->constrained('course_classes')->cascadeOnDelete();
            $table->string('action', 16)->comment('remind / extend');
            $table->string('channel', 32)->nullable()->comment('clipboard');
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->date('promised_due_date')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['student_id', 'course_class_id', 'sent_at']);
            $table->index(['course_class_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reminders');
    }
};
