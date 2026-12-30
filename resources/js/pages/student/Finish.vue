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
import { Input } from '@/components/ui/input';
import type { BreadcrumbItem } from '@/types';

interface PreflightItem {
    type: string;
    label: string;
    count: number;
    href?: string;
    details?: Record<string, unknown>[];
}

interface BalanceRow {
    course_id: number;
    course_name: string;
    lessons: number;
    cash_lessons: number;
    noncash_lessons: number;
    cash_amount: number;
}

const props = defineProps<{
    student: {
        id: number;
        name: string;
        parent_name: string | null;
    };
    preflight: {
        blocked: boolean;
        blockers: PreflightItem[];
        warnings: PreflightItem[];
        balances: BalanceRow[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '学员管理', href: '/admin/students' },
            { title: '学员结课', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const form = useForm({
    confirm: false,
    remark: '',
});

const submit = () => {
    form.post(`/admin/students/${props.student.id}/finish`);
};
</script>

<template>
    <Head title="学员结课" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    学员结课离校
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ student.name }}（家长：{{
                        student.parent_name ?? '—'
                    }}）· 结课后推导为「离校」，重新报名即自动复课
                </p>
            </div>
            <Link href="/admin/students">
                <Button variant="outline" size="sm">
                    <ArrowLeft class="mr-2 h-4 w-4" />
                    返回学员列表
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

        <!-- 余额构成 -->
        <Card v-if="preflight.balances.length > 0">
            <CardHeader>
                <CardTitle class="text-base">保留余额构成</CardTitle>
            </CardHeader>
            <CardContent class="space-y-2 text-sm">
                <div
                    v-for="row in preflight.balances"
                    :key="row.course_id"
                    class="flex items-center justify-between rounded-md border px-3 py-2"
                >
                    <span class="font-medium">{{ row.course_name }}</span>
                    <span class="text-muted-foreground tabular-nums">
                        {{ row.lessons }} 节（现金 {{ row.cash_lessons }} /
                        非现金 {{ row.noncash_lessons }}）· 现金权益 ¥{{
                            row.cash_amount
                        }}
                    </span>
                </div>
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
                    所有在读报名逐条结算置「已结课」（不代收欠款，欠费须先缴清）；
                    剩余课次保留在课次账，不生成结课余额台账（对应课程结课时再补录）。
                    结课后该学员推导为「离校」，重新报名即自动复课。
                </p>
                <label class="flex items-center gap-2 text-sm">
                    <Checkbox
                        :model-value="form.confirm"
                        name="confirm"
                        @update:model-value="form.confirm = $event === true"
                    />
                    我已确认欠款与待补课均已处理完毕，理解结课不可逆
                </label>
                <div class="max-w-72">
                    <Input
                        v-model="form.remark"
                        placeholder="结课备注（选填）"
                    />
                </div>
                <Button
                    :disabled="
                        preflight.blocked || form.processing || !form.confirm
                    "
                    variant="destructive"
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
                            : '确认执行学员结课'
                    }}
                </Button>
            </CardContent>
        </Card>
    </div>
</template>
