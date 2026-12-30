/**
 * 学员详情页（pages/Admin/Students/Show.vue）及其区块组件的数据结构。
 * 命名统一加 Student 前缀，避免与 types/models.ts 的通用模型重名。
 */

/** 可报名班级（班级搜索接口返回） */
export interface EnrollableClass {
    id: number;
    name: string;
    time_range: string;
    students_count: number;
    max_students: number;
    course: { id: number; name: string } | null;
    teacher: { id: number; name: string } | null;
}

export interface StudentSchool {
    id: number;
    name: string;
}

export interface StudentCommunity {
    id: number;
    name: string;
}

export interface StudentTagItem {
    id: number;
    name: string;
    color: string;
}

export interface StudentClassItem {
    id: number;
    name: string;
    course: { id: number; name: string } | null;
    teacher: { id: number; name: string } | null;
    classroom: { id: number; name: string } | null;
    time_range: string;
    status: string;
    status_label: string;
    pivot: {
        enrolled_at: string;
        status: string;
    };
}

export interface StudentLogItem {
    id: number;
    action: string;
    description: string;
    user: { id: number; name: string } | null;
    created_at: string;
}

export interface StudentReferrer {
    id: number;
    name: string;
    phone: string | null;
}

export interface StudentCreditLedger {
    id: number;
    type: string;
    type_label: string;
    lessons_delta: number;
    course_id: number | null;
    course_name: string | null;
    class_name: string | null;
    class_date: string | null;
    remark: string | null;
}

export interface StudentCourseCredit {
    course_id: number;
    course_name: string | null;
    lesson_credit: number;
    class_names: string[];
    renew_class_id: number | null;
}

export interface StudentCourseOption {
    id: number;
    name: string;
    lesson_price: number;
}

export interface StudentData {
    id: number;
    name: string;
    gender: string;
    gender_label: string;
    birth_date: string | null;
    phone: string | null;
    school: StudentSchool | null;
    grade: string | null;
    class_name: string | null;
    community: StudentCommunity | null;
    address: string | null;
    parent_name: string | null;
    parent_phone: string | null;
    parent_relation: string | null;
    parent_relation_label: string;
    source: string | null;
    source_label: string;
    referred_by: StudentReferrer | null;
    referrals?: {
        id: number;
        name: string;
        phone: string | null;
        status: string;
        status_label: string;
        created_at: string | null;
    }[];
    referral_count?: number;
    remark: string | null;
    status: string;
    status_label: string;
    tags: StudentTagItem[];
    lesson_credit: number;
    course_credits: StudentCourseCredit[];
    created_at: string;
}

export interface StudentAttendanceItem {
    id: number;
    class_date: string;
    status: string;
    status_label: string;
    class_id: number;
    class_name: string;
    course_name: string;
}

export interface StudentClassTransferItem {
    id: number;
    from_class: string;
    to_class: string;
    from_course: string;
    to_course: string;
    lessons_moved: number;
    effective_on: string;
    note: string | null;
    source_attendance_count: number;
    cancelled_makeups: number;
}

export interface StudentTransferPreview {
    same_course: boolean;
    lessons_to_move: number;
    source_attendance_count: number;
    pending_makeups: number;
    from_class: {
        id: number;
        name: string;
        course_id: number;
        course_name: string;
    };
    to_class: {
        id: number;
        name: string;
        course_id: number;
        course_name: string;
    };
}

export interface StudentMonthlyInstallmentRow {
    id: number;
    installment_no: number;
    installment_count: number;
    amount: number;
    billable_lessons?: number;
    unit_price?: number;
    due_date: string | null;
    status: string;
    status_label: string;
    paid_at: string | null;
    payment_id: number | null;
}

export interface StudentMonthlyPlan {
    course_class_id: number;
    class_name: string | null;
    package_lessons: number;
    total_amount: number;
    unit_price?: number;
    month_count: number;
    plan_opened_at: string | null;
    has_open: boolean;
    installments: StudentMonthlyInstallmentRow[];
}

export interface StudentExamResult {
    id: number;
    exam_name: string;
    exam_date: string;
    score: number;
    total_score: number;
    percentage: number;
    trend: string;
    trend_label: string;
    remark: string | null;
}

export interface StudentExamTrend {
    labels: string[];
    data: number[];
}

export interface StudentExamStats {
    total_exams: number;
    average_score: number;
    max_score: number;
    min_score: number;
    up_count: number;
    down_count: number;
}
