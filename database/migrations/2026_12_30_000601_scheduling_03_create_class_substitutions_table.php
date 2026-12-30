<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 代课（矩阵 §2.5：Scheduling 域；按 (class, date) 覆盖更新，不改考勤表与班级 teacher_id）
        Schema::create('class_substitutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_class_id')->constrained('course_classes')->cascadeOnDelete();
            $table->date('class_date');
            $table->foreignId('original_teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('substitute_teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            // 同班同一天只有一条代课（重复提交覆盖更新）
            $table->unique(['course_class_id', 'class_date']);
            $table->index('substitute_teacher_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_substitutions');
    }
};
