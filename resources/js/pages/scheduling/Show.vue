<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRightLeft,
    BadgeCheck,
    CalendarDays,
    ClipboardCheck,
    History,
    Pause,
    Play,
    CheckCircle2,
    Plus,
    Search,
    UserCog,
    UserMinus,
    UserPlus,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AttendanceTab from '@/components/attendance/AttendanceTab.vue';
import PaymentsTab from '@/components/billing/PaymentsTab.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PhoneLink from '@/components/PhoneLink.vue';
import AlertError from '@/components/AlertError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Combobox,
    ComboboxAnchor,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxList,
    ComboboxViewport,
} from '@/components/ui/combobox';
import {
    Empty,
    EmptyContent,
    EmptyDescription,
    EmptyHeader,
    EmptyMedia,
    EmptyTitle,
} from '@/components/ui/empty';
import { Field, FieldContent, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import type { BreadcrumbItem } from '@/types';

interface ClassDetail {
    id: number;
    courseId: number;
    courseName: string;
    name: string;
    teacherName: string | null;
    classroomName: string | null;
    startTime: string;
    endTime: string;
    maxStudents: number;
    lessonsCount: number;
    firstDate: string | null;
    lastDate: string | null;
    status: string;
}

interface RosterEntry {
    id: number;
    studentId: number;
    studentName: string;
    grade: string | null;
    genderLabel: string | null;
    parentName: string | null;
    parentPhone: string | null;
    status: string;
    statusLabel: string;
    paymentStatus: string;
    paymentStatusLabel: string;
    trialAt: string | null;
    enrolledAt: string | null;
    confirmedAt: string | null;
    droppedAt: string | null;
    dropReason: string | null;
    remark: string | null;
}

interface TransferTarget {
    value: number;
    label: string;
    courseId: number;
    courseName: string;
}

interface SuspensionEntry {
    id: number;
    startedOn: string;
    endedOn: string | null;
    reason: string | null;
    suspendedByName: string | null;
    resumedByName: string | null;
}

interface AttendanceMatrix {
    dates: string[];
    suspendedDates: string[];
    students: {
        studentId: number;
        studentName: string;
        cells: Record<string, { status: string; label: string }>;
    }[];
}

interface SubstitutionEntry {
    id: number;
    classDate: string;
    originalTeacherName: string | null;
    substituteTeacherName: string | null;
    note: string | null;
    createdByName: string | null;
}

interface ScheduleDate {
    date: string;
    monthDay: string;
    weekday: string;
    state: 'past' | 'today' | 'upcoming';
}

const props = defineProps<{
    courseClass: ClassDetail;
    classDates: string[];
    excludedDates: string[];
    remark: string | null;
    roster: RosterEntry[];
    transferTargets: TransferTarget[];
    suspensions: SuspensionEntry[];
    attendanceMatrix: AttendanceMatrix;
    substitutions: SubstitutionEntry[];
    substituteTeachers: { value: number; label: string }[];
    classPayments: import('@/types').PaymentListEntry[];
}>();

const page = usePage();
const pageErrors = computed(() =>
    Object.values((page.props.errors ?? {}) as Record<string, string>),
);
const canManageOperations = computed(() => {
    const role = (page.props.auth.user as { role?: string } | undefined)?.role;
    return role === 'admin' || role === 'staff';
});

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '班级管理', href: '/admin/classes' },
            { title: '班级详情', href: '/admin/classes' },
        ] satisfies BreadcrumbItem[],
    },
});

const activeCount = computed(
    () => props.roster.filter((e) => e.status === 'active').length,
);

/** 课次进度：已上 / 今日 / 待上 */
const scheduleStats = computed(() => {
    const today = new Date().toISOString().slice(0, 10);
    const dates = [...props.classDates].sort();
    return {
        past: dates.filter((d) => d < today).length,
        today: dates.filter((d) => d === today).length,
        upcoming: dates.filter((d) => d > today).length,
    };
});

/** 课次进度百分比与颜色（进行中主色 / 临近结课琥珀 / 已结课灰） */
const lessonProgressPercent = computed(() =>
    props.courseClass.lessonsCount > 0
        ? Math.min(
              100,
              Math.round(
                  (scheduleStats.value.past / props.courseClass.lessonsCount) *
                      100,
              ),
          )
        : 0,
);

const lessonProgressColor = computed(() => {
    if (props.courseClass.status === 'finished') {
        return 'bg-muted-foreground/50';
    }
    return lessonProgressPercent.value >= 90 ? 'bg-amber-500' : 'bg-primary';
});

/** 报名进度条宽度（maxStudents=0 视为不限，不显示条） */
const enrollmentPercentage = computed(() =>
    props.courseClass.maxStudents > 0
        ? Math.min(
              100,
              Math.round(
                  (activeCount.value / props.courseClass.maxStudents) * 100,
              ),
          )
        : null,
);

const WEEKDAY_LABELS = ['日', '一', '二', '三', '四', '五', '六'];

/** 课表按月分组日期 chips（past 灰 / today 高亮 / upcoming 常规） */
const scheduleDateGroups = computed(() => {
    const today = new Date().toISOString().slice(0, 10);
    const groups = new Map<string, { month: string; items: ScheduleDate[] }>();

    for (const date of [...props.classDates].sort()) {
        const parsed = new Date(`${date}T00:00:00`);
        const key = `${parsed.getFullYear()}年${parsed.getMonth() + 1}月`;
        const chip: ScheduleDate = {
            date,
            monthDay: `${parsed.getMonth() + 1}/${parsed.getDate()}`,
            weekday: `周${WEEKDAY_LABELS[parsed.getDay()] ?? ''}`,
            state:
                date === today ? 'today' : date < today ? 'past' : 'upcoming',
        };

        if (!groups.has(key)) {
            groups.set(key, { month: key, items: [] });
        }
        groups.get(key)!.items.push(chip);
    }

    return [...groups.values()];
});

const statusLabel = computed(
    () =>
        ({
            active: '开课中',
            inactive: '已停课',
            finished: '已结课',
        })[props.courseClass.status] ?? props.courseClass.status,
);

const capacityLabel = computed(() =>
    props.courseClass.maxStudents > 0
        ? `${activeCount.value} / ${props.courseClass.maxStudents}`
        : `${activeCount.value} / 不限`,
);

const statusBadgeClass: Record<string, string> = {
    active: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400',
    inactive:
        'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-400',
    finished: 'bg-muted text-muted-foreground',
};

const rosterStatusBadgeClass: Record<string, string> = {
    active: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400',
    finished:
        'bg-blue-100 text-blue-700 dark:bg-blue-950/50 dark:text-blue-400',
    dropped: 'bg-muted text-muted-foreground',
};

const paymentBadgeClass: Record<string, string> = {
    trial: 'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-400',
    pending_payment:
        'bg-orange-100 text-orange-700 dark:bg-orange-950/50 dark:text-orange-400',
    paid: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400',
    overdue: 'bg-red-100 text-red-700 dark:bg-red-950/50 dark:text-red-400',
};

// ---- 报名/试听对话框 ----
const showEnrollDialog = ref(false);
const enrollIntent = ref<'enroll' | 'trial'>('enroll');
const enrollSearch = ref('');
const enrollCandidates = ref<
    { value: number; label: string; grade: string | null }[]
>([]);
const enrollStudentId = ref<string>('0');
const enrollTrialSource = ref('');
const enrollDueDate = ref('');
const enrollRemark = ref('');
const enrollProcessing = ref(false);
// 试听来源校验错误（前端拦截 + 后端 422 双来源）；其他后端校验（如已在班内）走通用错误
const enrollTrialError = ref('');
const enrollGeneralError = ref('');
let searchTimer: ReturnType<typeof setTimeout> | null = null;

const fetchCandidates = async (search: string) => {
    try {
        const res = await fetch(
            `/admin/classes/${props.courseClass.id}/enrollments/candidates?search=${encodeURIComponent(search)}`,
            { headers: { Accept: 'application/json' } },
        );
        const data = (await res.json()) as {
            students: { value: number; label: string; grade: string | null }[];
        };
        enrollCandidates.value = data.students;
        // 不再默认选中第一个：必须由用户明确选择，避免误报错人
        enrollStudentId.value = '0';
    } catch {
        enrollCandidates.value = [];
    }
};

watch(enrollSearch, (v) => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => fetchCandidates(v), 300);
});

// 用户补填来源时即时清错，不留残红
watch(enrollTrialSource, () => {
    if (enrollTrialError.value) enrollTrialError.value = '';
});

/** 已选学员展示名（选中项不再回写输入框，避免污染搜索词） */
const selectedStudentLabel = computed(
    () =>
        enrollCandidates.value.find(
            (c) => String(c.value) === enrollStudentId.value,
        )?.label ?? '',
);

const openEnroll = (intent: 'enroll' | 'trial') => {
    enrollIntent.value = intent;
    enrollSearch.value = '';
    enrollStudentId.value = '0';
    enrollTrialSource.value = '';
    enrollDueDate.value = '';
    enrollRemark.value = '';
    enrollTrialError.value = '';
    enrollGeneralError.value = '';
    enrollCandidates.value = [];
    fetchCandidates('');
    showEnrollDialog.value = true;
};

const submitEnroll = () => {
    if (enrollStudentId.value === '0') return;
    enrollGeneralError.value = '';

    // 前端先拦：试听缺来源不发请求，422 不再只在 console
    if (enrollIntent.value === 'trial' && !enrollTrialSource.value.trim()) {
        enrollTrialError.value =
            '请填写试听来源，便于后续转化跟进（如：家长转介绍 / 大众点评 / 地推）';
        return;
    }
    enrollTrialError.value = '';
    enrollProcessing.value = true;

    router.post(
        `/admin/classes/${props.courseClass.id}/enrollments`,
        {
            student_id: Number(enrollStudentId.value),
            intent: enrollIntent.value,
            trial_source:
                enrollIntent.value === 'trial' ? enrollTrialSource.value : null,
            due_date: enrollDueDate.value || null,
            remark: enrollRemark.value || null,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                enrollProcessing.value = false;
            },
            onSuccess: () => {
                showEnrollDialog.value = false;
            },
            onError: (errors) => {
                const e = errors as Record<string, string>;
                enrollTrialError.value = e.trial_source ?? '';
                enrollGeneralError.value = e.trial_source
                    ? ''
                    : (Object.values(e)[0] ?? '提交失败，请检查填写内容');
            },
        },
    );
};

// ---- 确认报名 ----
const confirming = ref<RosterEntry | null>(null);

const submitConfirm = () => {
    if (!confirming.value) return;
    router.patch(
        `/admin/enrollments/${confirming.value.id}/confirm`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                confirming.value = null;
            },
        },
    );
};

// ---- 退班 ----
const dropping = ref<RosterEntry | null>(null);
const dropReason = ref('');

const submitDrop = () => {
    if (!dropping.value) return;
    router.delete(`/admin/enrollments/${dropping.value.id}`, {
        data: { drop_reason: dropReason.value || null },
        preserveScroll: true,
        onSuccess: () => {
            dropping.value = null;
            dropReason.value = '';
        },
    });
};

// ---- 转班 ----
const transferring = ref<RosterEntry | null>(null);
const transferTarget = ref('0');
const transferEffectiveOn = ref('');
const transferNote = ref('');
const transferPreview = ref<{
    same_course: boolean;
    lessons_to_move: number;
    from_class: { name: string; course_name: string };
    to_class: { name: string; course_name: string };
} | null>(null);
const transferPreviewLoading = ref(false);

const openTransfer = (entry: RosterEntry) => {
    transferring.value = entry;
    transferTarget.value =
        props.transferTargets.length > 0
            ? String(props.transferTargets[0]!.value)
            : '0';
    transferEffectiveOn.value = new Date().toISOString().slice(0, 10);
    transferNote.value = '';
    transferPreview.value = null;
    void fetchTransferPreview();
};

const fetchTransferPreview = async () => {
    if (!transferring.value || transferTarget.value === '0') {
        transferPreview.value = null;
        return;
    }

    transferPreviewLoading.value = true;

    try {
        const res = await fetch(
            `/admin/enrollments/transfer-preview?student_id=${transferring.value.studentId}&from_class_id=${props.courseClass.id}&to_class_id=${transferTarget.value}`,
            { headers: { Accept: 'application/json' } },
        );

        if (res.ok) {
            transferPreview.value = await res.json();
        } else {
            transferPreview.value = null;
        }
    } catch {
        transferPreview.value = null;
    } finally {
        transferPreviewLoading.value = false;
    }
};

watch(transferTarget, () => {
    void fetchTransferPreview();
});

const submitTransfer = () => {
    if (!transferring.value || transferTarget.value === '0') return;
    router.post(
        '/admin/enrollments/transfer',
        {
            student_id: transferring.value.studentId,
            from_class_id: props.courseClass.id,
            to_class_id: Number(transferTarget.value),
            effective_on: transferEffectiveOn.value,
            note: transferNote.value || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                transferring.value = null;
            },
        },
    );
};

// ---- 停课 / 复课 ----
const showSuspendDialog = ref(false);
const suspendReason = ref('');
const suspendStartedOn = ref('');
const resuming = ref(false);

const openSuspend = () => {
    suspendReason.value = '';
    suspendStartedOn.value = new Date().toISOString().slice(0, 10);
    showSuspendDialog.value = true;
};

const submitSuspend = () => {
    router.post(
        `/admin/classes/${props.courseClass.id}/suspend`,
        {
            reason: suspendReason.value || null,
            started_on: suspendStartedOn.value || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showSuspendDialog.value = false;
            },
        },
    );
};

const submitResume = () => {
    router.post(
        `/admin/classes/${props.courseClass.id}/resume`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                resuming.value = false;
            },
        },
    );
};

// ---- 代课 ----
const showSubstitutionDialog = ref(false);
const substitutionDate = ref('');
const substitutionTeacherId = ref('0');
const substitutionNote = ref('');

const openSubstitution = () => {
    substitutionDate.value = new Date().toISOString().slice(0, 10);
    substitutionTeacherId.value =
        props.substituteTeachers.length > 0
            ? String(props.substituteTeachers[0]!.value)
            : '0';
    substitutionNote.value = '';
    showSubstitutionDialog.value = true;
};

const submitSubstitution = () => {
    if (substitutionTeacherId.value === '0') return;
    router.post(
        `/admin/classes/${props.courseClass.id}/substitutions`,
        {
            class_date: substitutionDate.value,
            substitute_teacher_id: Number(substitutionTeacherId.value),
            note: substitutionNote.value || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showSubstitutionDialog.value = false;
            },
        },
    );
};
</script>

<template>
    <Head :title="`班级 · ${courseClass.name}`" />

    <div class="space-y-6 p-6">
        <!-- 操作失败提示（停课/复课守卫与冲突阻断信息） -->
        <AlertError
            v-if="pageErrors.length > 0"
            :errors="pageErrors"
            title="操作失败"
        />

        <!-- 头部：操作栏 -->
        <div class="flex items-center justify-end">
            <div class="flex flex-wrap gap-2">
                <Link href="/admin/classes">
                    <Button variant="outline" size="sm" class="gap-1">
                        <ArrowLeft class="size-4" /> 返回班级列表
                    </Button>
                </Link>
                <Button
                    v-if="courseClass.status === 'active'"
                    variant="outline"
                    size="sm"
                    class="gap-1"
                    @click="
                        router.get(
                            `/admin/attendance/roll-call?class_id=${courseClass.id}`,
                        )
                    "
                >
                    <ClipboardCheck class="size-4" /> 去点名
                </Button>
                <template v-if="canManageOperations">
                    <template v-if="courseClass.status === 'active'">
                        <Button
                            size="sm"
                            class="gap-1"
                            @click="openEnroll('enroll')"
                        >
                            <UserPlus class="size-4" /> 报名
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            class="gap-1"
                            @click="openEnroll('trial')"
                        >
                            <Search class="size-4" /> 试听登记
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            class="gap-1"
                            @click="openSubstitution"
                        >
                            <UserCog class="size-4" /> 安排代课
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            class="gap-1 text-amber-700 hover:text-amber-800"
                            @click="openSuspend"
                        >
                            <Pause class="size-4" /> 停课
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            class="gap-1 text-destructive hover:text-destructive"
                            @click="
                                router.visit(
                                    `/admin/classes/${courseClass.id}/finish`,
                                )
                            "
                        >
                            <CheckCircle2 class="size-4" /> 班级结课
                        </Button>
                    </template>
                    <Button
                        v-else-if="courseClass.status === 'inactive'"
                        size="sm"
                        class="gap-1"
                        :disabled="resuming"
                        @click="submitResume"
                    >
                        <Play class="size-4" /> 复课
                    </Button>
                </template>
            </div>
        </div>

        <Card>
            <CardContent class="space-y-5 p-6">
                <!-- 标题行 -->
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ courseClass.name }}
                    </h1>
                    <span
                        class="rounded px-1.5 py-0.5 text-xs"
                        :class="statusBadgeClass[courseClass.status]"
                    >
                        {{ statusLabel }}
                    </span>
                    <span class="text-sm text-muted-foreground">
                        {{ courseClass.courseName }}
                    </span>
                </div>

                <!-- 信息六格：两行三列，避免一行六格过挤 -->
                <div class="grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-3">
                    <div>
                        <p class="text-xs text-muted-foreground">课程</p>
                        <Link
                            :href="`/admin/courses/${courseClass.courseId}`"
                            class="truncate font-medium hover:text-primary hover:underline"
                        >
                            {{ courseClass.courseName }}
                        </Link>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">授课教师</p>
                        <p class="font-medium">
                            {{ courseClass.teacherName || '未安排' }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">教室</p>
                        <p class="font-medium">
                            {{ courseClass.classroomName || '未指定' }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">上课时间</p>
                        <p class="font-medium tabular-nums">
                            {{ courseClass.startTime }}-{{
                                courseClass.endTime
                            }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">课次区间</p>
                        <p class="font-medium tabular-nums">
                            {{ courseClass.firstDate ?? '—' }} ~
                            {{ courseClass.lastDate ?? '—' }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">报名</p>
                        <p class="font-medium tabular-nums">
                            {{ capacityLabel }}
                        </p>
                    </div>
                </div>

                <!-- 课次进度：已上课次 / 总课次（临近结课琥珀提示） -->
                <div
                    v-if="courseClass.lessonsCount > 0"
                    class="flex items-center gap-3"
                >
                    <span class="shrink-0 text-xs text-muted-foreground">
                        课次进度
                    </span>
                    <div
                        class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            class="h-full rounded-full transition-all"
                            :class="lessonProgressColor"
                            :style="{
                                width: `${lessonProgressPercent}%`,
                            }"
                        />
                    </div>
                    <span
                        class="shrink-0 text-xs text-muted-foreground tabular-nums"
                    >
                        已上 {{ scheduleStats.past }}/{{
                            courseClass.lessonsCount
                        }}
                        · {{ lessonProgressPercent }}%
                    </span>
                </div>
            </CardContent>
        </Card>

        <!-- 课表日期（按月分组：已上灰 / 今日高亮 / 待上常规） -->
        <Card v-if="classDates.length > 0">
            <CardContent class="space-y-4 p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5 text-sm font-medium">
                        <CalendarDays class="size-4 text-muted-foreground" />
                        课表日期
                    </div>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        共 {{ classDates.length }} 课次 · 已上
                        {{ scheduleStats.past }}
                        <template v-if="scheduleStats.today > 0">
                            · 今日
                            <span class="font-medium text-primary">{{
                                scheduleStats.today
                            }}</span>
                        </template>
                        · 待上 {{ scheduleStats.upcoming }}
                    </p>
                </div>
                <div class="space-y-4">
                    <div
                        v-for="group in scheduleDateGroups"
                        :key="group.month"
                        class="space-y-2"
                    >
                        <div
                            class="flex items-center gap-2 text-sm font-medium"
                        >
                            <span class="h-1.5 w-1.5 rounded-full bg-primary" />
                            {{ group.month }}
                            <span
                                class="text-xs font-normal text-muted-foreground"
                                >{{ group.items.length }} 节</span
                            >
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <div
                                v-for="item in group.items"
                                :key="item.date"
                                class="inline-flex min-w-[4.5rem] flex-col items-center rounded-lg border px-2.5 py-1.5 text-center"
                                :class="{
                                    'border-muted bg-muted/40 text-muted-foreground':
                                        item.state === 'past',
                                    'border-primary bg-primary/10 text-primary ring-1 ring-primary/20':
                                        item.state === 'today',
                                    'bg-background text-foreground':
                                        item.state === 'upcoming',
                                }"
                                :title="item.date"
                            >
                                <span
                                    class="text-sm font-semibold tabular-nums"
                                    >{{ item.monthDay }}</span
                                >
                                <span class="text-[11px] opacity-80">{{
                                    item.weekday
                                }}</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    v-if="excludedDates.length > 0"
                    class="rounded-lg border border-destructive/20 bg-destructive/5 p-3"
                >
                    <div
                        class="mb-1.5 flex items-center gap-1.5 text-sm font-medium text-destructive"
                    >
                        <CalendarDays class="size-4" />
                        排除日期（改期留痕）
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <span
                            v-for="date in excludedDates"
                            :key="date"
                            class="rounded border border-destructive/30 px-1.5 py-0.5 text-xs text-destructive tabular-nums"
                        >
                            {{ date }}
                        </span>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- 备注 -->
        <Card v-if="remark">
            <CardContent class="p-6">
                <div class="mb-2 text-sm font-medium">备注</div>
                <p
                    class="text-sm leading-relaxed whitespace-pre-wrap text-muted-foreground"
                >
                    {{ remark }}
                </p>
            </CardContent>
        </Card>

        <!-- 停课历史（事实区间，永久留痕） -->
        <Card v-if="suspensions.length > 0">
            <CardContent class="p-6">
                <div class="mb-3 flex items-center gap-1.5 text-sm font-medium">
                    <History class="size-4 text-muted-foreground" />
                    停课记录
                </div>
                <div class="space-y-2">
                    <div
                        v-for="s in suspensions"
                        :key="s.id"
                        class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border px-3 py-2 text-sm"
                        :class="
                            s.endedOn === null
                                ? 'border-amber-200 bg-amber-50 dark:border-amber-900/50 dark:bg-amber-950/30'
                                : 'bg-muted/40'
                        "
                    >
                        <span class="font-medium">
                            {{ s.startedOn }} ~ {{ s.endedOn ?? '至今' }}
                        </span>
                        <span
                            v-if="s.endedOn === null"
                            class="rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-700 dark:bg-amber-950/50 dark:text-amber-400"
                        >
                            停课中
                        </span>
                        <span v-if="s.reason" class="text-muted-foreground">
                            {{ s.reason }}
                        </span>
                        <span
                            v-if="s.suspendedByName"
                            class="ml-auto text-xs text-muted-foreground"
                        >
                            停课：{{ s.suspendedByName }}
                            <template v-if="s.resumedByName">
                                · 复课：{{ s.resumedByName }}
                            </template>
                        </span>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- 名单表 -->
        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>学员</TableHead>
                            <TableHead>家长</TableHead>
                            <TableHead>报名状态</TableHead>
                            <TableHead>缴费状态</TableHead>
                            <TableHead>试听 / 报名 / 确认</TableHead>
                            <TableHead
                                v-if="canManageOperations"
                                class="text-right"
                            >
                                操作
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="roster.length === 0">
                            <TableCell
                                :colspan="canManageOperations ? 6 : 5"
                                class="p-0"
                            >
                                <Empty class="border-0 py-12">
                                    <EmptyHeader>
                                        <EmptyMedia
                                            variant="icon"
                                            class="bg-primary/10 text-primary"
                                        >
                                            <Users class="size-5" />
                                        </EmptyMedia>
                                        <EmptyTitle>暂无学员</EmptyTitle>
                                        <EmptyDescription>
                                            点击右上角「报名」添加学员进班
                                        </EmptyDescription>
                                    </EmptyHeader>
                                </Empty>
                            </TableCell>
                        </TableRow>
                        <TableRow
                            v-for="entry in roster"
                            :key="entry.id"
                            :class="
                                entry.status !== 'active' ? 'opacity-60' : ''
                            "
                        >
                            <TableCell>
                                <div class="font-medium">
                                    {{ entry.studentName }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ entry.grade || '年级未填' }}
                                    {{ entry.genderLabel || '' }}
                                </div>
                                <div
                                    v-if="entry.status === 'dropped'"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ entry.droppedAt }} 退班{{
                                        entry.dropReason
                                            ? `（${entry.dropReason}）`
                                            : ''
                                    }}
                                </div>
                                <div
                                    v-if="entry.remark"
                                    class="truncate text-xs text-muted-foreground/70"
                                    :title="entry.remark"
                                >
                                    备注：{{ entry.remark }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <div>{{ entry.parentName || '-' }}</div>
                                <div class="text-xs text-muted-foreground">
                                    <PhoneLink
                                        compact
                                        :phone="entry.parentPhone"
                                    />
                                </div>
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded px-1.5 py-0.5 text-xs"
                                    :class="
                                        rosterStatusBadgeClass[entry.status]
                                    "
                                >
                                    {{ entry.statusLabel }}
                                </span>
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded px-1.5 py-0.5 text-xs"
                                    :class="
                                        paymentBadgeClass[entry.paymentStatus]
                                    "
                                >
                                    {{ entry.paymentStatusLabel }}
                                </span>
                            </TableCell>
                            <TableCell class="text-xs text-muted-foreground">
                                {{ entry.trialAt || '—' }} /
                                {{ entry.enrolledAt || '—' }} /
                                {{ entry.confirmedAt || '—' }}
                            </TableCell>
                            <TableCell
                                v-if="canManageOperations"
                                class="text-right"
                            >
                                <div
                                    v-if="entry.status === 'active'"
                                    class="flex justify-end gap-1"
                                >
                                    <Button
                                        v-if="!entry.confirmedAt"
                                        variant="ghost"
                                        size="sm"
                                        class="gap-1"
                                        @click="confirming = entry"
                                    >
                                        <BadgeCheck class="size-4" /> 确认
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        class="gap-1"
                                        @click="openTransfer(entry)"
                                    >
                                        <ArrowRightLeft class="size-4" /> 转班
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        class="gap-1 text-destructive"
                                        @click="dropping = entry"
                                    >
                                        <UserMinus class="size-4" /> 退班
                                    </Button>
                                </div>
                                <span
                                    v-else
                                    class="text-xs text-muted-foreground"
                                >
                                    —
                                </span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <!-- 考勤矩阵（学员 × 课次，停课区间只读列） -->
        <AttendanceTab
            :dates="attendanceMatrix.dates"
            :suspended-dates="attendanceMatrix.suspendedDates"
            :students="attendanceMatrix.students"
        />

        <!-- 缴费记录 -->
        <PaymentsTab
            :class-id="courseClass.id"
            :course-id="courseClass.courseId"
            :course-name="courseClass.courseName"
            :payments="classPayments"
            :roster="roster"
            :can-manage-operations="canManageOperations"
        />

        <!-- 代课记录 -->
        <Card v-if="substitutions.length > 0">
            <CardContent class="p-6">
                <div class="mb-3 flex items-center gap-1.5 text-sm font-medium">
                    <UserCog class="size-4 text-muted-foreground" />
                    代课记录
                </div>
                <div class="space-y-2">
                    <div
                        v-for="s in substitutions"
                        :key="s.id"
                        class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border px-3 py-2 text-sm"
                    >
                        <span class="font-medium">{{ s.classDate }}</span>
                        <span>
                            {{ s.originalTeacherName || '?' }} →
                            <span class="text-blue-600">
                                {{ s.substituteTeacherName || '?' }}
                            </span>
                        </span>
                        <span v-if="s.note" class="text-muted-foreground">
                            {{ s.note }}
                        </span>
                        <span
                            v-if="s.createdByName"
                            class="ml-auto text-xs text-muted-foreground"
                        >
                            操作：{{ s.createdByName }}
                        </span>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>

    <!-- 报名/试听对话框 -->
    <Dialog :open="showEnrollDialog" @update:open="showEnrollDialog = $event">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    {{ enrollIntent === 'trial' ? '试听登记' : '学员报名' }} ·
                    {{ courseClass.name }}
                </DialogTitle>
            </DialogHeader>
            <div class="space-y-4">
                <Field data-invalid="false">
                    <FieldLabel for="enroll-search"
                        >搜索学员（姓名 / 家长手机号）</FieldLabel
                    >
                    <FieldContent>
                        <p
                            v-if="selectedStudentLabel"
                            class="text-xs text-muted-foreground"
                        >
                            已选：{{ selectedStudentLabel }}
                        </p>
                        <Combobox
                            :model-value="enrollStudentId"
                            :filter-function="() => 0"
                            @update:model-value="
                                (v) => {
                                    enrollStudentId = String(v ?? '0');
                                }
                            "
                        >
                            <ComboboxAnchor class="w-full">
                                <ComboboxInput
                                    id="enroll-search"
                                    v-model="enrollSearch"
                                    :display-value="() => enrollSearch"
                                    placeholder="输入至少 2 个字搜索，直接选择"
                                    class="h-9"
                                />
                            </ComboboxAnchor>
                            <ComboboxList
                                class="w-[--reka-combobox-trigger-width]"
                            >
                                <ComboboxViewport>
                                    <ComboboxEmpty>
                                        没有可报名学员（已在班内的不显示；新学员请先在学员管理建档）
                                    </ComboboxEmpty>
                                    <ComboboxItem
                                        v-for="c in enrollCandidates"
                                        :key="c.value"
                                        :value="String(c.value)"
                                    >
                                        {{ c.label
                                        }}{{ c.grade ? `（${c.grade}）` : '' }}
                                    </ComboboxItem>
                                </ComboboxViewport>
                            </ComboboxList>
                        </Combobox>
                    </FieldContent>
                </Field>

                <Field
                    v-if="enrollIntent === 'trial'"
                    :data-invalid="enrollTrialError ? 'true' : 'false'"
                >
                    <FieldLabel for="trial-source">试听来源</FieldLabel>
                    <FieldContent>
                        <Input
                            id="trial-source"
                            v-model="enrollTrialSource"
                            placeholder="如：家长转介绍 / 大众点评 / 地推"
                        />
                        <FieldError v-if="enrollTrialError">{{
                            enrollTrialError
                        }}</FieldError>
                    </FieldContent>
                </Field>

                <Field>
                    <FieldLabel for="due-date">缴费截止日（可空）</FieldLabel>
                    <FieldContent>
                        <Input
                            id="due-date"
                            v-model="enrollDueDate"
                            type="date"
                        />
                    </FieldContent>
                </Field>

                <Field>
                    <FieldLabel for="enroll-remark">备注</FieldLabel>
                    <FieldContent>
                        <Textarea
                            id="enroll-remark"
                            v-model="enrollRemark"
                            rows="2"
                            placeholder="报名备注"
                        />
                    </FieldContent>
                </Field>
            </div>
            <p
                v-if="enrollGeneralError"
                class="text-sm font-normal text-destructive"
                role="alert"
            >
                {{ enrollGeneralError }}
            </p>
            <DialogFooter>
                <Button variant="outline" @click="showEnrollDialog = false">
                    取消
                </Button>
                <Button
                    :disabled="enrollStudentId === '0' || enrollProcessing"
                    @click="submitEnroll"
                >
                    <Plus class="size-4" />
                    {{ enrollIntent === 'trial' ? '登记试听' : '确认报名' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- 确认报名对话框 -->
    <ConfirmDialog
        :open="confirming !== null"
        title="确认报名"
        :description="`将「${confirming?.studentName ?? ''}」标记为已确认报名（试听状态转为待缴费）。`"
        confirm-text="确认报名"
        @confirm="submitConfirm"
        @cancel="confirming = null"
    />

    <!-- 退班对话框 -->
    <Dialog
        :open="dropping !== null"
        @update:open="dropping = $event ? dropping : null"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>退班 · {{ dropping?.studentName }}</DialogTitle>
            </DialogHeader>
            <div class="grid gap-2">
                <Label for="drop-reason">退班原因（留痕，不可抹除）</Label>
                <Input
                    id="drop-reason"
                    v-model="dropReason"
                    placeholder="如：课程不合适 / 搬家"
                />
            </div>
            <DialogFooter>
                <Button variant="outline" @click="dropping = null">取消</Button>
                <Button variant="destructive" @click="submitDrop">
                    确认退班
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- 转班对话框 -->
    <Dialog
        :open="transferring !== null"
        @update:open="transferring = $event ? transferring : null"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle
                    >转班 · {{ transferring?.studentName }}</DialogTitle
                >
            </DialogHeader>
            <div class="space-y-4">
                <div class="grid gap-2">
                    <Label>目标班级</Label>
                    <Combobox
                        :model-value="transferTarget"
                        @update:model-value="
                            transferTarget = String($event ?? '0')
                        "
                    >
                        <ComboboxAnchor class="w-full">
                            <ComboboxInput
                                placeholder="选择目标班级"
                                class="h-9"
                                :display-value="
                                    (v) => {
                                        const hit = transferTargets.find(
                                            (t) => String(t.value) === v,
                                        );
                                        return hit
                                            ? `${hit.courseName} · ${hit.label}`
                                            : '选择目标班级';
                                    }
                                "
                            />
                        </ComboboxAnchor>
                        <ComboboxList class="w-[--reka-combobox-trigger-width]">
                            <ComboboxViewport>
                                <ComboboxEmpty> 无可选目标班级 </ComboboxEmpty>
                                <ComboboxItem
                                    v-for="t in transferTargets"
                                    :key="t.value"
                                    :value="String(t.value)"
                                >
                                    {{ t.courseName }} · {{ t.label }}
                                </ComboboxItem>
                            </ComboboxViewport>
                        </ComboboxList>
                    </Combobox>
                    <div
                        v-if="transferPreviewLoading"
                        class="text-xs text-muted-foreground"
                    >
                        正在核对课时余额…
                    </div>
                    <div
                        v-else-if="transferPreview"
                        class="rounded-md border bg-muted/40 p-2 text-xs"
                    >
                        <template v-if="transferPreview.same_course">
                            同课程转班，课时余额归属不变。
                        </template>
                        <template v-else>
                            跨课程转班：将结转
                            <span
                                class="font-medium tabular-nums"
                                :class="
                                    transferPreview.lessons_to_move < 0
                                        ? 'text-destructive'
                                        : ''
                                "
                            >
                                {{ transferPreview.lessons_to_move }}
                            </span>
                            节课次到「{{
                                transferPreview.to_class.course_name
                            }}」（现金来源逐笔保留，退费口径不变）。
                        </template>
                    </div>
                    <p v-else class="text-xs text-muted-foreground">
                        选择目标班级后显示课时余额结转预览。
                    </p>
                </div>
                <div class="grid gap-2">
                    <Label for="effective-on">生效日期</Label>
                    <Input
                        id="effective-on"
                        v-model="transferEffectiveOn"
                        type="date"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="transfer-note">备注</Label>
                    <Textarea
                        id="transfer-note"
                        v-model="transferNote"
                        rows="2"
                        placeholder="转班原因 / 备注"
                    />
                </div>
            </div>
            <DialogFooter>
                <Button variant="outline" @click="transferring = null">
                    取消
                </Button>
                <Button
                    :disabled="transferTarget === '0'"
                    @click="submitTransfer"
                >
                    <ArrowRightLeft class="size-4" /> 确认转班
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- 停课对话框 -->
    <Dialog :open="showSuspendDialog" @update:open="showSuspendDialog = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>停课 · {{ courseClass.name }}</DialogTitle>
            </DialogHeader>
            <div class="space-y-4">
                <div class="grid gap-2">
                    <Label for="suspend-started-on">停课开始日期</Label>
                    <Input
                        id="suspend-started-on"
                        v-model="suspendStartedOn"
                        type="date"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="suspend-reason">停课原因（留痕）</Label>
                    <Input
                        id="suspend-reason"
                        v-model="suspendReason"
                        placeholder="如：教师外出培训 / 场地维修"
                    />
                </div>
                <p class="text-xs text-muted-foreground">
                    停课期间时段视为释放，可被其他班级占用；复课时将重新校验教师/教室冲突。
                </p>
            </div>
            <DialogFooter>
                <Button variant="outline" @click="showSuspendDialog = false">
                    取消
                </Button>
                <Button
                    variant="destructive"
                    class="gap-1"
                    @click="submitSuspend"
                >
                    <Pause class="size-4" /> 确认停课
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- 安排代课对话框 -->
    <Dialog
        :open="showSubstitutionDialog"
        @update:open="showSubstitutionDialog = $event"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>安排代课 · {{ courseClass.name }}</DialogTitle>
            </DialogHeader>
            <div class="space-y-4">
                <div class="grid gap-2">
                    <Label for="substitution-date">上课日期</Label>
                    <Input
                        id="substitution-date"
                        v-model="substitutionDate"
                        type="date"
                    />
                    <p class="text-xs text-muted-foreground">
                        只能为班级课表内的日期安排代课。
                    </p>
                </div>
                <div class="grid gap-2">
                    <Label>代课教师</Label>
                    <Combobox
                        :model-value="substitutionTeacherId"
                        @update:model-value="
                            substitutionTeacherId = String($event ?? '0')
                        "
                    >
                        <ComboboxAnchor class="w-full">
                            <ComboboxInput
                                placeholder="选择教师"
                                class="h-9"
                                :display-value="
                                    (v) => {
                                        const hit = substituteTeachers.find(
                                            (t) => String(t.value) === v,
                                        );
                                        return hit ? hit.label : '选择教师';
                                    }
                                "
                            />
                        </ComboboxAnchor>
                        <ComboboxList class="w-[--reka-combobox-trigger-width]">
                            <ComboboxViewport>
                                <ComboboxEmpty>无可选教师</ComboboxEmpty>
                                <ComboboxItem
                                    v-for="t in substituteTeachers"
                                    :key="t.value"
                                    :value="String(t.value)"
                                >
                                    {{ t.label }}
                                </ComboboxItem>
                            </ComboboxViewport>
                        </ComboboxList>
                    </Combobox>
                </div>
                <div class="grid gap-2">
                    <Label for="substitution-note">备注</Label>
                    <Input
                        id="substitution-note"
                        v-model="substitutionNote"
                        placeholder="如：原教师外出培训"
                    />
                </div>
                <p class="text-xs text-muted-foreground">
                    同一天重复安排将覆盖更新；代课不影响班级任课教师与学员考勤。
                </p>
            </div>
            <DialogFooter>
                <Button
                    variant="outline"
                    @click="showSubstitutionDialog = false"
                >
                    取消
                </Button>
                <Button
                    :disabled="substitutionTeacherId === '0'"
                    @click="submitSubstitution"
                >
                    <UserCog class="size-4" /> 确认代课
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
