<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, BookOpen, GraduationCap, History, User } from '@lucide/vue';
import {
    CategoryScale,
    Chart as ChartJS,
    Filler,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import { computed, ref } from 'vue';
import { Line } from 'vue-chartjs';
import { Badge } from '@/components/ui/badge';
import OpeningCreditDialog from '@/components/billing/OpeningCreditDialog.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Empty,
    EmptyContent,
    EmptyDescription,
    EmptyHeader,
    EmptyMedia,
    EmptyTitle,
} from '@/components/ui/empty';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    Filler,
    Tooltip,
    Legend,
);

interface ExamResultRow {
    exam_id: number;
    exam_name: string;
    exam_display_name: string;
    exam_date: string;
    exam_type: string;
    score: string;
    total_score: string;
    percentage: number;
    grade_label: string;
    trend: string;
    remark: string | null;
}

const props = defineProps<{
    student: {
        id: number;
        name: string;
        gender: string | null;
        birth_date: string | null;
        age: number | null;
        school_name: string | null;
        grade: string | null;
        class_name: string | null;
        community_name: string | null;
        address: string | null;
        parent_name: string | null;
        parent_phone: string | null;
        parent_relation: string | null;
        source: string;
        remark: string | null;
        tag: string;
    };
    enrollments: {
        id: number;
        course_class_id: number;
        class_name: string;
        course_name: string;
        payment_status: string;
        status: string;
        status_value: string;
        enrolled_at: string | null;
        dropped_at: string | null;
        attendance?: { present: number; leave: number; makeup: number };
    }[];
    credits: {
        course_id: number;
        course_name: string;
        lesson_credit: number;
        has_active: boolean;
    }[];
    creditLedgers: {
        id: number;
        type: string;
        lessons_delta: number;
        remark: string | null;
        created_at: string;
        course_name: string;
        class_name: string | null;
    }[];
    examResults: ExamResultRow[];
    customTags?: { id: number; name: string }[];
    enrolledCourses?: { id: number; name: string }[];
    referrals?: {
        referred_by: { id: number; name: string } | null;
        referred: { id: number; name: string }[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '学员管理', href: '/admin/students' },
            { title: '学员详情', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const page = usePage();
const canManageOperations = computed(() => {
    const role = (page.props.auth.user as { role?: string } | undefined)?.role;
    return role === 'admin' || role === 'staff';
});

// 补录课次（老仓学员详情同款入口：学员锁定 + 选课程）
const openingCreditOpen = ref(false);
const hasEnrolledCourses = computed(
    () => (props.enrolledCourses ?? []).length > 0,
);

const activeEnrollments = computed(() =>
    props.enrollments.filter((e) => e.status_value === 'active'),
);
const pastEnrollments = computed(() =>
    props.enrollments.filter((e) => e.status_value !== 'active'),
);
// 在读课次 vs 结课后余额分开统计：结课学员的余额是待处置资产
// （可退费/结转新班），混进「剩余课次」会误读为还能继续上课
const activeCredits = computed(() => props.credits.filter((c) => c.has_active));
const finishedCredits = computed(() =>
    props.credits.filter((c) => !c.has_active),
);
const totalCredit = computed(() =>
    activeCredits.value.reduce((sum, c) => sum + c.lesson_credit, 0),
);
const finishedCreditTotal = computed(() =>
    finishedCredits.value.reduce((sum, c) => sum + c.lesson_credit, 0),
);

// 与后端 LedgerType 枚举一一对应（app/Domain/Billing/Data/LedgerType.php）
const ledgerTypeLabels: Record<string, string> = {
    opening: '期初补录',
    purchase: '缴费入账',
    consume: '上课扣减',
    adjust: '人工调整',
    carry: '转班结转',
    refund: '退费扣回',
    expire: '过期核销',
};

const trendData = computed(() => ({
    labels: props.examResults.map((row) => row.exam_date),
    datasets: [
        {
            label: '得分率',
            data: props.examResults.map((row) => row.percentage),
            borderColor: '#3b82f6',
            backgroundColor: (ctx: {
                chart: { chartArea?: { top: number; bottom: number } };
            }) => {
                const area = ctx.chart.chartArea;
                if (!area) return 'rgba(59, 130, 246, 0.12)';
                const { ctx: c } = ctx.chart as unknown as {
                    ctx: CanvasRenderingContext2D;
                };
                const g = c.createLinearGradient(0, area.top, 0, area.bottom);
                g.addColorStop(0, 'rgba(59, 130, 246, 0.26)');
                g.addColorStop(1, 'rgba(59, 130, 246, 0.02)');
                return g;
            },
            tension: 0.4,
            pointRadius: 0,
            pointHoverRadius: 4,
            borderWidth: 2,
            fill: true,
        },
    ],
}));

const trendOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: 'rgba(24, 24, 27, 0.92)',
            padding: 10,
            cornerRadius: 8,
            displayColors: false,
        },
    },
    scales: {
        x: {
            grid: { display: false },
            border: { display: false },
            ticks: { color: '#a1a1aa', font: { size: 11 } },
        },
        y: {
            min: 0,
            max: 100,
            grid: { color: 'rgba(161, 161, 170, 0.15)' },
            border: { display: false },
            ticks: {
                color: '#a1a1aa',
                font: { size: 11 },
                callback: (value: string | number) => `${value}%`,
            },
        },
    },
};

const trendLabel = (trend: string): string => {
    const labels: Record<string, string> = {
        up: '上升',
        down: '下降',
        stable: '持平',
    };

    return labels[trend] ?? '—';
};

const trendClass = (trend: string): string => {
    const classes: Record<string, string> = {
        up: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
        down: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
        stable: 'bg-muted text-muted-foreground',
    };

    return classes[trend] ?? classes.stable;
};

const profileRows = computed(() => [
    { label: '性别', value: props.student.gender ?? '—' },
    { label: '出生日期', value: props.student.birth_date ?? '—' },
    {
        label: '年龄',
        value: props.student.age !== null ? `${props.student.age} 岁` : '—',
    },
    { label: '就读学校', value: props.student.school_name ?? '—' },
    {
        label: '年级班级',
        value:
            [
                props.student.grade,
                props.student.class_name
                    ? `${props.student.class_name}班`
                    : null,
            ]
                .filter(Boolean)
                .join(' ') || '—',
    },
    { label: '所在小区', value: props.student.community_name ?? '—' },
    { label: '住址', value: props.student.address ?? '—' },
    {
        label: '家长',
        value:
            [props.student.parent_name, props.student.parent_relation]
                .filter(Boolean)
                .join(' · ') || '—',
    },
    {
        label: '联系电话',
        value: props.student.parent_phone ?? '—',
        tel: props.student.parent_phone,
    },
    {
        label: '转介绍',
        value:
            props.referrals &&
            (props.referrals.referred_by || props.referrals.referred.length > 0)
                ? [
                      props.referrals.referred_by
                          ? `由 ${props.referrals.referred_by.name} 介绍`
                          : null,
                      props.referrals.referred.length > 0
                          ? `介绍了 ${props.referrals.referred.map((r) => r.name).join('、')}`
                          : null,
                  ]
                      .filter(Boolean)
                      .join('；')
                : '—',
    },
    { label: '备注', value: props.student.remark ?? '—' },
]);
</script>

<template>
    <Head :title="`学员详情 - ${student.name}`" />

    <div class="space-y-6 p-6">
        <!-- 头部：操作栏（与班级详情页同款） -->
        <div class="flex items-center justify-end">
            <div class="flex flex-wrap gap-2">
                <Link href="/admin/students">
                    <Button variant="outline" size="sm" class="gap-1">
                        <ArrowLeft class="size-4" /> 返回学员列表
                    </Button>
                </Link>
                <Button
                    v-if="canManageOperations && hasEnrolledCourses"
                    size="sm"
                    class="gap-1"
                    @click="openingCreditOpen = true"
                >
                    补录课次
                </Button>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div
                    class="flex h-12 w-12 items-center justify-center rounded-full bg-primary/10"
                >
                    <User class="h-6 w-6 text-primary" />
                </div>
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ student.name }}
                    </h1>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                        <Badge variant="secondary">{{ student.tag }}</Badge>
                        <Badge
                            v-for="ctag in customTags ?? []"
                            :key="ctag.id"
                            class="bg-primary/10 text-primary hover:bg-primary/10"
                        >
                            {{ ctag.name }}
                        </Badge>
                        <span
                            v-if="student.grade"
                            class="text-sm text-muted-foreground"
                        >
                            {{ student.grade
                            }}{{
                                student.class_name
                                    ? ` ${student.class_name}`
                                    : ''
                            }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
        <!-- 概览统计 -->
        <div
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border bg-border"
        >
            <div class="bg-card p-3.5">
                <p class="text-xs text-muted-foreground">
                    {{
                        activeCredits.length === 0 && finishedCredits.length > 0
                            ? '结课后余额（待处置）'
                            : '剩余课次'
                    }}
                </p>
                <p
                    class="mt-0.5 text-lg font-semibold tabular-nums"
                    :class="totalCredit < 0 ? 'text-red-600' : ''"
                >
                    {{
                        activeCredits.length === 0 && finishedCredits.length > 0
                            ? finishedCreditTotal
                            : totalCredit
                    }}
                    <span class="text-xs font-normal text-muted-foreground">
                        节
                    </span>
                </p>
                <p
                    v-if="activeCredits.length > 0"
                    class="mt-0.5 truncate text-xs text-muted-foreground"
                >
                    <span
                        v-for="(credit, index) in activeCredits"
                        :key="credit.course_id"
                    >
                        {{ index > 0 ? ' · ' : '' }}{{ credit.course_name }}
                        <span
                            :class="
                                credit.lesson_credit < 0 ? 'text-red-600' : ''
                            "
                            >{{ credit.lesson_credit }}</span
                        >
                    </span>
                </p>
                <p
                    v-if="
                        activeCredits.length === 0 && finishedCredits.length > 0
                    "
                    class="mt-0.5 truncate text-xs text-muted-foreground"
                >
                    在读课程暂无余额
                </p>
                <p
                    v-if="finishedCredits.length > 0"
                    class="mt-1 truncate text-xs text-muted-foreground"
                >
                    结课后余额：
                    <span
                        v-for="(credit, index) in finishedCredits"
                        :key="credit.course_id"
                    >
                        {{ index > 0 ? ' · ' : '' }}{{ credit.course_name }}
                        {{ credit.lesson_credit }} 节
                    </span>
                    <span class="text-muted-foreground/80">
                        （待退费或结转新班）
                    </span>
                </p>
            </div>
            <div class="bg-card p-3.5">
                <p class="text-xs text-muted-foreground">班级</p>
                <p class="mt-0.5 text-lg font-semibold tabular-nums">
                    {{ activeEnrollments.length }}
                    <span class="text-xs font-normal text-muted-foreground">
                        在读 ·
                    </span>
                    {{ enrollments.length }}
                    <span class="text-xs font-normal text-muted-foreground">
                        累计
                    </span>
                </p>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">档案</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                        <div
                            v-for="row in profileRows"
                            :key="row.label"
                            class="flex items-baseline justify-between gap-3 border-b pb-2 text-sm last:border-b-0 sm:border-b-0"
                        >
                            <dt class="shrink-0 text-muted-foreground">
                                {{ row.label }}
                            </dt>
                            <dd
                                class="min-w-0 truncate text-right font-medium"
                                :title="row.value"
                            >
                                <a
                                    v-if="row.tel"
                                    :href="`tel:${row.tel}`"
                                    class="tabular-nums hover:text-primary hover:underline"
                                >
                                    {{ row.value }}
                                </a>
                                <template v-else>{{ row.value }}</template>
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <BookOpen class="h-4 w-4" />
                        在读班级
                        <span class="text-sm font-normal text-muted-foreground">
                            {{ activeEnrollments.length }} 个
                        </span>
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <Empty v-if="activeEnrollments.length === 0" class="py-6">
                        <EmptyHeader>
                            <EmptyMedia
                                variant="icon"
                                class="bg-primary/10 text-primary"
                            >
                                <BookOpen class="size-5" />
                            </EmptyMedia>
                            <EmptyTitle>暂无在读班级</EmptyTitle>
                            <EmptyDescription>
                                报名班级后在此查看
                            </EmptyDescription>
                        </EmptyHeader>
                    </Empty>
                    <div v-else class="space-y-2">
                        <Link
                            v-for="enrollment in activeEnrollments"
                            :key="enrollment.id"
                            :href="`/admin/classes/${enrollment.course_class_id}`"
                            class="flex items-center justify-between gap-3 rounded-lg border p-3 transition-colors hover:bg-muted/50"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium">
                                    {{ enrollment.class_name }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ enrollment.course_name }}
                                    {{
                                        enrollment.enrolled_at
                                            ? ` · ${enrollment.enrolled_at} 报名`
                                            : ''
                                    }}
                                </p>
                            </div>
                            <Badge variant="outline">{{
                                enrollment.payment_status
                            }}</Badge>
                        </Link>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- 课次流水 -->
        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <BookOpen class="h-4 w-4" />
                    课次流水
                    <span class="text-sm font-normal text-muted-foreground">
                        近 {{ creditLedgers.length }} 条
                    </span>
                </CardTitle>
            </CardHeader>
            <CardContent class="p-0">
                <Empty v-if="creditLedgers.length === 0" class="py-10">
                    <EmptyHeader>
                        <EmptyMedia
                            variant="icon"
                            class="bg-primary/10 text-primary"
                        >
                            <BookOpen class="size-5" />
                        </EmptyMedia>
                        <EmptyTitle>暂无课次流水</EmptyTitle>
                        <EmptyDescription>
                            缴费入账与上课扣减会记录在这里
                        </EmptyDescription>
                    </EmptyHeader>
                </Empty>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>日期</TableHead>
                            <TableHead>类型</TableHead>
                            <TableHead>课程 / 班级</TableHead>
                            <TableHead class="text-right">变动</TableHead>
                            <TableHead>备注</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="ledger in creditLedgers"
                            :key="ledger.id"
                        >
                            <TableCell class="tabular-nums">{{
                                ledger.created_at
                            }}</TableCell>
                            <TableCell>{{
                                ledgerTypeLabels[ledger.type] ?? ledger.type
                            }}</TableCell>
                            <TableCell>
                                {{ ledger.course_name
                                }}<span
                                    v-if="ledger.class_name"
                                    class="text-xs text-muted-foreground"
                                >
                                    · {{ ledger.class_name }}</span
                                >
                            </TableCell>
                            <TableCell
                                class="text-right font-medium tabular-nums"
                            >
                                <span
                                    :class="
                                        ledger.lessons_delta >= 0
                                            ? 'text-emerald-600'
                                            : 'text-red-600'
                                    "
                                >
                                    {{
                                        ledger.lessons_delta >= 0
                                            ? `+${ledger.lessons_delta}`
                                            : ledger.lessons_delta
                                    }}
                                </span>
                            </TableCell>
                            <TableCell
                                class="max-w-[240px] truncate text-muted-foreground"
                            >
                                {{ ledger.remark || '—' }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <!-- 报名历史（含退班/结课） -->
        <Card v-if="pastEnrollments.length > 0">
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <History class="h-4 w-4" />
                    历史报名
                    <span class="text-sm font-normal text-muted-foreground">
                        {{ pastEnrollments.length }} 条
                    </span>
                </CardTitle>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>班级</TableHead>
                            <TableHead>课程</TableHead>
                            <TableHead>考勤（出勤/请假/补课）</TableHead>
                            <TableHead>报名状态</TableHead>
                            <TableHead>缴费状态</TableHead>
                            <TableHead>报名日期</TableHead>
                            <TableHead>退班日期</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="enrollment in pastEnrollments"
                            :key="enrollment.id"
                        >
                            <TableCell>
                                <Link
                                    :href="`/admin/classes/${enrollment.course_class_id}`"
                                    class="font-medium hover:underline"
                                >
                                    {{ enrollment.class_name }}
                                </Link>
                            </TableCell>
                            <TableCell>{{ enrollment.course_name }}</TableCell>
                            <TableCell
                                v-if="enrollment.attendance"
                                class="tabular-nums"
                            >
                                <span
                                    class="text-emerald-600 dark:text-emerald-400"
                                    >{{ enrollment.attendance.present }}</span
                                >
                                /
                                <span
                                    class="text-amber-600 dark:text-amber-400"
                                    >{{ enrollment.attendance.leave }}</span
                                >
                                /
                                <span
                                    class="text-blue-600 dark:text-blue-400"
                                    >{{ enrollment.attendance.makeup }}</span
                                >
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded px-1.5 py-0.5 text-xs"
                                    :class="
                                        enrollment.status_value === 'dropped'
                                            ? 'bg-muted text-muted-foreground'
                                            : 'bg-blue-100 text-blue-700 dark:bg-blue-950/50 dark:text-blue-400'
                                    "
                                >
                                    {{ enrollment.status }}
                                </span>
                            </TableCell>
                            <TableCell>{{
                                enrollment.payment_status
                            }}</TableCell>
                            <TableCell class="tabular-nums">{{
                                enrollment.enrolled_at || '—'
                            }}</TableCell>
                            <TableCell class="tabular-nums">{{
                                enrollment.dropped_at || '—'
                            }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <GraduationCap class="h-4 w-4" />
                    考试成绩
                    <span class="text-sm font-normal text-muted-foreground">
                        {{ examResults.length }} 条
                    </span>
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-6">
                <Empty v-if="examResults.length === 0" class="py-6">
                    <EmptyHeader>
                        <EmptyMedia
                            variant="icon"
                            class="bg-primary/10 text-primary"
                        >
                            <GraduationCap class="size-5" />
                        </EmptyMedia>
                        <EmptyTitle>暂无成绩记录</EmptyTitle>
                        <EmptyDescription>
                            考试成绩录入后在此展示趋势与明细
                        </EmptyDescription>
                    </EmptyHeader>
                </Empty>
                <template v-else>
                    <div class="h-56">
                        <Line :data="trendData" :options="trendOptions" />
                    </div>

                    <div class="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow class="bg-muted/50 hover:bg-muted/50">
                                    <TableHead class="font-semibold"
                                        >考试</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >日期</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >类型</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >成绩</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >得分率</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >等级</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >趋势</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >备注</TableHead
                                    >
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow
                                    v-for="row in [...examResults].reverse()"
                                    :key="row.exam_id"
                                >
                                    <TableCell class="font-medium">
                                        <Link
                                            :href="`/admin/exams/${row.exam_id}`"
                                            class="hover:underline"
                                        >
                                            {{ row.exam_display_name }}
                                        </Link>
                                    </TableCell>
                                    <TableCell class="tabular-nums">{{
                                        row.exam_date
                                    }}</TableCell>
                                    <TableCell>{{ row.exam_type }}</TableCell>
                                    <TableCell class="tabular-nums">
                                        <span class="font-semibold">{{
                                            row.score
                                        }}</span>
                                        <span class="text-muted-foreground">
                                            / {{ row.total_score }}</span
                                        >
                                    </TableCell>
                                    <TableCell class="tabular-nums"
                                        >{{ row.percentage }}%</TableCell
                                    >
                                    <TableCell>{{ row.grade_label }}</TableCell>
                                    <TableCell>
                                        <span
                                            class="rounded px-1.5 py-0.5 text-xs"
                                            :class="trendClass(row.trend)"
                                        >
                                            {{ trendLabel(row.trend) }}
                                        </span>
                                    </TableCell>
                                    <TableCell>{{
                                        row.remark || '—'
                                    }}</TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                </template>
            </CardContent>
        </Card>

        <!-- 补录课次：学员锁定 + 选课程（含已结课抵欠） -->
        <OpeningCreditDialog
            v-model:open="openingCreditOpen"
            :student="{ id: student.id, name: student.name }"
            :courses="enrolledCourses ?? []"
        />
    </div>
</template>
