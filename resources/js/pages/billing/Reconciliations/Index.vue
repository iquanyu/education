<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Landmark, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Pagination from '@/components/Pagination.vue';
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
import type { BreadcrumbItem } from '@/types';

interface ReconciliationRow {
    id: number;
    name: string;
    date_from: string;
    date_to: string;
    source_filename: string | null;
    line_count: number;
    matched_count: number;
    unmatched_count: number;
    ignored_count: number;
    system_only_count: number;
    bank_total: number;
    matched_total: number;
    imported_by_name: string | null;
    created_at: string | null;
}

interface PaginatedReconciliations {
    data: ReconciliationRow[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}

defineProps<{
    reconciliations: PaginatedReconciliations;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '财务对账', href: '/admin/billing/reconciliations' },
        ] satisfies BreadcrumbItem[],
    },
});

const showDeleteDialog = ref(false);
const batchToDelete = ref<number | null>(null);

const removeBatch = (id: number) => {
    batchToDelete.value = id;
    showDeleteDialog.value = true;
};

const confirmDelete = () => {
    if (batchToDelete.value === null) {
        return;
    }

    router.delete(`/admin/billing/reconciliations/${batchToDelete.value}`);
    batchToDelete.value = null;
};

const formatAmount = (value: number) => `¥${value.toFixed(2)}`;
</script>

<template>
    <Head title="财务对账" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1 class="flex items-center gap-2 text-lg font-semibold">
                <Landmark class="size-5 text-muted-foreground" />
                财务对账
            </h1>
            <Link href="/admin/billing/reconciliations/create">
                <Button class="gap-1">
                    <Plus class="size-4" /> 导入流水
                </Button>
            </Link>
        </div>

        <Card>
            <CardContent class="p-0">
                <div
                    v-if="reconciliations.data.length === 0"
                    class="flex h-24 items-center justify-center text-sm text-muted-foreground"
                >
                    暂无对账批次——上传银行流水后即可自动匹配系统缴费单
                </div>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>名称</TableHead>
                            <TableHead>区间</TableHead>
                            <TableHead>流水</TableHead>
                            <TableHead>已匹配</TableHead>
                            <TableHead>未匹配</TableHead>
                            <TableHead>系统有银行无</TableHead>
                            <TableHead>银行合计</TableHead>
                            <TableHead>导入人</TableHead>
                            <TableHead class="text-right">操作</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="row in reconciliations.data"
                            :key="row.id"
                        >
                            <TableCell>
                                <Link
                                    :href="`/admin/billing/reconciliations/${row.id}`"
                                    class="font-medium hover:text-primary"
                                >
                                    {{ row.name }}
                                </Link>
                                <p
                                    v-if="row.source_filename"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ row.source_filename }}
                                </p>
                            </TableCell>
                            <TableCell class="text-sm whitespace-nowrap">
                                {{ row.date_from }} ~ {{ row.date_to }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ row.line_count }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ row.matched_count }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ row.unmatched_count }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ row.system_only_count }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatAmount(row.bank_total) }}
                            </TableCell>
                            <TableCell class="text-sm">
                                {{ row.imported_by_name || '—' }}
                                <p
                                    v-if="row.created_at"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ row.created_at }}
                                </p>
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                    >
                                        <Link
                                            :href="`/admin/billing/reconciliations/${row.id}`"
                                        >
                                            查看
                                        </Link>
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        @click="removeBatch(row.id)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <Pagination
            :current-page="reconciliations.current_page"
            :last-page="reconciliations.last_page"
            :from="reconciliations.from"
            :to="reconciliations.to"
            :total="reconciliations.total"
            :links="reconciliations.links"
        />
    </div>

    <ConfirmDialog
        v-model:open="showDeleteDialog"
        title="确认删除对账批次"
        description="确定删除该对账批次？导入流水将一并删除。"
        confirm-text="删除"
        variant="destructive"
        :icon="Trash2"
        @confirm="confirmDelete"
    />
</template>
