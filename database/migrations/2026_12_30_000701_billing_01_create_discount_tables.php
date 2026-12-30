<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 折扣规则（矩阵实体 17：目录属性，is_active 编辑表单可写不动作化）
        Schema::create('discount_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('discount_type', 12)->comment('fixed/percent');
            $table->decimal('discount_value', 10, 2);
            // 挂牌基数 / 应收基数（计费口径 §4 双税基）
            $table->string('tax_base', 16)->default('receivable');
            $table->string('scope', 12)->default('global')->comment('global/course/class');
            $table->unsignedInteger('scope_id')->nullable();
            $table->unsignedInteger('max_usage')->default(0)->comment('0=不限');
            $table->unsignedInteger('used_count')->default(0);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['scope', 'scope_id']);
            $table->index(['start_date', 'end_date']);
        });

        // 学员个人优惠（班级专属优先于学员全局）
        Schema::create('student_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_class_id')->nullable()->constrained('course_classes')->nullOnDelete()->comment('空=学员全局');
            $table->string('discount_type', 12)->default('none');
            $table->decimal('discount_value', 10, 2)->default(0);
            $table->string('discount_note', 200)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['student_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_discounts');
        Schema::dropIfExists('discount_rules');
    }
};
