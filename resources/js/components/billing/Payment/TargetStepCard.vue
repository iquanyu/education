<script setup lang="ts">
import { computed, ref } from 'vue';
import { usePaymentForm } from '@/components/billing/paymentForm';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    PaymentCreateCourseClass,
    PaymentCreateCourseDefaults,
    PaymentCreateOpenInstallment,
    PaymentCreatePickerOption,
    PaymentCreateStudent,
} from '@/types';

const props = defineProps<{
    student: PaymentCreateStudent | null;
    courseClass: PaymentCreateCourseClass | null;
    students: PaymentCreatePickerOption[];
    courseClasses: PaymentCreatePickerOption[];
    lessonCredit: number;
    courseDefaults: PaymentCreateCourseDefaults;
    hasOpenMonthly: boolean;
    openMonthlyInstallments: PaymentCreateOpenInstallment[];
    isMonthly: boolean;
    isMonthlyCollect: boolean;
    isLessons: boolean;
    installmentError: string | undefined;
    canGoStep2: boolean;
}>();

const emit = defineEmits<{
    (e: 'changeBillingMode', value: string): void;
    (e: 'reload', selection: { studentId: string; classId: string }): void;
    (e: 'applyInstallment', installmentId: number): void;
    (e: 'syncAmount'): void;
    (e: 'applyDefaults'): void;
    (e: 'next'): void;
}>();

const form = usePaymentForm();

const studentSearch = ref('');
const classSearch = ref('');
const selectedStudentId = ref(props.student ? String(props.student.id) : '');
const selectedClassId = ref(
    props.courseClass ? String(props.courseClass.id) : '',
);

const filteredStudents = computed(() => {
    const keyword = studentSearch.value.trim().toLowerCase();

    if (!keyword) {
        return props.students;
    }

    return props.students.filter((student) =>
        student.name.toLowerCase().includes(keyword),
    );
});

const filteredCourseClasses = computed(() => {
    const keyword = classSearch.value.trim().toLowerCase();

    if (!keyword) {
        return props.courseClasses;
    }

    return props.courseClasses.filter((courseClass) =>
        courseClass.name.toLowerCase().includes(keyword),
    );
});
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>对象与方式</CardTitle>
        </CardHeader>
        <CardContent class="space-y-4">
            <div class="space-y-2">
                <Label>缴费方式</Label>
                <Select
                    :model-value="form.billing_mode"
                    :disabled="hasOpenMonthly"
                    @update:model-value="
                        (value) => emit('changeBillingMode', String(value))
                    "
                >
                    <SelectTrigger>
                        <SelectValue placeholder="选择缴费方式" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem v-if="!hasOpenMonthly" value="full"
                            >一次缴清</SelectItem
                        >
                        <SelectItem v-if="!hasOpenMonthly" value="lessons"
                            >购买课次</SelectItem
                        >
                        <SelectItem v-if="!hasOpenMonthly" value="monthly"
                            >开通月缴</SelectItem
                        >
                        <SelectItem
                            v-if="hasOpenMonthly"
                            value="monthly_collect"
                            >月缴收款</SelectItem
                        >
                    </SelectContent>
                </Select>
            </div>

            <div class="space-y-2">
                <Label>学员</Label>
                <Input
                    v-if="student"
                    :model-value="`${student.name}（本课 ${lessonCredit} 课次）`"
                    disabled
                    class="disabled:cursor-not-allowed disabled:opacity-100"
                />
                <template v-else>
                    <Input
                        v-model="studentSearch"
                        placeholder="搜索学员姓名..."
                    />
                    <Select
                        :model-value="selectedStudentId"
                        @update:model-value="
                            (value) => {
                                selectedStudentId = String(value ?? '');
                                emit('reload', {
                                    studentId: selectedStudentId,
                                    classId: selectedClassId,
                                });
                            }
                        "
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="选择学员" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in filteredStudents"
                                :key="option.id"
                                :value="String(option.id)"
                            >
                                {{ option.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </template>
                <p
                    v-if="form.errors.student_id"
                    class="text-xs text-destructive"
                >
                    {{ form.errors.student_id }}
                </p>
            </div>

            <div class="space-y-2">
                <Label>班级</Label>
                <Input
                    v-if="courseClass"
                    :model-value="`${courseClass.course.name} - ${courseClass.name}`"
                    disabled
                    class="disabled:cursor-not-allowed disabled:opacity-100"
                />
                <template v-else>
                    <Input
                        v-model="classSearch"
                        placeholder="搜索班级或课程..."
                    />
                    <Select
                        :model-value="selectedClassId"
                        @update:model-value="
                            (value) => {
                                selectedClassId = String(value ?? '');
                                emit('reload', {
                                    studentId: selectedStudentId,
                                    classId: selectedClassId,
                                });
                            }
                        "
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="选择班级" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in filteredCourseClasses"
                                :key="option.id"
                                :value="String(option.id)"
                            >
                                {{ option.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </template>
                <p
                    v-if="form.errors.course_class_id"
                    class="text-xs text-destructive"
                >
                    {{ form.errors.course_class_id }}
                </p>
            </div>

            <template v-if="isMonthlyCollect">
                <div class="space-y-2">
                    <Label>收取月份</Label>
                    <Select
                        :model-value="
                            form.installment_id
                                ? String(form.installment_id)
                                : ''
                        "
                        @update:model-value="
                            (value) => emit('applyInstallment', Number(value))
                        "
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="选择待付月份" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="row in openMonthlyInstallments"
                                :key="row.id"
                                :value="String(row.id)"
                            >
                                第 {{ row.installment_no }}/{{
                                    row.installment_count
                                }}
                                月 · 到期
                                {{ row.due_date || '-' }} · 到课
                                {{ row.billable_lessons }} 节 · ¥{{
                                    row.amount
                                }}
                                ·
                                {{ row.status_label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p v-if="installmentError" class="text-xs text-destructive">
                        {{ installmentError }}
                    </p>
                    <p
                        v-if="form.errors.installment_id"
                        class="text-xs text-destructive"
                    >
                        {{ form.errors.installment_id }}
                    </p>
                    <p
                        v-if="openMonthlyInstallments.length === 0"
                        class="text-xs text-amber-700 dark:text-amber-300"
                    >
                        暂无已过完的待付月份。
                    </p>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-2">
                        <Label>入账课次</Label>
                        <Input
                            v-model.number="form.lessons"
                            type="number"
                            min="0"
                            @change="emit('syncAmount')"
                        />
                        <p
                            v-if="form.errors.lessons"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.lessons }}
                        </p>
                    </div>
                    <div class="space-y-2">
                        <Label>实收金额（元）</Label>
                        <Input
                            v-model.number="form.amount"
                            type="number"
                            min="0"
                            step="0.01"
                        />
                        <p
                            v-if="form.errors.amount"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.amount }}
                        </p>
                    </div>
                </div>
            </template>

            <div v-if="!isMonthly && !isMonthlyCollect" class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <Label>{{
                        isLessons
                            ? `购买课次（¥${courseDefaults.unitPrice.toFixed(2)}/节）`
                            : `本期缴费课次（¥${courseDefaults.unitPrice.toFixed(2)}/节 · 上限 ${courseDefaults.packageCap || '—'}）`
                    }}</Label>
                    <button
                        v-if="!isLessons && courseDefaults.courseName"
                        type="button"
                        class="text-xs text-primary hover:underline"
                        @click="emit('applyDefaults')"
                    >
                        填入建议（{{ courseDefaults.packageLessons }}）
                    </button>
                </div>
                <Input
                    v-model.number="form.package_lessons"
                    type="number"
                    min="1"
                    required
                />
                <p
                    v-if="!courseDefaults.courseName"
                    class="text-xs text-amber-700 dark:text-amber-300"
                >
                    请先选择班级
                </p>
                <p
                    v-if="form.errors.package_lessons"
                    class="text-xs text-destructive"
                >
                    {{ form.errors.package_lessons }}
                </p>
            </div>

            <div class="flex justify-end pt-2">
                <Button
                    type="button"
                    :disabled="!canGoStep2"
                    @click="emit('next')"
                >
                    下一步
                </Button>
            </div>
        </CardContent>
    </Card>
</template>
