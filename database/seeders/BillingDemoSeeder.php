<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * 计费演示数据（生产镜像：21 笔缴费——整缴/课次/月缴/结转四轨道、
 * 3 条公共优惠 + 3 条学员专属优惠、9 期月缴计划、477 条课次流水、
 * 20 条课次余额含正负欠费）。
 *
 * 复式不变量由生产数据自带：sum(ledgers.lessons_delta) ≡ lesson_credit。
 */
class BillingDemoSeeder extends Seeder
{
    use LoadsProductionData;

    public function run(): void
    {
        if ($this->alreadySeeded('payments')) {
            return;
        }

        $this->insertRows('discount_rules', $this->production('discount_rules'));
        $this->insertRows('student_discounts', $this->production('student_discounts'));
        $this->insertRows('payments', $this->production('payments'));
        $this->insertRows('payment_installments', $this->production('payment_installments'));
        $this->insertRows('student_credit_ledgers', $this->production('student_credit_ledgers'));
        $this->insertRows('student_course_credits', $this->production('student_course_credits'));
    }
}
