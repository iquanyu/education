<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    CalendarCheck,
    CheckCircle2,
    Clock,
    GraduationCap,
    UserCheck,
    UserPlus,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Card, CardContent } from '@/components/ui/card';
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

interface TypeMeta {
    label: string;
    icon: LucideIcon;
    /** 卡片图标底色 */
    soft: string;
    dot: string;
    text: string;
}

const typeMeta: Record<string, TypeMeta> = {
    attendance: {
        label: '漏点名',
        icon: Clock,
        soft: 'bg-red-100 dark:bg-red-950/50',
        dot: 'bg-red-500',
        text: 'text-red-600 dark:text-red-400',
    },
    trial: {
        label: '试听待确认',
        icon: UserCheck,
        soft: 'bg-blue-100 dark:bg-blue-950/50',
        dot: 'bg-blue-500',
        text: 'text-blue-600 dark:text-blue-400',
    },
    payment: {
        label: '待缴费',
        icon: AlertTriangle,
        soft: 'bg-amber-100 dark:bg-amber-950/50',
        dot: 'bg-amber-500',
        text: 'text-amber-600 dark:text-amber-400',
    },
    makeup: {
        label: '补课',
        icon: CalendarCheck,
        soft: 'bg-violet-100 dark:bg-violet-950/50',
        dot: 'bg-violet-500',
        text: 'text-violet-600 dark:text-violet-400',
    },
    expiring: {
        label: '即将结课',
        icon: GraduationCap,
        soft: 'bg-emerald-100 dark:bg-emerald-950/50',
        dot: 'bg-emerald-500',
        text: 'text-emerald-600 dark:text-emerald-400',
    },
    exam: {
        label: '待录成绩',
        icon: UserPlus,
        soft: 'bg-cyan-100 dark:bg-cyan-950/50',
        dot: 'bg-cyan-500',
        text: 'text-cyan-600 dark:text-cyan-400',
    },
};

const fallbackMeta: TypeMeta = {
    label: '其他',
    icon: CheckCircle2,
    soft: 'bg-muted',
    dot: 'bg-muted-foreground',
    text: 'text-muted-foreground',
};

const meta = (type: string): TypeMeta => typeMeta[type] ?? fallbackMeta;

const summaryCards = computed(() =>
    Object.keys(typeMeta).map((type) => ({
        type,
        count: props.summary[type] ?? 0,
        ...typeMeta[type]!,
    })),
);

const total = computed(() => props.summary.total ?? 0);

// 点击分类卡筛选列表；再点一次取消
const activeFilter = ref<string | null>(null);

const toggleFilter = (type: string) => {
    const count = props.summary[type] ?? 0;
    if (count === 0) return;
    activeFilter.value = activeFilter.value === type ? null : type;
};

const filteredTodos = computed(() =>
    activeFilter.value === null
        ? props.todos
        : props.todos.filter((todo) => todo.type === activeFilter.value),
);
</script>

<template>
    <Head title="待办中心" />

    <div class="space-y-6 p-6">
        <div class="flex items-end justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">待办中心</h1>
                <p
                    class="flex items-center gap-2 text-sm text-muted-foreground"
                >
                    {{
                        total > 0
                            ? `共 ${total} 项待处理`
                            : '当前没有需要处理的事项'
                    }}
                    <span
                        v-if="activeFilter !== null"
                        class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-xs"
                    >
                        筛选：{{ meta(activeFilter).label }}
                        <button
                            type="button"
                            class="text-muted-foreground hover:text-foreground"
                            aria-label="取消筛选"
                            @click="activeFilter = null"
                        >
                            ×
                        </button>
                    </span>
                </p>
            </div>
        </div>

        <!-- 分类概览：点击筛选待办列表 -->
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <button
                v-for="card in summaryCards"
                :key="card.type"
                type="button"
                class="rounded-xl border bg-card text-left transition-all"
                :class="[
                    activeFilter === card.type
                        ? 'border-transparent ring-2 ring-ring'
                        : 'hover:border-foreground/25',
                    card.count === 0 ? 'opacity-60' : '',
                ]"
                :aria-pressed="activeFilter === card.type"
                :disabled="card.count === 0"
                @click="toggleFilter(card.type)"
            >
                <div class="flex items-center gap-3 p-4">
                    <div
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg"
                        :class="[card.soft, card.text]"
                    >
                        <component :is="card.icon" class="size-4.5" />
                    </div>
                    <div class="min-w-0">
                        <p
                            class="text-xl font-semibold tabular-nums"
                            :class="card.count > 0 ? card.text : ''"
                        >
                            {{ card.count }}
                        </p>
                        <p class="truncate text-xs text-muted-foreground">
                            {{ card.label }}
                        </p>
                    </div>
                </div>
            </button>
        </div>

        <!-- 待办列表 -->
        <Card>
            <CardContent class="p-0">
                <div
                    v-if="filteredTodos.length === 0"
                    class="flex flex-col items-center gap-2 py-16 text-muted-foreground"
                >
                    <div
                        class="flex size-12 items-center justify-center rounded-full bg-muted"
                    >
                        <CheckCircle2 class="size-6 text-emerald-500" />
                    </div>
                    <p class="text-sm">全部处理完毕，没有待办事项</p>
                </div>
                <div v-else class="divide-y">
                    <Link
                        v-for="todo in filteredTodos"
                        :key="todo.id"
                        :href="todo.href"
                        class="group flex items-center gap-3 px-4 py-3 transition-colors hover:bg-muted/50"
                    >
                        <span
                            class="size-2 shrink-0 rounded-full"
                            :class="meta(todo.type).dot"
                        />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">
                                {{ todo.title }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ todo.description }}
                            </p>
                        </div>
                        <span
                            class="hidden shrink-0 rounded-md px-2 py-0.5 text-xs sm:inline-block"
                            :class="meta(todo.type).soft"
                            :style="{}"
                        >
                            <span :class="meta(todo.type).text">
                                {{ meta(todo.type).label }}
                            </span>
                        </span>
                        <ArrowRight
                            class="size-4 shrink-0 text-muted-foreground/50 transition-all group-hover:translate-x-0.5 group-hover:text-foreground"
                        />
                    </Link>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
