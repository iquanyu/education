export interface Student {
    id: number;
    name: string;
    gender: string;
    gender_label: string;
    birth_date: string | null;
    phone: string;
    school: School | null;
    grade: string | null;
    class_name: string | null;
    community: Community | null;
    address: string | null;
    parent_name: string | null;
    parent_phone: string | null;
    parent_relation: string | null;
    parent_relation_label: string;
    source: string | null;
    source_label: string;
    remark: string | null;
    status: string;
    status_label: string;
    tags: Tag[];
    created_at: string;
}

export interface School {
    id: number;
    name: string;
    type?: string;
}

export interface Community {
    id: number;
    name: string;
    address?: string | null;
}

export interface Tag {
    id: number;
    name: string;
    color: string;
}

export interface CourseClass {
    id: number;
    name: string;
    course: Course | null;
    teacher: { id: number; name: string } | null;
    classroom: Classroom | null;
    time_range: string;
    status: string;
    status_label: string;
    pivot?: {
        enrolled_at: string;
        status: string;
    };
}

export interface Course {
    id: number;
    name: string;
    course_type: string | null;
    start_date: string | null;
    end_date: string | null;
}

export interface Classroom {
    id: number;
    name: string;
}

export interface ExamResult {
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

export interface TrendData {
    labels: string[];
    data: number[];
}

export interface ExamStats {
    total_exams: number;
    average_score: number;
    max_score: number;
    min_score: number;
    up_count: number;
    down_count: number;
}

export interface LogItem {
    id: number;
    action: string;
    description: string;
    user: { id: number; name: string } | null;
    created_at: string;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface Classmate {
    id: number;
    name: string;
    gender: string;
    gender_label: string;
    phone: string;
}

export interface Payment {
    id: number;
    student_id: number;
    amount: number;
    status: string;
    status_label: string;
    due_date: string;
    paid_at: string | null;
    remark: string | null;
    created_at: string;
}

export interface Teacher {
    id: number;
    name: string;
    phone: string;
    email: string | null;
    status: string;
    status_label: string;
}

export interface Notification {
    id: number;
    title: string;
    content: string;
    type: string;
    read_at: string | null;
    created_at: string;
}

export interface OperationLog {
    id: number;
    user_id: number;
    action: string;
    model_type: string;
    model_id: number;
    description: string;
    created_at: string;
}
