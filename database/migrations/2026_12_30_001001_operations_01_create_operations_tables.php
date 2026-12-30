<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operations 域：操作日志 + 系统参数（老仓两表移植）。
 */
return new class extends Migration
{
    public function up(): void
    {
        // 操作日志（审计：模块/动作/描述 + 模型指向 + 新旧值 JSON 脱敏快照）
        Schema::create('operation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('module', 32)->comment('模块名称');
            $table->string('action', 32)->comment('操作类型');
            $table->string('description')->comment('操作描述');
            $table->string('model_type')->nullable()->comment('模型类型');
            $table->unsignedBigInteger('model_id')->nullable()->comment('模型 ID');
            $table->json('old_values')->nullable()->comment('旧值（脱敏）');
            $table->json('new_values')->nullable()->comment('新值（脱敏）');
            $table->string('ip_address', 45)->nullable()->comment('IP 地址');
            $table->string('user_agent')->nullable()->comment('用户代理');
            $table->timestamps();

            $table->index(['module', 'action']);
            $table->index(['model_type', 'model_id']);
            $table->index('created_at');
        });

        // 系统参数（key-value 库覆盖 config 默认值）
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('operation_logs');
    }
};
