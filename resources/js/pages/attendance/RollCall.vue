<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CalendarCheck,
    CheckCheck,
    ChevronDown,
    CircleAlert,
    Undo2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AlertError from '@/components/AlertError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';
import MakeupDialog from '@/components/attendance/MakeupDialog.vue';
import MakeupPanel from '@/components/attendance/MakeupPanel.vue';
import StudentRow from '@/components/attendance/StudentRow.vue';

interface ClassHeader {
    id: number;
    name: string;
    courseName: string;
    teacherName: string | null;
    classroomName: string | null;
    startTime: string;
    endTime: string;
    status: string;
}

interface RollCallStudent {
    studentId: number;
    studentName: string;
    status: string;
    remark: string | null;
    existing: boolean;
    histories: {
        from: string;
        to: string;
        remark: string | null;
        changerName: string | null;
        changedAt: string | null;
    }[];
}

interface MakeupHint {
    studentId: number;
    studentName: string;
    targetClassName: string | null;
    makeupId: number;
}

interface VisitorHint {
    studentId: number;
    studentName: string;
    sourceClassName: string | null;
}

interface RollCallForm {
    classId: number;
    className: string;
    availableDates: string[];
    selectedDate: string | null;
    backfillDays: number;
    earliestAllowedDate: string;
    readHistory?: boolean;
    students: RollCallStudent[];
    makeupHints: {
        pending: MakeupHint[];
        completed: MakeupHint[];
        visitors: VisitorHint[];
    };
}

const props = defineProps<{
    courseClass: ClassHeader;
    form: RollCallForm;
    canRecord: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '班级管理', href: '/admin/classes' },
            { title: '点名', href: '/admin/classes' },
        ] satisfies BreadcrumbItem[],
    },
});

const page = usePage();
const pageErrors = computed(() =>
    Object.values((page.props.errors ?? {}) as Record<string, string>),
);

// ---- 本地草稿（提交前不落库）----
const draft = ref<Record<number, { status: string; remark: string }>>(
    Object.fromEntries(
        props.form.students.map((s) => [
            s.studentId,
            { status: s.status, remark: s.remark ?? '' },
        ]),
    ),
);

const dirty = computed(() =>
    props.form.students.some((s) => {
        const d = draft.value[s.studentId];
        return (
            d !== undefined &&
            (d.status !== s.status || (d.remark || '') !== (s.remark ?? ''))
        );
    }),
);

const switchDate = (value: unknown) => {
    const date = String(value ?? '');
    if (!date) return;
    if (
        dirty.value &&
        !window.confirm('有未保存的点名修改，切换日期将丢弃，继续？')
    ) {
        return;
    }
    router.get(
        '/admin/attendance/roll-call',
        { class_id: props.courseClass.id, date },
        { preserveState: false },
    );
};

const setAll = (status: 'present' | 'leave') => {
    for (const s of props.form.students) {
        draft.value[s.studentId] = {
            status,
            remark: draft.value[s.studentId]?.remark ?? '',
        };
    }
};

// ---- 安排补课（leave 学员）----
const makeupFor = ref<RollCallStudent | null>(null);

const openMakeup = (student: RollCallStudent) => {
    makeupFor.value = student;
};

const submitting = ref(false);

const submit = () => {
    submitting.value = true;
    router.post(
        '/admin/attendance/roll-call',
        {
            course_class_id: props.courseClass.id,
            class_date: props.form.selectedDate,
            attendances: Object.fromEntries(
                Object.entries(draft.value).map(([id, v]) => [
                    id,
                    { status: v.status, remark: v.remark || null },
                ]),
            ),
        },
        {
            preserveScroll: true,
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
};

// 未保存保护
window.addEventListener('beforeunload', (e) => {
    if (dirty.value) {
        e.preventDefault();
    }
});
</script>

<template>
    <Head :title="`点名 · ${courseClass.name}`" />

    <div class="space-y-4 p-4 sm:p-6">
        <AlertError
            v-if="pageErrors.length > 0"
            :errors="pageErrors"
            title="点名失败"
        />

        <!-- 头部：班级信息 + 日期选择 -->
        <Card>
            <CardContent class="space-y-3 p-4 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-xs text-muted-foreground">
                            {{ courseClass.courseName }}
                        </p>
                        <h1 class="text-lg font-semibold">
                            {{ courseClass.name }}
                        </h1>
                    </div>
                    <div class="text-sm text-muted-foreground">
                        {{ courseClass.teacherName || '未安排教师' }} ·
                        {{ courseClass.startTime }}-{{ courseClass.endTime }} ·
                        {{ courseClass.classroomName || '未排教室' }}
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-2">
                        <CalendarCheck class="size-4 text-muted-foreground" />
                        <Select
                            :model-value="form.selectedDate ?? undefined"
                            @update:model-value="switchDate"
                        >
                            <SelectTrigger class="w-44">
                                <SelectValue placeholder="选择上课日" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="d in form.availableDates"
                                    :key="d"
                                    :value="d"
                                >
                                    {{ d }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <span
                        v-if="form.readHistory"
                        class="text-xs text-muted-foreground"
                    >
                        班级已结课，可回看全部已上日期
                    </span>
                    <span
                        v-else-if="form.backfillDays > 0"
                        class="text-xs text-muted-foreground"
                    >
                        仅允许补打最近 {{ form.backfillDays }} 天内的上课日
                    </span>
                    <span v-else class="text-xs text-muted-foreground">
                        仅可点名当天
                    </span>
                </div>
            </CardContent>
        </Card>

        <!-- 学员名单 -->
        <Card>
            <CardContent class="p-4 sm:p-6">
                <div
                    v-if="form.students.length === 0"
                    class="flex h-32 flex-col items-center justify-center gap-2 text-muted-foreground"
                >
                    <CircleAlert class="size-8" />
                    <p>
                        {{
                            form.readHistory
                                ? '该日期没有学员上课'
                                : '该日期没有在读学员可点名'
                        }}
                    </p>
                </div>

                <template v-else>
                    <div
                        class="mb-3 flex flex-wrap items-center justify-between gap-2"
                    >
                        <p class="text-sm font-medium">
                            学员名单（{{ form.students.length }} 人）
                        </p>
                        <div v-if="canRecord" class="flex gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                @click="setAll('present')"
                            >
                                <CheckCheck class="size-4" /> 全部到
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                @click="setAll('leave')"
                            >
                                全部请假
                            </Button>
                        </div>
                    </div>

                    <div class="md:hidden">
                        <div class="space-y-2">
                            <StudentRow
                                v-for="s in form.students"
                                :key="s.studentId"
                                :student="s"
                                :draft="draft[s.studentId]!"
                                :can-record="canRecord"
                                :show-makeup="canRecord"
                                @arrange-makeup="openMakeup(s)"
                            />
                        </div>
                    </div>

                    <div class="hidden md:block">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>学员</TableHead>
                                    <TableHead class="w-36">状态</TableHead>
                                    <TableHead>备注</TableHead>
                                    <TableHead class="w-24" />
                                    <TableHead class="w-10">
                                        <ChevronDown
                                            class="size-3.5 text-muted-foreground"
                                        />
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <StudentRow
                                    v-for="s in form.students"
                                    :key="s.studentId"
                                    :student="s"
                                    :draft="draft[s.studentId]!"
                                    :can-record="canRecord"
                                    :show-makeup="canRecord"
                                    table-mode
                                    @arrange-makeup="openMakeup(s)"
                                />
                            </TableBody>
                        </Table>
                    </div>

                    <div
                        v-if="canRecord"
                        class="mt-4 flex items-center justify-end gap-3"
                    >
                        <span v-if="dirty" class="text-xs text-amber-600">
                            有未保存的修改
                        </span>
                        <Button
                            :disabled="submitting || form.selectedDate === null"
                            @click="submit"
                        >
                            保存点名
                        </Button>
                    </div>
                    <p
                        v-else
                        class="mt-4 text-right text-xs text-muted-foreground"
                    >
                        {{
                            form.readHistory
                                ? '班级已结课，考勤为只读历史记录'
                                : '当前角色只能查看考勤'
                        }}
                    </p>
                </template>
            </CardContent>
        </Card>

        <!-- 补课提示与操作（待完成/已补回/访客） -->
        <MakeupPanel
            :pending="form.makeupHints.pending"
            :completed="form.makeupHints.completed"
            :visitors="form.makeupHints.visitors"
            :can-record="canRecord"
        />
    </div>

    <!-- 安排补课对话框（请假学员） -->
    <MakeupDialog
        :open="makeupFor !== null"
        :class-id="courseClass.id"
        :class-name="courseClass.name"
        :student-id="makeupFor?.studentId ?? 0"
        :student-name="makeupFor?.studentName ?? ''"
        :date="form.selectedDate ?? ''"
        @update:open="makeupFor = $event ? makeupFor : null"
    />
</template>
