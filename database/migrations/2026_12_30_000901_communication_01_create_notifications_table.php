<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Communication 域：站内通知（老仓 notifications 表移植）。
 *
 * 站内信口径（重构方案 Phase 6）：无短信/微信外发，通知只进本表；
 * notifiable morph 指向触发对象（User/ClassSubstitution/CourseClass…）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('type', 20)->comment('system / payment / class / attendance');
            $table->string('title');
            $table->text('content');
            $table->boolean('is_read')->default(false)->comment('是否已读');
            $table->timestamp('read_at')->nullable()->comment('阅读时间');
            $table->string('link')->nullable()->comment('相关后台链接');
            $table->morphs('notifiable');
            $table->timestamps();

            $table->index(['user_id', 'is_read']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
