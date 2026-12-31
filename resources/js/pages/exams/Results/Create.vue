<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, FileText, Save, Users } from '@lucide/vue';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import type { RosterFilters } from '@/components/exams/RosterPicker.vue';
import RosterPicker from '@/components/exams/RosterPicker.vue';
import type {
    ResultRow,
    RosterStudent,
} from '@/components/exams/ResultRows.vue';
import ResultRows from '@/components/exams/ResultRows.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { isExamResultDraftDirty } from '@/lib/examResultEntry';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    exam: {
        id: number;
        name: string;
        display_name: string;
        half_year_label: string | null;
        exam_date: string;
        exam_type: string;
        exam_type_label: string;
    };
    trainingClasses: {
        id: number;
        name: string;
        course_name?: string | null;
    }[];
    schoolClasses: {
        school_id: number;
        school_name: string | null;
        grade: string;
        label: string;
        student_count: number;
    }[];
    students: RosterStudent[];
    className: string;
    selectedEssayTopic: string | null;
    filters: RosterFilters;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '考试管理', href: '/admin/exams' },
            { title: '录入成绩', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const inputType = ref<'training' | 'school'>(props.filters.type);
const selectedClassId = ref<string>(props.filters.class_id || '');
const selectedGrade = ref<string>(props.filters.grade || '');
const selectedSchoolId = ref<string>(props.filters.school_id || '');
const defaultTotalScore = ref<number>(100);

const form = useForm({
    course_class_id: '' as string,
    continue: false,
    results: [] as ResultRow[],
});

if (props.students.length > 0) {
    form.course_class_id = props.filters.class_id || '';
    form.results = props.students.map((student) => ({
        student_id: student.id,
        score: student.existing_score ?? ('' as const),
        total_score: student.existing_total_score ?? defaultTotalScore.value,
        remark: student.existing_remark ?? '',
    }));
}

const filledCount = computed(
    () => form.results.filter((r) => r.score !== '' && r.score !== null).length,
);

const progressPercentage = computed(() => {
    if (props.students.length === 0) {
        return 0;
    }

    return Math.round((filledCount.value / props.students.length) * 100);
});

const hasRosterSelection = computed(() => {
    if (inputType.value === 'training') {
        return selectedClassId.value !== '';
    }

    return selectedSchoolId.value !== '' && selectedGrade.value !== '';
});

const formErrorMessages = computed(() =>
    Object.values(form.errors).filter(
        (message): message is string =>
            typeof message === 'string' && message !== '',
    ),
);

const rosterFilterKey = computed(() =>
    [
        props.filters.type,
        props.filters.class_id ?? '',
        props.filters.school_id ?? '',
        props.filters.grade ?? '',
    ].join('|'),
);

/** 相对服务端已存成绩的脏检查；仅展示已录入分不算未保存。 */
const hasUnsavedScores = computed(() =>
    isExamResultDraftDirty(
        form.results,
        props.students,
        defaultTotalScore.value,
    ),
);

let lastRosterFilterKey = rosterFilterKey.value;

const showLeaveDialog = ref(false);
const pendingLeaveAction = ref<null | (() => void)>(null);
let suppressLeaveGuards = false;

const navigateWithFilters = (filters: RosterFilters): void => {
    const params: Record<string, string> = { type: filters.type };

    if (filters.type === 'training' && filters.class_id) {
        params.class_id = filters.class_id;
    }

    if (filters.type === 'school') {
        if (filters.school_id) {
            params.school_id = filters.school_id;
        }

        if (filters.school_id && filters.grade) {
            params.grade = filters.grade;
        }
    }

    router.get(`/admin/exams/${props.exam.id}/results/create`, params, {
        preserveState: true,
        preserveScroll: true,
        only: [
            'students',
            'className',
            'filters',
            'selectedEssayTopic',
            'schoolClasses',
        ],
    });
};

const onRosterUpdate = (filters: RosterFilters): void => {
    const action = (): void => {
        inputType.value = filters.type;

        if (filters.type === 'training') {
            selectedClassId.value = filters.class_id ?? '';
        } else {
            if (filters.school_id !== undefined) {
                selectedSchoolId.value = filters.school_id ?? '';
            }

            if (filters.grade !== undefined) {
                selectedGrade.value = filters.grade ?? '';
            }
        }

        navigateWithFilters(filters);
    };

    requestLeaveIfDirty(action);
};

const requestLeaveIfDirty = (action: () => void, revert?: () => void): void => {
    if (suppressLeaveGuards || !hasUnsavedScores.value) {
        action();

        return;
    }

    revert?.();
    pendingLeaveAction.value = action;
    showLeaveDialog.value = true;
};

const confirmLeave = () => {
    const action = pendingLeaveAction.value;
    pendingLeaveAction.value = null;
    showLeaveDialog.value = false;
    suppressLeaveGuards = true;
    action?.();
    void nextTick(() => {
        suppressLeaveGuards = false;
    });
};

const cancelLeave = () => {
    pendingLeaveAction.value = null;
    showLeaveDialog.value = false;
};

// 校验回跳后保持本地选择与服务端筛选对齐
watch(
    () =>
        [
            props.filters.type,
            props.filters.class_id,
            props.filters.grade,
            props.filters.school_id,
        ] as const,
    ([type, classId, grade, schoolId]) => {
        suppressLeaveGuards = true;
        inputType.value = type;
        selectedClassId.value = classId || '';
        selectedGrade.value = grade || '';
        selectedSchoolId.value = schoolId || '';
        void nextTick(() => {
            suppressLeaveGuards = false;
        });
    },
);

const onBeforeUnload = (event: BeforeUnloadEvent) => {
    if (!hasUnsavedScores.value || form.processing) {
        return;
    }

    event.preventDefault();
    event.returnValue = '';
};

onMounted(() => {
    window.addEventListener('beforeunload', onBeforeUnload);
});

onUnmounted(() => {
    window.removeEventListener('beforeunload', onBeforeUnload);
});

watch(
    () => props.students,
    (newStudents, oldStudents) => {
        form.course_class_id = props.filters.class_id || '';

        const filterKey = rosterFilterKey.value;
        // 校验回跳：同一筛选下花名册引用变了才保留已填；换班/换校必须按服务端重载。
        const sameRoster =
            filterKey === lastRosterFilterKey &&
            Array.isArray(oldStudents) &&
            newStudents.length === oldStudents.length &&
            newStudents.every(
                (student, index) => student.id === oldStudents[index]?.id,
            );

        if (
            sameRoster &&
            (hasUnsavedScores.value || Object.keys(form.errors).length > 0)
        ) {
            return;
        }

        lastRosterFilterKey = filterKey;
        form.results = newStudents.map((student) => ({
            student_id: student.id,
            score: student.existing_score ?? ('' as const),
            total_score:
                student.existing_total_score ?? defaultTotalScore.value,
            remark: student.existing_remark ?? '',
        }));
    },
);

const setAllTotalScore = () => {
    form.results = form.results.map((r) => ({
        ...r,
        total_score: defaultTotalScore.value,
    }));
};

const updateResult = (index: number, patch: Partial<ResultRow>) => {
    const next = [...form.results];
    next[index] = { ...next[index], ...patch };
    form.results = next;
};

const submit = (continueEntry = true) => {
    form.continue = continueEntry;
    form.transform((data) => ({
        course_class_id: data.course_class_id || null,
        continue: continueEntry,
        results: data.results
            .filter((row) => row.score !== '' && row.score !== null)
            .map((row) => ({
                student_id: row.student_id,
                score: Number(row.score),
                total_score: Number(row.total_score),
                remark: row.remark || null,
            })),
    })).post(`/admin/exams/${props.exam.id}/results`, {
        preserveScroll: continueEntry,
    });
};
</script>

<template>
    <Head :title="`录入成绩 - ${exam.display_name}`" />

    <div class="flex flex-col gap-6 p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">录入成绩</h1>
                <p class="text-sm text-muted-foreground">
                    {{ exam.display_name }} · {{ exam.exam_date }}
                </p>
            </div>
            <div v-if="students.length > 0" class="flex items-center gap-3">
                <div class="h-2 w-32 overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full bg-primary transition-all duration-300"
                        :style="{ width: `${progressPercentage}%` }"
                    />
                </div>
                <span class="text-sm font-medium tabular-nums">
                    {{ filledCount }}/{{ students.length }}
                </span>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-[320px_1fr]">
            <RosterPicker
                v-model:input-type="inputType"
                v-model:selected-class-id="selectedClassId"
                v-model:selected-grade="selectedGrade"
                v-model:selected-school-id="selectedSchoolId"
                :training-classes="trainingClasses"
                :school-classes="schoolClasses"
                :filters="filters"
                @update="onRosterUpdate"
            />

            <div class="flex-1">
                <form
                    v-if="students.length > 0"
                    class="space-y-4"
                    @submit.prevent="submit(true)"
                >
                    <Card>
                        <CardHeader class="py-4">
                            <div
                                class="flex flex-wrap items-center justify-between gap-3"
                            >
                                <div class="min-w-0 space-y-1">
                                    <CardTitle class="text-base">{{
                                        className
                                    }}</CardTitle>
                                    <CardDescription
                                        >{{
                                            students.length
                                        }}
                                        人</CardDescription
                                    >
                                </div>
                                <div class="flex items-center gap-2">
                                    <Label class="text-sm">默认总分</Label>
                                    <Input
                                        v-model.number="defaultTotalScore"
                                        type="number"
                                        min="1"
                                        class="h-8 w-20"
                                    />
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        @click="setAllTotalScore"
                                    >
                                        应用
                                    </Button>
                                </div>
                                <Badge variant="outline" class="gap-1">
                                    <Users class="h-3 w-3" />
                                    {{ filledCount }} 人已填
                                </Badge>
                            </div>
                            <Alert
                                v-if="formErrorMessages.length > 0"
                                variant="destructive"
                                class="mt-3"
                            >
                                <AlertTitle>保存失败</AlertTitle>
                                <AlertDescription>
                                    <ul class="list-disc pl-4">
                                        <li
                                            v-for="(
                                                message, key
                                            ) in formErrorMessages"
                                            :key="key"
                                        >
                                            {{ message }}
                                        </li>
                                    </ul>
                                </AlertDescription>
                            </Alert>
                            <div
                                v-if="filters.type === 'school'"
                                class="mt-3 rounded-lg border bg-muted/30 p-3 text-sm"
                            >
                                <p class="mb-1 font-medium text-foreground">
                                    本题作文题目
                                </p>
                                <p
                                    v-if="selectedEssayTopic"
                                    class="leading-relaxed text-muted-foreground"
                                >
                                    {{ selectedEssayTopic }}
                                </p>
                                <p v-else class="text-muted-foreground">
                                    该校该年级尚未配置作文题目，可先
                                    <Link
                                        :href="`/admin/exams/${exam.id}/edit`"
                                        class="text-primary hover:underline"
                                    >
                                        去编辑补充
                                    </Link>
                                    ；不影响录入卷面总分。
                                </p>
                            </div>
                        </CardHeader>
                        <CardContent class="p-0">
                            <ResultRows
                                :students="students"
                                :results="form.results"
                                :errors="form.errors"
                                @update="updateResult"
                            />

                            <div
                                class="flex items-center justify-end gap-3 border-t p-4"
                            >
                                <Button
                                    variant="outline"
                                    type="button"
                                    :disabled="
                                        form.processing || filledCount === 0
                                    "
                                    @click="submit(false)"
                                >
                                    保存并查看
                                </Button>
                                <Button
                                    type="submit"
                                    :disabled="
                                        form.processing || filledCount === 0
                                    "
                                >
                                    <Save class="mr-2 h-4 w-4" />
                                    保存并继续（{{ filledCount }}）
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </form>

                <div
                    v-else-if="hasRosterSelection"
                    class="flex h-[400px] items-center justify-center rounded-lg border-2 border-dashed"
                >
                    <div class="text-center">
                        <Users
                            class="mx-auto h-10 w-10 text-muted-foreground/50"
                        />
                        <p class="mt-3 text-sm text-muted-foreground">
                            该范围暂无在读学员
                        </p>
                    </div>
                </div>

                <div
                    v-else
                    class="flex h-[400px] items-center justify-center rounded-lg border-2 border-dashed"
                >
                    <div class="text-center">
                        <FileText
                            class="mx-auto h-10 w-10 text-muted-foreground/50"
                        />
                        <p class="mt-3 text-sm text-muted-foreground">
                            请在左侧选择班级开始录入
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <ConfirmDialog
            v-model:open="showLeaveDialog"
            title="未保存的成绩"
            description="当前有未保存的成绩，切换后将丢失，确定继续？"
            confirm-text="继续切换"
            cancel-text="留在本页"
            :icon="AlertTriangle"
            @confirm="confirmLeave"
            @cancel="cancelLeave"
        />
    </div>
</template>
