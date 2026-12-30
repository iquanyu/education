<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 班级结课（2026-12-30 拍板）两级适配：
        // 1. course_finish_reports 放开 course_id unique（同课程多班各有班级结课报告），
        //    补 class_id 列（NULL=课程级报告，非空=班级级报告）；
        // 2. course_finish_balances 放开 unique(course_id, student_id)——余额是课程粒度，
        //    班级结课后 re:报名同课程再结课（滚动开班场景）需要新的 pending 行；
        //    「一课一人至多一条 pending」改为应用层保证（upsert pending）。
        Schema::table('course_finish_reports', function (Blueprint $table) {
            $table->foreignId('class_id')->nullable()->after('course_id')->constrained('course_classes')->nullOnDelete();
        });
        Schema::table('course_finish_reports', function (Blueprint $table) {
            $table->dropUnique(['course_id']);
        });
        Schema::table('course_finish_reports', function (Blueprint $table) {
            $table->index(['course_id', 'class_id']);
        });

        Schema::table('course_finish_balances', function (Blueprint $table) {
            $table->dropUnique(['course_id', 'student_id']);
        });
        Schema::table('course_finish_balances', function (Blueprint $table) {
            $table->index(['course_id', 'student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('course_finish_balances', function (Blueprint $table) {
            $table->dropIndex(['course_id', 'student_id', 'status']);
            $table->unique(['course_id', 'student_id']);
        });

        Schema::table('course_finish_reports', function (Blueprint $table) {
            $table->dropIndex(['course_id', 'class_id']);
            $table->unique(['course_id']);
            $table->dropConstrainedForeignId('class_id');
        });
    }
};
