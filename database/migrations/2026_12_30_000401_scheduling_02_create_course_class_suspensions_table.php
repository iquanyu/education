<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 班级停课区间（矩阵 §4 新增资产；事实表，status=inactive 是派生缓存）
        // 唯一写入口：SuspendClass/ResumeClass 动作（矩阵 §6-F）
        Schema::create('course_class_suspensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_class_id')->constrained('course_classes')->restrictOnDelete();
            // [started_on, ended_on] 闭区间；ended_on = 复课日前一天，null = 停课中
            $table->date('started_on');
            $table->date('ended_on')->nullable();
            $table->string('reason', 200)->nullable()->comment('停课原因');
            $table->foreignId('suspended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resumed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // 开放区间查询：某班级当前是否停课 / 某日期是否落在停课区间内
            $table->index(['course_class_id', 'ended_on']);
            $table->index(['started_on', 'ended_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_class_suspensions');
    }
};
