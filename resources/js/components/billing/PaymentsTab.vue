<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import OpeningCreditDialog from '@/components/billing/OpeningCreditDialog.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { PaymentListEntry } from '@/types';

const props = defineProps<{
    classId: number;
    courseId: number;
    courseName: string;
    payments: PaymentListEntry[];
    canManageOperations: boolean;
}>();

const openingCreditOpen = ref(false);

const statusBadgeClass: Record<string, string> = {
    paid: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400',
    pending:
        'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-400',
    refunded:
        'bg-gray-200 text-gray-600 dark:bg-muted dark:text-muted-foreground',
};

const methodBadgeClass: Record<string, string> = {
    cash: 'bg-blue-100 text-blue-700 dark:bg-blue-950/50 dark:text-blue-400',
    wechat: 'bg-green-100 text-green-700 dark:bg-green-950/50 dark:text-green-400',
    alipay: 'bg-sky-100 text-sky-700 dark:bg-sky-950/50 dark:text-sky-400',
    bank: 'bg-violet-100 text-violet-700 dark:bg-violet-950/50 dark:text-violet-400',
    carry: 'bg-gray-200 text-gray-600',
};
</script>

<template>
    <Card>
        <CardContent class="p-6">
            <div class="mb-3 flex items-center justify-between">
                <span class="text-sm font-medium">缴费记录</span>
                <div v-if="canManageOperations" class="flex items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        @click="openingCreditOpen = true"
                    >
                        补录课次
                    </Button>
                    <Link
                        :href="`/admin/billing/payments/create?course_class_id=${classId}`"
                    >
                        <Button size="sm" class="gap-1">
                            <Plus class="size-4" /> 新增缴费
                        </Button>
                    </Link>
                </div>
            </div>

            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>学员</TableHead>
                        <TableHead>课次</TableHead>
                        <TableHead>金额</TableHead>
                        <TableHead>方式</TableHead>
                        <TableHead>日期</TableHead>
                        <TableHead>状态</TableHead>
                        <TableHead></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="payments.length === 0">
                        <TableCell
                            colspan="7"
                            class="h-20 text-center text-muted-foreground"
                        >
                            本班暂无缴费记录
                        </TableCell>
                    </TableRow>
                    <TableRow v-for="payment in payments" :key="payment.id">
                        <TableCell class="font-medium">
                            {{ payment.student.name }}
                        </TableCell>
                        <TableCell class="tabular-nums">
                            {{ payment.lessons_purchased }} 节
                        </TableCell>
                        <TableCell class="tabular-nums">
                            ¥{{ payment.final_amount.toFixed(2) }}
                        </TableCell>
                        <TableCell>
                            <span
                                class="rounded px-1.5 py-0.5 text-xs"
                                :class="
                                    methodBadgeClass[payment.payment_method]
                                "
                            >
                                {{ payment.payment_method_label }}
                            </span>
                        </TableCell>
                        <TableCell class="tabular-nums">
                            {{ payment.payment_date }}
                        </TableCell>
                        <TableCell>
                            <span
                                class="rounded px-1.5 py-0.5 text-xs"
                                :class="statusBadgeClass[payment.status]"
                            >
                                {{ payment.status_label }}
                            </span>
                        </TableCell>
                        <TableCell class="text-right">
                            <Link
                                :href="`/admin/billing/payments/${payment.id}`"
                                class="text-xs text-primary hover:underline"
                            >
                                详情
                            </Link>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <OpeningCreditDialog
                v-model:open="openingCreditOpen"
                :class-id="classId"
                :course-id="courseId"
                :course-name="courseName"
                :students="
                    payments
                        .filter(
                            (payment, index, self) =>
                                self.findIndex(
                                    (p) => p.student.id === payment.student.id,
                                ) === index,
                        )
                        .map((payment) => ({
                            id: payment.student.id,
                            name: payment.student.name,
                        }))
                "
            />
        </CardContent>
    </Card>
</template>
