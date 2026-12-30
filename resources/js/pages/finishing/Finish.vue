<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Ban,
    CheckCircle2,
    ShieldAlert,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

interface PreflightItem {
    type: string;
    label: string;
    count: number;
    href?: string;
    details?: Record<string, unknown>[];
}

interface StudentRow {
    student_id: number;
    student_name: string;
    class_name: string;
    billing_mode: string;
    balance_before: number;
    collection_lessons: number;
    collection_amount: number;
    balance_after: number;
    cash_amount: number;
    canceled_installments: number;
}

interface Preflight {
    blocked: boolean;
    blockers: PreflightItem[];
    warnings: PreflightItem[];
    preview: {
        current_month: string;
        settled_students: number;
        debt_settlement_amount: number;
        final_monthly_amount: number;
        collected_amount: number;
        carried_lessons: number;
        canceled_installments: number;
        balance_students: number;
        balance_cash_amount: number;
        pre_finished_balance_students: number;
        pre_finished_balance_lessons: number;
        pre_finished_balance_cash_amount: number;
        historical_debt_students: number;
        historical_debt_amount: number;
    };
}

const props = defineProps<{
    course: {
        id: number;
        name: string;
        lesson_price: number;
        total_lessons: number;
        status: string;
    };
    classes: {
        id: number;
        name: string;
        teacher_name: string | null;
        time_range: string;
        class_dates: string[];
        status: string;
    }[];
    preflight: Preflight;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '课程管理', href: '/admin/courses' },
            { title: '课程结课', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const form = useForm({
    confirm: false,
});

const submit = () => {
    form.post(`/admin/courses/${props.course.id}/finish`);
};
</script>

<template>
    <Head title="课程结课" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">课程结课</h1>
                <p class="text-sm text-muted-foreground">
                    {{ course.name }} · ¥{{ course.lesson_price }}/节 · 共
                    {{ course.total_lessons }} 节 · {{ classes.length }} 个班级
                </p>
            </div>
            <Link :href="`/admin/courses/${course.id}`">
                <Button variant="outline" size="sm">
                    <ArrowLeft class="mr-2 h-4 w-4" />
                    返回课程详情
                </Button>
            </Link>
        </div>

        <!-- 硬阻断 -->
        <Card v-if="preflight.blockers.length > 0" class="border-destructive">
            <CardHeader>
                <CardTitle
                    class="flex items-center gap-2 text-base text-destructive"
                >
                    <Ban class="h-4 w-4" />
                    结课阻断（{{ preflight.blockers.length }} 项，必须先处理）
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-3">
                <div
                    v-for="blocker in preflight.blockers"
                    :key="blocker.type"
                    class="flex items-center justify-between rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2"
                >
                    <span class="text-sm">
                        {{ blocker.label }}
                    </span>
                    <Link v-if="blocker.href" :href="blocker.href">
                        <Button size="sm" variant="outline">去处理</Button>
                    </Link>
                </div>
            </CardContent>
        </Card>

        <!-- 提示 -->
        <Card v-if="preflight.warnings.length > 0">
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <AlertTriangle class="h-4 w-4 text-amber-500" />
                    确认提示（{{ preflight.warnings.length }} 项，结课前请知悉）
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-3">
                <div
                    v-for="warning in preflight.warnings"
                    :key="warning.type"
                    class="flex items-center justify-between rounded-md border border-amber-300 bg-amber-50 px-3 py-2 dark:border-amber-900 dark:bg-amber-950/40"
                >
                    <span class="text-sm">{{ warning.label }}</span>
                    <Link v-if="warning.href" :href="warning.href">
                        <Button size="sm" variant="outline">查看</Button>
                    </Link>
                </div>
            </CardContent>
        </Card>

        <!-- 结算预览 -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">
                    结算预览（结算月 {{ preflight.preview.current_month }}）
                </CardTitle>
            </CardHeader>
            <CardContent class="grid grid-cols-2 gap-4 md:grid-cols-4">
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">结算学员</p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ preflight.preview.settled_students }}
                    </p>
                </div>
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">欠费补缴收款</p>
                    <p class="text-xl font-semibold tabular-nums">
                        ¥{{ preflight.preview.debt_settlement_amount }}
                    </p>
                </div>
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">月缴尾期收款</p>
                    <p class="text-xl font-semibold tabular-nums">
                        ¥{{ preflight.preview.final_monthly_amount }}
                    </p>
                </div>
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">合计收款</p>
                    <p class="text-xl font-semibold tabular-nums">
                        ¥{{ preflight.preview.collected_amount }}
                    </p>
                </div>
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">结转课时</p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ preflight.preview.carried_lessons }} 节
                    </p>
                </div>
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">作废月缴期数</p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ preflight.preview.canceled_installments }}
                    </p>
                </div>
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">
                        余额学员 / 现金权益
                    </p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ preflight.preview.balance_students }} 人 / ¥{{
                            preflight.preview.balance_cash_amount
                        }}
                    </p>
                </div>
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">历史欠款</p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ preflight.preview.historical_debt_students }} 人 /
                        ¥{{ preflight.preview.historical_debt_amount }}
                    </p>
                </div>
            </CardContent>
        </Card>

        <!-- 班级一览 -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base"
                    >参与班级（{{ classes.length }}）</CardTitle
                >
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>班级</TableHead>
                            <TableHead>教师</TableHead>
                            <TableHead>时段</TableHead>
                            <TableHead>课表</TableHead>
                            <TableHead>状态</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="cls in classes" :key="cls.id">
                            <TableCell class="font-medium">{{
                                cls.name
                            }}</TableCell>
                            <TableCell>{{ cls.teacher_name ?? '—' }}</TableCell>
                            <TableCell class="tabular-nums">{{
                                cls.time_range
                            }}</TableCell>
                            <TableCell
                                class="max-w-96 truncate text-xs text-muted-foreground"
                            >
                                {{ cls.class_dates.join('、') || '—' }}
                            </TableCell>
                            <TableCell>{{ cls.status }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <!-- 执行 -->
        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <ShieldAlert class="h-4 w-4" />
                    执行结课
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-4">
                <p class="text-sm text-muted-foreground">
                    结课后课程转为「已结课」、班级课表截断保留已点名日期、剩余课时进入结课余额待处置（转入/退费）。
                    该操作不可逆，请确认以上预览与提示。
                </p>
                <label class="flex items-center gap-2 text-sm">
                    <Checkbox
                        :model-value="form.confirm"
                        name="confirm"
                        @update:model-value="form.confirm = $event === true"
                    />
                    我已确认考勤、补课、月缴均已处理完毕，理解结课不可逆
                </label>
                <Button
                    :disabled="
                        preflight.blocked || form.processing || !form.confirm
                    "
                    @click="submit"
                >
                    <CheckCircle2
                        v-if="!preflight.blocked"
                        class="mr-2 h-4 w-4"
                    />
                    <Ban v-else class="mr-2 h-4 w-4" />
                    {{
                        preflight.blocked
                            ? '存在阻断项，不可结课'
                            : '确认执行结课'
                    }}
                </Button>
            </CardContent>
        </Card>
    </div>
</template>
