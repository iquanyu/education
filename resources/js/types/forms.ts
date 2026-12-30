/**
 * 新增/编辑页共用表单组件的数据结构。
 * 页面用 useForm() 构造同形状对象后，作为 form 传给对应组件。
 */

/** 课程表单（components/Admin/CourseForm.vue） */
export interface CourseFormData {
    name: string;
    description: string;
    course_type: string;
    grade_type: string;
    grade: string;
    total_lessons: number;
    lesson_duration: number;
    lesson_price: number;
    status: string;
    start_date: string;
    end_date: string;
    remark: string;
}

/** 学员表单（components/Admin/StudentForm.vue） */
export interface StudentFormData {
    name: string;
    gender: string;
    birth_date: string;
    phone: string;
    school_id: string;
    grade: string;
    class_name: string;
    community_id: string;
    address: string;
    parent_name: string;
    parent_phone: string;
    parent_relation: string;
    source: string;
    referred_by_student_id: string | number;
    remark: string;
    status: string;
    tags: number[];
}
