<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { BreadcrumbItem } from '@/types';

interface TodoItem {
    id: string;
    type: string;
    title: string;
    description: string;
    href: string;
}

const props = defineProps<{
    todos: TodoItem[];
    summary: Record<string, number>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '待办中心', href: '/admin/todos' },
        ] satisfies BreadcrumbItem[],
    },
});

const todoTypeLabels: Record<string, string> = {
    attendance: '漏点名',
    trial: '试听待确认',
    payment: '待缴费',
    makeup: '补课',
    expiring: '即将结课',
};

const todoBadgeClass: Record<string, string> = {
    attendance: 'bg-red-100 text-red-700',
    trial: 'bg-blue-100 text-blue-700',
    payment: 'bg-amber-100 text-amber-700',
    makeup: 'bg-violet-100 text-violet-700',
    expiring: 'bg-emerald-100 text-emerald-700',
};

const summaryCards = computed(() =>
    Object.entries(todoTypeLabels).map(([type, label]) => ({
        type,
        label,
        count: props.summary[type] ?? 0,
        badgeClass: todoBadgeClass[type] ?? 'bg-gray-100',
    })),
);
</script>

<template>
    <Head title="待办中心" />

    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">待办中心</h1>
            <p class="text-sm text-muted-foreground">
                共 {{ summary.total ?? 0 }} 项待处理
            </p>
        </div>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-6">
            <Card v-for="card in summaryCards" :key="card.type">
                <CardContent class="p-4 text-center">
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ card.count }}
                    </p>
                    <span
                        class="rounded px-1.5 py-0.5 text-xs"
                        :class="card.badgeClass"
                    >
                        {{ card.label }}
                    </span>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardContent class="p-0">
                <div
                    v-if="todos.length === 0"
                    class="py-12 text-center text-muted-foreground"
                >
                    暂无待办
                </div>
                <div
                    v-for="todo in todos"
                    :key="todo.id"
                    class="flex items-center justify-between border-b px-4 py-3 last:border-b-0 hover:bg-muted/50"
                >
                    <div>
                        <p class="text-sm font-medium">{{ todo.title }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ todo.description }}
                        </p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span
                            class="rounded px-1.5 py-0.5 text-xs"
                            :class="todoBadgeClass[todo.type] ?? 'bg-gray-100'"
                        >
                            {{ todoTypeLabels[todo.type] ?? todo.type }}
                        </span>
                        <Link
                            :href="todo.href"
                            class="text-sm text-blue-600 hover:underline"
                        >
                            去处理
                        </Link>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
