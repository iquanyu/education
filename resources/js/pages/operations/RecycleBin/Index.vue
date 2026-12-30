<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { RotateCcw, Trash2 } from '@lucide/vue';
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

interface RecycleItem {
    type: string;
    type_label: string;
    id: number;
    name: string;
    subtitle: string | null;
    deleted_at: string;
}

defineProps<{
    items: RecycleItem[];
    counts: Record<string, number>;
    types: { value: string; label: string }[];
    filters: { type?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '回收站', href: '/admin/recycle-bin' },
        ] satisfies BreadcrumbItem[],
    },
});

const currentType = (type?: string) => type ?? 'all';

const switchType = (type: string) => {
    router.get(
        '/admin/recycle-bin',
        { type: type !== 'all' ? type : undefined },
        { preserveState: true },
    );
};

const restore = (item: RecycleItem) => {
    router.post('/admin/recycle-bin/restore', {
        type: item.type,
        id: item.id,
    });
};
</script>

<template>
    <Head title="回收站" />

    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">回收站</h1>
            <p class="text-sm text-muted-foreground">
                软删除记录统一查看与恢复（共 {{ counts.all ?? 0 }} 条）
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <button
                class="rounded border px-3 py-1.5 text-sm"
                :class="
                    currentType(filters.type) === 'all'
                        ? 'bg-primary text-primary-foreground'
                        : 'hover:bg-muted'
                "
                @click="switchType('all')"
            >
                全部（{{ counts.all ?? 0 }}）
            </button>
            <button
                v-for="type in types"
                :key="type.value"
                class="rounded border px-3 py-1.5 text-sm"
                :class="
                    currentType(filters.type) === type.value
                        ? 'bg-primary text-primary-foreground'
                        : 'hover:bg-muted'
                "
                @click="switchType(type.value)"
            >
                {{ type.label }}（{{ counts[type.value] ?? 0 }}）
            </button>
        </div>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>类型</TableHead>
                            <TableHead>名称</TableHead>
                            <TableHead>补充信息</TableHead>
                            <TableHead>删除时间</TableHead>
                            <TableHead class="text-right">操作</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="items.length === 0">
                            <TableCell
                                :colspan="5"
                                class="h-24 text-center text-muted-foreground"
                            >
                                <div
                                    class="flex flex-col items-center gap-2 py-4"
                                >
                                    <Trash2 class="h-8 w-8 opacity-30" />
                                    回收站是空的
                                </div>
                            </TableCell>
                        </TableRow>
                        <TableRow
                            v-for="item in items"
                            :key="`${item.type}-${item.id}`"
                        >
                            <TableCell>
                                {{ item.type_label }}
                            </TableCell>
                            <TableCell class="font-medium">{{
                                item.name
                            }}</TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ item.subtitle ?? '—' }}
                            </TableCell>
                            <TableCell
                                class="text-muted-foreground tabular-nums"
                            >
                                {{ item.deleted_at }}
                            </TableCell>
                            <TableCell class="text-right">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="restore(item)"
                                >
                                    <RotateCcw class="mr-2 h-4 w-4" />
                                    恢复
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
