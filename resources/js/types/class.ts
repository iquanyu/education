/**
 * 班级详情页（pages/Admin/Classes/Show.vue）及其区块组件的数据结构。
 * 命名统一加 Class 前缀，避免与 types/models.ts 的通用模型重名。
 */

export interface ClassCourse {
    id: number;
    name: string;
    status: string;
}

export interface ClassClassroom {
    id: number;
    name: string;
}

export interface ClassStudent {
    id: number;
    name: string;
    phone: string | null;
    lesson_credit: number;
    has_open_monthly?: boolean;
    payment_status_display?: string;
    settlement: {
        billable_lessons: number;
        lessons_credited: number;
        original_amount: number;
    };
    prepaid_leave?: {
        leave_after_payment: number;
        positive_balance: number;
        carry_lessons: number;
        cash_lessons: number;
        noncash_lessons: number;
        refundable_lessons: number;
        refund_amount: number;
        effective_unit_price: number;
        payment_id: number | null;
    };
    pivot: {
        enrolled_at: string | null;
        status: string;
        payment_status: string;
        confirmed_at: string | null;
    };
}

export interface ClassAvailableStudent {
    id: number;
    name: string;
    phone: string | null;
    school: { name: string } | null;
    grade: string | null;
    class_name: string | null;
}

export interface ClassData {
    id: number;
    name: string;
    course: ClassCourse;
    teacher: { id: number; name: string } | null;
    classroom: ClassClassroom | null;
    start_time: string;
    end_time: string;
    time_range: string;
    max_students: number;
    schedule_type: string;
    schedule_type_label: string;
    start_date: string | null;
    end_date: string | null;
    class_pattern: string | null;
    class_dates: string[] | null;
    excluded_dates: string[] | null;
    formatted_class_dates: string;
    class_dates_count: number;
    status: string;
    status_label: string;
    remark: string | null;
    students: ClassStudent[];
}

export interface ClassAttendanceData {
    dates: string[];
    records: Record<
        number,
        Record<
            string,
            {
                status: string | null;
                status_label: string | null;
                not_enrolled?: boolean;
                makeup_hint?: string | null;
            } | null
        >
    >;
}

export interface ClassPaymentHistory {
    id: number;
    student_id: number;
    student_name: string;
    payment_date: string | null;
    billing_label: string;
    final_amount: number;
    status: string;
    status_label: string;
}

export interface ClassInstallmentHistory {
    id: number;
    student_id: number;
    student_name: string;
    month: string | null;
    amount: number;
    status: string;
    status_label: string;
    payment_id: number | null;
}

export interface ClassMakeupHistory {
    id: number;
    student_id: number;
    student_name: string;
    original_class_id: number;
    original_class_name: string;
    original_date: string | null;
    makeup_class_id: number;
    makeup_class_name: string;
    makeup_date: string | null;
    status: string;
    status_label: string;
}

export interface ClassHistorySummary {
    payment_count: number;
    final_total: number;
    refunded_total: number;
    installment_count: number;
    unpaid_installments: number;
    unpaid_amount: number;
    unpaid_students: string[];
}

export interface ClassHistory {
    summary: ClassHistorySummary;
    payments: ClassPaymentHistory[];
    installments: ClassInstallmentHistory[];
    makeups: ClassMakeupHistory[];
}
