<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 缴费单（矩阵实体 7：status 收敛 pending/paid/refunded，清单 #18；
        // 同一报名允许多笔缴费——不做 unique(student, class)）
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_class_id')->constrained('course_classes')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('package_lessons')->default(0)->comment('目标包课次');
            $table->unsignedInteger('lessons_purchased')->default(0)->comment('本次实际购买课次');
            $table->unsignedInteger('lessons_credited')->default(0)->comment('余额抵扣课次');
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->decimal('original_amount', 10, 2)->default(0)->comment('折前应收');
            $table->foreignId('discount_rule_id')->nullable()->constrained('discount_rules')->nullOnDelete();
            $table->string('discount_type', 12)->default('none');
            $table->decimal('discount_value', 10, 2)->default(0);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->decimal('final_amount', 10, 2)->default(0)->comment('实收');
            $table->decimal('refunded_amount', 10, 2)->nullable()->comment('已退金额');
            // cash/wechat/alipay/bank/carry（carry=课次结转，非现金实收）
            $table->string('payment_method', 12);
            $table->string('transaction_no', 64)->nullable()->unique()->comment('三方流水号（对账匹配键）');
            $table->date('payment_date');
            $table->date('due_date')->nullable();
            // pending/paid/refunded（逾期语义由分期承载）
            $table->string('status', 12)->default('pending')->index();
            // full/lessons/monthly（落库不可变）
            $table->string('billing_mode', 12)->default('full');
            $table->text('remark')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'course_class_id']);
            $table->index('payment_date');
        });

        // 月缴分期（上一个月收一个月；唯一月结算法 = quoteMonth）
        Schema::create('payment_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_class_id')->constrained('course_classes')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete()->comment('实收后回链');
            $table->unsignedTinyInteger('installment_no')->comment('第几月');
            $table->unsignedTinyInteger('installment_count')->comment('共几月');
            $table->unsignedInteger('package_lessons')->default(0);
            $table->unsignedInteger('lessons_credited')->default(0)->comment('本月经结算到课节数');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('amount', 10, 2)->default(0)->comment('本期应收');
            $table->decimal('total_amount', 10, 2)->default(0)->comment('计划已收累计');
            $table->date('due_date')->comment('对应自然月月末');
            // pending/paid/overdue/cancelled（新仓修正拼写，清单 #14）
            $table->string('status', 12)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('plan_opened_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'course_class_id', 'installment_no'], 'installment_student_class_no_uniq');
            $table->index(['status', 'due_date']);
        });

        // 退费凭证（payment_id 可空——结课余额退款无源缴费单，Phase 7）
        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no', 32)->unique();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_type', 32)->default('payment');
            $table->foreignId('course_finish_balance_id')->nullable();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_class_id')->constrained('course_classes')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->unsignedInteger('refundable_lessons')->default(0);
            $table->unsignedInteger('consumed_lessons')->default(0);
            $table->string('refund_method', 12);
            $table->date('refund_date');
            $table->boolean('remove_from_class')->default(false);
            $table->text('remark')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'refund_date']);
            $table->index('payment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payment_installments');
        Schema::dropIfExists('payments');
    }
};
