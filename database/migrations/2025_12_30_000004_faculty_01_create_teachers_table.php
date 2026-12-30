<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * faculty_01：教师档案。
 *
 * 老仓差异（优化）：
 * - MySQL enum → string + PHP 枚举
 * - user_id 出厂即有（老仓后补迁移），unique 一对一
 * - hourly_rate 保留（Phase 3 课时账接线），decimal(8,2)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()
                ->constrained('users')->nullOnDelete()
                ->comment('关联登录账号（可无：仅档案不登录）');
            $table->string('name');
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('title')->nullable()->comment('职称');
            $table->decimal('hourly_rate', 8, 2)->nullable()->comment('课时费（Phase 3 课时账）');
            $table->text('bio')->nullable()->comment('简介');
            $table->string('status', 16)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teachers');
    }
};
