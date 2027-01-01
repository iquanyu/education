/**
 * 缴费页（pages/billing/Payments）及其步骤卡片的数据结构。
 * 命名统一加 PaymentCreate 前缀，避免与其他页面的同名模型冲突。
 */

export type PaymentCreateBillingMode =
    | 'full'
    | 'lessons'
    | 'monthly'
    | 'monthly_collect';

export interface PaymentCreateStudent {
    id: number;
    name: string;
    lesson_credit: number;
}

export interface PaymentCreateCourseClass {
    id: number;
    name: string;
    start_time: string | null;
    end_time: string | null;
    course: {
        id: number;
        name: string;
        lesson_price: number;
        total_lessons: number;
    };
}

export interface PaymentCreateQuote {
    billing_mode?: string;
    billable_lessons: number;
    lessons_credited: number;
    original_amount: number;
    list_amount?: number;
    past_attended?: number;
    leave_before?: number;
    unmarked_past?: number;
    future_sched?: number;
    already_covered?: number;
    credit_pos?: number;
}

export interface PaymentCreateDiscount {
    id: number;
    name: string;
    label: string;
    tax_base?: string;
    original_amount: number;
    discount_amount: number;
    final_amount: number;
    /** 学员个人优惠（id 为负，前端专用，不回传 discount_rule_id） */
    is_personal?: boolean;
}

export interface PaymentCreateCourseDefaults {
    courseName: string | null;
    packageLessons: number;
    packageCap: number;
    unitPrice: number;
}

export interface PaymentCreatePickerOption {
    id: number;
    name: string;
}

export interface PaymentCreateOpenInstallment {
    id: number;
    installment_no: number;
    installment_count: number;
    amount: number;
    billable_lessons: number;
    unit_price: number;
    due_date: string | null;
    status: string;
    status_label: string;
}

export interface PaymentCreateMonthlyPreview {
    plan_months: number;
    collectable_months: number;
    billable_lessons: number;
    estimated_amount: number;
    unit_price: number;
}

export interface PaymentCreateFormData {
    billing_mode: PaymentCreateBillingMode;
    student_id: number | null;
    course_class_id: number | null;
    package_lessons: number;
    unit_price: number;
    installment_id: number | null;
    amount: number;
    lessons: number;
    use_lesson_credit: boolean;
    override_amount: boolean;
    final_amount: number | null;
    discount_rule_id: number | null;
    payment_method: string;
    payment_date: string;
    transaction_no: string;
    remark: string;
}

/** 缴费单列表/详情行投影（PaymentQuery） */
export interface PaymentListEntry {
    id: number;
    student: { id: number; name: string };
    course_class: { id: number; name: string };
    package_lessons: number;
    lessons_purchased: number;
    lessons_credited: number;
    unit_price: number;
    original_amount: number;
    discount_amount: number;
    final_amount: number;
    discount_rule: { id: number; name: string } | null;
    payment_method: string;
    payment_method_label: string;
    billing_mode: string;
    billing_mode_label: string;
    transaction_no: string | null;
    payment_date: string;
    status: string;
    status_label: string;
}

export interface PaymentDetail extends PaymentListEntry {
    refunded_amount: number;
    remark: string | null;
    creator: string | null;
    created_at: string;
    course_class: {
        id: number;
        name: string;
        course: { id: number; name: string } | null;
    };
}

export interface PickerOption {
    value: string;
    label: string;
}

export interface PaymentRefundQuote {
    purchased: number;
    credited: number;
    consumed: number;
    refundable_lessons: number;
    unit_price: number;
    effective_unit_price: number;
    refund_amount: number;
    final_amount: number;
}
