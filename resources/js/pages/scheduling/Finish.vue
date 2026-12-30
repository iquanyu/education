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
import type { BreadcrumbItem } from '@/types';

interface PreflightItem {
    type: string;
    label: string;
    count: number;
    href?: string;
    details?: Record<string, unknown>[];
}

const props = defineProps<{
    classInfo: {
        id: number;
        name: string;
        course_name: string | null;
        lesson_price: number;
        class_dates: string[];
    };
    preflight: {
        blocked: boolean;
        blockers: PreflightItem[];
        warnings: PreflightItem[];
        preview: {
            class_name: string;
            settled_students: number;
            voided_schedules: number;
            pending_balance_students: number;
        };
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '班级管理', href: '/admin/classes' },
            { title: '班级结课', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const form = useForm({
    confirm: false,
});

const submit = () => {
    form.post(`/admin/classes/${props.classInfo.id}/finish`);
};
</script>

<template>
    <Head title="班级结课" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">班级结课</h1>
                <p class="text-sm text-muted-foreground">
                    {{ classInfo.name }}（{{ classInfo.course_name ?? '—' }}）·
                    ¥{{ classInfo.lesson_price }}/节 · 课表
                    {{ classInfo.class_dates.length }} 天 ·
                    结课后课程保持开课中，可继续建新班
                </p>
            </div>
            <Link :href="`/admin/classes/${classInfo.id}`">
                <Button variant="outline" size="sm">
                    <ArrowLeft class="mr-2 h-4 w-4" />
                    返回班级详情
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
                    <span class="text-sm">{{ blocker.label }}</span>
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
                    class="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm dark:border-amber-900 dark:bg-amber-950/40"
                >
                    {{ warning.label }}
                </div>
            </CardContent>
        </Card>

        <!-- 结算预览 -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">单班清算预览</CardTitle>
            </CardHeader>
            <CardContent class="grid grid-cols-2 gap-4 md:grid-cols-4">
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">本班结算学员</p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ preflight.preview.settled_students }}
                    </p>
                </div>
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">作废课表</p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ preflight.preview.voided_schedules }} 节
                    </p>
                </div>
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">生成结课余额</p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ preflight.preview.pending_balance_students }}
                        人（class 级）
                    </p>
                </div>
                <div class="rounded-md border p-3">
                    <p class="text-xs text-muted-foreground">同课程其他班</p>
                    <p class="text-xl font-semibold">不受影响</p>
                </div>
            </CardContent>
        </Card>

        <!-- 执行 -->
        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <ShieldAlert class="h-4 w-4" />
                    执行班级结课
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-4">
                <p class="text-sm text-muted-foreground">
                    本班全部在读报名结算置「已结课」；剩余课次生成 class
                    级结课余额
                    （可转入下期班/退现金/对账作废）；本班课表截断保留已点名日期、开放停课区间关闭；
                    班级转「已结课」后考勤/补课/报名/编辑均只读。该操作不可逆。
                </p>
                <label class="flex items-center gap-2 text-sm">
                    <Checkbox
                        :model-value="form.confirm"
                        name="confirm"
                        @update:model-value="form.confirm = $event === true"
                    />
                    我已确认考勤、补课、月缴均已处理完毕，理解班级结课不可逆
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
                            : '确认执行班级结课'
                    }}
                </Button>
            </CardContent>
        </Card>
    </div>
</template>
