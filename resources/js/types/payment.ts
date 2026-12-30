import type { PaymentCreateBillingMode } from "./billing";

/**
 * 新建缴费页（pages/Admin/Payments/Create.vue）及其步骤卡片的数据结构。
 * 命名统一加 PaymentCreate 前缀，避免与其他页面的同名模型冲突。
 */

export interface PaymentCreateStudent {
    id: number;
    name: string;
    parent_name?: string | null;
    lesson_credit: number;
}

export interface PaymentCreateCourseClass {
    id: number;
    name: string;
    start_time?: string | null;
    end_time?: string | null;
    start_date?: string | null;
    end_date?: string | null;
    schedule_label?: string | null;
    course: {
        id: number;
        name: string;
        total_price: string | number;
        lesson_price: string | number;
        total_lessons: number;
    };
}

export interface PaymentCreateQuote {
    billable_lessons: number;
    lessons_credited: number;
    original_amount: number;
    list_amount?: number;
    past_attended?: number;
    leave_before?: number;
    unmarked_past?: number;
    future_sched?: number;
    already_covered?: number;
    opening_lessons?: number;
    credit_pos?: number;
    suggested_package_lessons?: number;
}

export interface PaymentCreateDiscount {
    id: number;
    name: string;
    type: string;
    value: number;
    label: string;
    tax_base?: string;
    original_amount: number;
    discount_amount: number;
    final_amount: number;
}

export interface PaymentCreatePackageQuoteMeta {
    package_lessons: number;
    package_cap: number;
    skipped_before_enroll: number;
    remaining_from_enroll: number;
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

export interface PaymentCreateCourseDefaults {
    courseName: string | null;
    packageLessons: number;
    packageCap: number;
    unitPrice: number;
}

export interface PaymentCreateFormData {
    billing_mode: PaymentCreateBillingMode;
    student_id: number | null;
    course_class_id: number | null;
    package_lessons: number;
    unit_price: number;
    installment_id: number | null;
    course_finish: boolean;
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
