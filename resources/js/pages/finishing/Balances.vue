<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRightLeft, Banknote } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

interface BalanceRow {
    id: number;
    student_id: number;
    student_name: string | null;
    class_name: string | null;
    level: string;
    lessons: number;
    cash_lessons: number;
    noncash_lessons: number;
    carry_lessons: number;
    gift_lessons: number;
    cash_amount: number;
    status: string;
    target: string | null;
    refund_voucher_no: string | null;
    refund_amount: number | null;
    handled_by: string | null;
    handled_at: string | null;
    remark: string | null;
}

defineProps<{
    course: {
        id: number;
        name: string;
        finished_at: string | null;
    };
    balances: BalanceRow[];
    targetClasses: { id: number; label: string }[];
    refundMethods: { value: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '课程管理', href: '/admin/courses' },
            { title: '结课余额台账', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const today = () => new Date().toISOString().slice(0, 10);

const transferOpen = ref(false);
const transferTarget = ref<BalanceRow | null>(null);
const transferForm = useForm({
    target_class_id: '',
    remark: '',
});

const refundOpen = ref(false);
const refundTarget = ref<BalanceRow | null>(null);
const refundForm = useForm({
    refund_method: 'cash',
    refund_date: today(),
    remark: '',
});

const statusLabel: Record<string, string> = {
    pending: '待处置',
    transferred: '已转入',
    refunded: '已退费',
    void: '已作废',
};

const statusClass: Record<string, string> = {
    pending: 'bg-amber-100 text-amber-700',
    transferred: 'bg-blue-100 text-blue-700',
    refunded: 'bg-emerald-100 text-emerald-700',
    void: 'bg-gray-200 text-gray-600',
};

const openTransfer = (row: BalanceRow) => {
    transferTarget.value = row;
    transferForm.reset();
    transferOpen.value = true;
};

const submitTransfer = () => {
    if (transferTarget.value === null) {
        return;
    }
    transferForm.post(
        `/admin/finish-balances/${transferTarget.value.id}/transfer`,
        {
            onSuccess: () => {
                transferOpen.value = false;
            },
        },
    );
};

const openRefund = (row: BalanceRow) => {
    refundTarget.value = row;
    refundForm.reset();
    refundForm.refund_date = today();
    refundOpen.value = true;
};

const submitRefund = () => {
    if (refundTarget.value === null) {
        return;
    }
    refundForm.post(`/admin/finish-balances/${refundTarget.value.id}/refund`, {
        onSuccess: () => {
            refundOpen.value = false;
        },
    });
};
</script>

<template>
    <Head title="结课余额台账" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    结课余额台账
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ course.name }} · {{ course.finished_at ?? '—' }} 结课 ·
                    {{ balances.length }} 条台账
                </p>
            </div>
            <Link :href="`/admin/courses/${course.id}`">
                <Button variant="outline" size="sm">
                    <ArrowLeft class="mr-2 h-4 w-4" />
                    返回课程详情
                </Button>
            </Link>
        </div>

        <Card>
            <CardContent class="space-y-1 text-sm text-muted-foreground">
                <p>
                    结课剩余课时进入台账待处置：<strong>转入</strong>其他课程新班（全部课次随行保留）或
                    <strong>退费</strong>（按实购课次 ×
                    原单价计算可退金额；赠送课次只冲正不退）。
                </p>
                <p>
                    <strong>不可退课次</strong
                    >＝优惠赠送（实付超出原单价可购的部分）。补录结转是本系统之前的
                    实收，照常可退；标记<strong>「全赠送」</strong>的行可退金额为
                    ¥0，但全部课次仍可转入新班。
                </p>
                <p>
                    处置不可重复；台账与余额不一致时请先运行
                    <code>course-finish:reconcile-balances</code>。
                </p>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">台账列表</CardTitle>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>学员</TableHead>
                            <TableHead>来源班</TableHead>
                            <TableHead>课次（可退/赠送）</TableHead>
                            <TableHead>可退金额</TableHead>
                            <TableHead>状态</TableHead>
                            <TableHead>处置详情</TableHead>
                            <TableHead class="text-right">操作</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="balances.length === 0">
                            <TableCell
                                :colspan="7"
                                class="h-24 text-center text-muted-foreground"
                            >
                                暂无台账
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="row in balances" :key="row.id">
                            <TableCell class="font-medium">{{
                                row.student_name
                            }}</TableCell>
                            <TableCell>{{ row.class_name ?? '—' }}</TableCell>
                            <TableCell class="tabular-nums">
                                <div>
                                    {{ row.lessons }}（{{ row.cash_lessons }}/{{
                                        row.noncash_lessons
                                    }}）
                                </div>
                                <div
                                    v-if="
                                        row.carry_lessons > 0 &&
                                        row.gift_lessons > 0
                                    "
                                    class="text-xs text-muted-foreground"
                                >
                                    赠送 {{ row.gift_lessons }} 节 · 结转
                                    {{ row.carry_lessons }} 节（均不可退）
                                </div>
                                <div
                                    v-else-if="row.carry_lessons > 0"
                                    class="text-xs text-muted-foreground"
                                >
                                    含结转
                                    {{ row.carry_lessons }} 节（无实收不可退）
                                </div>
                                <div
                                    v-else-if="row.gift_lessons > 0"
                                    class="text-xs text-muted-foreground"
                                >
                                    含赠送 {{ row.gift_lessons }} 节（不可退）
                                </div>
                            </TableCell>
                            <TableCell class="tabular-nums">
                                <template v-if="row.cash_lessons === 0">
                                    <span
                                        class="rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground"
                                        >全赠送</span
                                    >
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        ¥{{ row.cash_amount }}（不可退现）
                                    </span>
                                </template>
                                <template v-else>
                                    ¥{{ row.cash_amount }}
                                </template>
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded px-1.5 py-0.5 text-xs"
                                    :class="statusClass[row.status]"
                                >
                                    {{ statusLabel[row.status] ?? row.status }}
                                </span>
                            </TableCell>
                            <TableCell
                                class="max-w-72 truncate text-xs text-muted-foreground"
                            >
                                <template v-if="row.status === 'transferred'">
                                    转入 {{ row.target }}
                                </template>
                                <template v-else-if="row.status === 'refunded'">
                                    凭证 {{ row.refund_voucher_no }} ¥{{
                                        row.refund_amount
                                    }}
                                </template>
                                <template v-else>—</template>
                                <span v-if="row.handled_at" class="block">
                                    {{ row.handled_at }} {{ row.handled_by }}
                                </span>
                            </TableCell>
                            <TableCell class="text-right">
                                <div
                                    v-if="row.status === 'pending'"
                                    class="flex justify-end gap-2"
                                >
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="openTransfer(row)"
                                    >
                                        <ArrowRightLeft class="mr-1 h-4 w-4" />
                                        转入
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="openRefund(row)"
                                    >
                                        <Banknote class="mr-1 h-4 w-4" />
                                        退费
                                    </Button>
                                </div>
                                <span
                                    v-else
                                    class="text-xs text-muted-foreground"
                                    >已处置</span
                                >
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <Dialog :open="transferOpen" @update:open="transferOpen = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>余额转入目标班级</DialogTitle>
                    <DialogDescription>
                        {{ transferTarget?.student_name }} 的
                        {{ transferTarget?.lessons }}
                        节结课余额将全额转入目标课程班级，
                        可退口径随行保留（转入后仍按实购课次计算可退金额）。
                    </DialogDescription>
                </DialogHeader>
                <div class="space-y-4">
                    <div class="space-y-2">
                        <Label>目标班级</Label>
                        <NativeSelect v-model="transferForm.target_class_id">
                            <NativeSelectOption
                                v-for="cls in targetClasses"
                                :key="cls.id"
                                :value="String(cls.id)"
                                :selected="
                                    transferForm.target_class_id ===
                                    String(cls.id)
                                "
                            >
                                {{ cls.label }}
                            </NativeSelectOption>
                        </NativeSelect>
                        <p
                            v-if="transferForm.errors.target_class_id"
                            class="text-sm text-destructive"
                        >
                            {{ transferForm.errors.target_class_id }}
                        </p>
                    </div>
                    <div class="space-y-2">
                        <Label>备注</Label>
                        <Input
                            v-model="transferForm.remark"
                            placeholder="选填"
                        />
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="transferOpen = false"
                        >取消</Button
                    >
                    <Button
                        :disabled="
                            transferForm.processing ||
                            !transferForm.target_class_id
                        "
                        @click="submitTransfer"
                    >
                        确认转入
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog :open="refundOpen" @update:open="refundOpen = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>结课余额退费</DialogTitle>
                    <DialogDescription>
                        <template v-if="refundTarget?.cash_lessons === 0">
                            {{ refundTarget?.student_name }} 的
                            {{ refundTarget?.lessons }}
                            节全部为优惠赠送课次——退费不会产生现金退款，仅作废该
                            {{ refundTarget?.lessons }}
                            节赠送课次。如需保留课次请改用「转入」。
                        </template>
                        <template v-else>
                            {{ refundTarget?.student_name }}：可退
                            {{ refundTarget?.cash_lessons }} 节 ¥{{
                                refundTarget?.cash_amount
                            }}
                            退现金；赠送
                            {{ refundTarget?.noncash_lessons }} 节只冲正不退款。
                        </template>
                    </DialogDescription>
                </DialogHeader>
                <div class="space-y-4">
                    <div class="space-y-2">
                        <Label>退款方式</Label>
                        <NativeSelect v-model="refundForm.refund_method">
                            <NativeSelectOption
                                v-for="method in refundMethods"
                                :key="method.value"
                                :value="method.value"
                                :selected="
                                    refundForm.refund_method === method.value
                                "
                            >
                                {{ method.label }}
                            </NativeSelectOption>
                        </NativeSelect>
                    </div>
                    <div class="space-y-2">
                        <Label>退款日期</Label>
                        <Input v-model="refundForm.refund_date" type="date" />
                        <p
                            v-if="refundForm.errors.refund_date"
                            class="text-sm text-destructive"
                        >
                            {{ refundForm.errors.refund_date }}
                        </p>
                    </div>
                    <div class="space-y-2">
                        <Label>备注</Label>
                        <Input v-model="refundForm.remark" placeholder="选填" />
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="refundOpen = false"
                        >取消</Button
                    >
                    <Button
                        :disabled="refundForm.processing"
                        variant="destructive"
                        @click="submitRefund"
                    >
                        确认退费
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
