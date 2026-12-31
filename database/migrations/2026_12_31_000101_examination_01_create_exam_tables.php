<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 考试（ Examination 域，老仓 exams 表移植；exam_type 四值 + 一日一类型唯一）
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->string('name')->comment('考试名称');
            $table->date('exam_date')->comment('考试日期');
            $table->string('exam_type', 20)->default('other')->comment('monthly 月考 / midterm 期中 / final 期末 / other 其他');
            $table->timestamps();

            $table->unique(['exam_type', 'exam_date'], 'exams_exam_type_exam_date_unique');
            $table->index('exam_date');
        });

        // 考试成绩（每考每生一条；course_class_id 仅培训班录入时记录，信息性字段）
        Schema::create('exam_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_class_id')->nullable()->constrained('course_classes')->nullOnDelete()->comment('培训班班级 ID');
            $table->decimal('score', 5, 2)->comment('成绩');
            $table->decimal('total_score', 5, 2)->default(100)->comment('总分');
            $table->text('remark')->nullable()->comment('备注');
            $table->string('trend', 8)->default('stable')->comment('up 上升 / down 下降 / stable 正常');
            $table->timestamps();

            $table->unique(['exam_id', 'student_id']);
            $table->index(['exam_id', 'score']);
            $table->index(['student_id', 'exam_id']);
        });

        // 作文题（每考每校每年级一条）
        Schema::create('exam_essay_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('grade', 16)->comment('年级（SchoolStage::grades() 词汇表）');
            $table->text('topic')->comment('作文题目');
            $table->timestamps();

            $table->unique(['exam_id', 'school_id', 'grade']);
        });

        // 知识点分类
        Schema::create('exam_skill_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // 知识点（同分类下唯一）
        Schema::create('exam_skill_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_skill_category_id')->constrained('exam_skill_categories')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['exam_skill_category_id', 'name']);
        });

        // 知识点适用年级目录（与考试挂载无关的静态关联）
        Schema::create('exam_skill_item_grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_skill_item_id')->constrained()->cascadeOnDelete();
            $table->string('grade', 16);
            $table->timestamps();

            $table->unique(['exam_skill_item_id', 'grade']);
        });

        // 考试 × 知识点 × 年级挂载（同条目可在同场考试挂多个年级）
        Schema::create('exam_exam_skill_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_skill_item_id')->constrained()->cascadeOnDelete();
            $table->string('grade', 16);
            $table->timestamps();

            $table->unique(['exam_id', 'exam_skill_item_id', 'grade']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_exam_skill_item');
        Schema::dropIfExists('exam_skill_item_grades');
        Schema::dropIfExists('exam_skill_items');
        Schema::dropIfExists('exam_skill_categories');
        Schema::dropIfExists('exam_essay_topics');
        Schema::dropIfExists('exam_results');
        Schema::dropIfExists('exams');
    }
};
