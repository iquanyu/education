<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Banknote,
    BellRing,
    CalendarClock,
    ClipboardCopy,
    Phone,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import PhoneLink from '@/components/PhoneLink.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

interface OverdueEntry {
    student_id: number;
    student_name: string;
    parent_name: string | null;
    parent_phone: string | null;
    overdue_days: number;
    class_id: number;
    class_name: string;
    course_name: string;
    lesson_price: number;
    paid_amount: number;
    lesson_credit: number;
    billable_lessons: number;
    past_attended: number;
    leave_before: number;
    unmarked_past: number;
    future_sched: number;
    already_covered: number;
    opening_lessons: number;
    unpaid_amount: number;
    billing_mode: string;
    installment_overdue_amount: number;
    settlement_lessons: number;
    settlement_amount: number;
    payment_status: string;
    enrolled_at: string | null;
    reminder_count: number;
    last_reminded_at: string | null;
    promised_due_date: string | null;
}

interface OverdueStats {
    total_unpaid_amount: number;
    total_settlement_amount: number;
    total_overdue_count: number;
    overdue_by_credit: Record<string, number>;
}

const props = defineProps<{
    overdue: OverdueEntry[];
    statistics: OverdueStats;
    filters: { keyword: string | null };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '欠费名单', href: '/admin/billing/overdue' },
        ] satisfies BreadcrumbItem[],
    },
});

const filterState = reactive({
    keyword: props.filters.keyword ?? '',
});

const applyFilter = () => {
    router.get(
        '/admin/billing/overdue',
        { keyword: filterState.keyword || undefined },
        { preserveState: true },
    );
};

// 催费：remind 留痕 / extend 展期 / clipboard 复制文案
const reminderTarget = ref<OverdueEntry | null>(null);
const reminderMode = ref<'remind' | 'extend'>('remind');
const reminderForm = reactive({
    note: '',
    promised_due_date: '',
});

const openReminder = (row: OverdueEntry, mode: 'remind' | 'extend') => {
    reminderTarget.value = row;
    reminderMode.value = mode;
    reminderForm.note = '';
    reminderForm.promised_due_date = '';
};

const submitReminder = () => {
    if (reminderTarget.value === null) {
        return;
    }

    router.post(
        reminderMode.value === 'remind'
            ? '/admin/billing/reminders/remind'
            : '/admin/billing/reminders/extend',
        {
            student_id: reminderTarget.value.student_id,
            course_class_id: reminderTarget.value.class_id,
            note: reminderForm.note || undefined,
            ...(reminderMode.value === 'extend'
                ? { promised_due_date: reminderForm.promised_due_date }
                : {}),
        },
        {
            preserveState: true,
            onSuccess: () => {
                reminderTarget.value = null;
            },
        },
    );
};

const copyClipboardText = async (row: OverdueEntry) => {
    const response = await fetch(
        `/admin/billing/reminders/clipboard?student_id=${row.student_id}&course_class_id=${row.class_id}`,
        {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        },
    );
    const payload = (await response.json()) as { text: string };
    await navigator.clipboard.writeText(payload.text);
};
</script>

<template>
    <Head title="欠费名单" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1 class="flex items-center gap-2 text-lg font-semibold">
                <AlertTriangle class="size-5 text-amber-500" />
                欠费名单
            </h1>
        </div>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">欠费人数</div>
                    <div class="text-2xl font-bold tabular-nums">
                        {{ statistics.total_overdue_count }}
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">应收合计</div>
                    <div
                        class="text-2xl font-bold text-destructive tabular-nums"
                    >
                        ¥{{ statistics.total_unpaid_amount.toFixed(2) }}
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">
                        按已上课结算合计
                    </div>
                    <div class="text-2xl font-bold tabular-nums">
                        ¥{{ statistics.total_settlement_amount.toFixed(2) }}
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">欠次分布</div>
                    <div class="mt-1 space-y-0.5 text-xs">
                        <div
                            v-for="(
                                count, label
                            ) in statistics.overdue_by_credit"
                            :key="label"
                            class="flex justify-between"
                        >
                            <span>{{ label }}</span>
                            <span class="font-medium tabular-nums">{{
                                count
                            }}</span>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardContent class="p-4">
                <div class="max-w-xs space-y-1">
                    <Label>学员姓名</Label>
                    <Input
                        v-model="filterState.keyword"
                        placeholder="搜索学员..."
                        @keyup.enter="applyFilter"
                    />
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>学员</TableHead>
                            <TableHead>班级</TableHead>
                            <TableHead>课次余额</TableHead>
                            <TableHead>口径拆解</TableHead>
                            <TableHead>月缴逾期</TableHead>
                            <TableHead>结算口径</TableHead>
                            <TableHead>催费</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="overdue.length === 0">
                            <TableCell
                                colspan="7"
                                class="h-24 text-center text-muted-foreground"
                            >
                                没有欠费学员
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="row in overdue" :key="row.student_id">
                            <TableCell>
                                <div class="font-medium">
                                    {{ row.student_name }}
                                </div>
                                <div
                                    class="flex items-center gap-1 text-xs text-muted-foreground"
                                >
                                    <Phone class="size-3" />
                                    {{ row.parent_name || '—' }}
                                </div>
                                <div class="flex items-center gap-1.5 text-xs">
                                    <PhoneLink
                                        compact
                                        :phone="row.parent_phone"
                                    />
                                    <span
                                        v-if="row.overdue_days > 0"
                                        class="rounded px-1.5 py-0.5 text-[11px] tabular-nums"
                                        :class="
                                            row.overdue_days >= 30
                                                ? 'bg-red-100 text-red-700 dark:bg-red-950/50 dark:text-red-400'
                                                : 'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-400'
                                        "
                                    >
                                        逾期 {{ row.overdue_days }} 天
                                    </span>
                                </div>
                            </TableCell>
                            <TableCell>
                                <div>{{ row.class_name }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ row.course_name }} · 已缴 ¥{{
                                        row.paid_amount.toFixed(2)
                                    }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <span
                                    class="font-medium tabular-nums"
                                    :class="
                                        row.lesson_credit < 0
                                            ? 'text-destructive'
                                            : ''
                                    "
                                >
                                    {{ row.lesson_credit }}
                                </span>
                            </TableCell>
                            <TableCell class="text-xs">
                                <div v-if="row.billing_mode === 'lessons'">
                                    购课轨 · 已缴覆盖
                                    {{ row.already_covered }} 节
                                </div>
                                <template v-else>
                                    <div>
                                        已上 {{ row.past_attended }} · 请假
                                        {{ row.leave_before }} · 未点名
                                        {{ row.unmarked_past }}
                                    </div>
                                    <div class="text-muted-foreground">
                                        已缴覆盖 {{ row.already_covered }} 节
                                        <span v-if="row.opening_lessons > 0">
                                            · 补录
                                            {{ row.opening_lessons }} 节
                                        </span>
                                    </div>
                                </template>
                            </TableCell>
                            <TableCell>
                                <span
                                    v-if="row.installment_overdue_amount > 0"
                                    class="text-destructive tabular-nums"
                                >
                                    ¥{{
                                        row.installment_overdue_amount.toFixed(
                                            2,
                                        )
                                    }}
                                </span>
                                <span v-else class="text-muted-foreground">
                                    —
                                </span>
                            </TableCell>
                            <TableCell>
                                <div
                                    v-if="row.settlement_lessons > 0"
                                    class="tabular-nums"
                                >
                                    {{ row.settlement_lessons }} 节 · ¥{{
                                        row.settlement_amount.toFixed(2)
                                    }}
                                </div>
                                <span v-else class="text-muted-foreground">
                                    —
                                </span>
                                <div
                                    v-if="row.unpaid_amount > 0"
                                    class="text-xs font-medium text-destructive"
                                >
                                    应收 ¥{{ row.unpaid_amount.toFixed(2) }}
                                </div>
                            </TableCell>
                            <TableCell>
                                <div
                                    v-if="row.reminder_count > 0"
                                    class="mb-1 text-xs text-muted-foreground"
                                >
                                    已催 {{ row.reminder_count }} 次
                                    <span v-if="row.promised_due_date">
                                        · 承诺
                                        {{ row.promised_due_date }}
                                    </span>
                                </div>
                                <TooltipProvider :delay-duration="200">
                                    <div class="flex gap-1">
                                        <Tooltip>
                                            <TooltipTrigger as-child>
                                                <Link
                                                    :href="`/admin/billing/payments/create?student_id=${row.student_id}&course_class_id=${row.class_id}`"
                                                >
                                                    <Button
                                                        size="sm"
                                                        aria-label="去缴费，结清欠课"
                                                    >
                                                        <Banknote
                                                            class="h-4 w-4"
                                                        />
                                                    </Button>
                                                </Link>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                去缴费（结清欠课）
                                            </TooltipContent>
                                        </Tooltip>
                                        <Tooltip>
                                            <TooltipTrigger as-child>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    @click="
                                                        copyClipboardText(row)
                                                    "
                                                >
                                                    <ClipboardCopy
                                                        class="h-4 w-4"
                                                    />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                复制催缴文案
                                            </TooltipContent>
                                        </Tooltip>
                                        <Tooltip>
                                            <TooltipTrigger as-child>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    @click="
                                                        openReminder(
                                                            row,
                                                            'remind',
                                                        )
                                                    "
                                                >
                                                    <BellRing class="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                记录催缴（留痕）
                                            </TooltipContent>
                                        </Tooltip>
                                        <Tooltip>
                                            <TooltipTrigger as-child>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    @click="
                                                        openReminder(
                                                            row,
                                                            'extend',
                                                        )
                                                    "
                                                >
                                                    <CalendarClock
                                                        class="h-4 w-4"
                                                    />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                展期（承诺还款日）
                                            </TooltipContent>
                                        </Tooltip>
                                    </div>
                                </TooltipProvider>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <Dialog
            :open="reminderTarget !== null"
            :key="reminderTarget?.student_id ?? 'none'"
            @update:open="
                (value: boolean) => {
                    if (!value) reminderTarget = null;
                }
            "
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {{
                            reminderMode === 'remind'
                                ? '记录催缴'
                                : '展期（承诺还款日）'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{ reminderTarget?.student_name }} ·
                        {{ reminderTarget?.class_name }}
                    </DialogDescription>
                </DialogHeader>
                <div class="space-y-4">
                    <div v-if="reminderMode === 'extend'" class="space-y-2">
                        <Label>承诺还款日</Label>
                        <Input
                            v-model="reminderForm.promised_due_date"
                            type="date"
                        />
                    </div>
                    <div class="space-y-2">
                        <Label>备注</Label>
                        <Textarea
                            v-model="reminderForm.note"
                            placeholder="沟通记录（可选）"
                            rows="3"
                            maxlength="500"
                        />
                    </div>
                    <div class="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            @click="reminderTarget = null"
                        >
                            取消
                        </Button>
                        <Button @click="submitReminder()">保存</Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
