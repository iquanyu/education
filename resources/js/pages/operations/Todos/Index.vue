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
    /** 选中态描边（分类色） */
    ring: string;
    /** 选中态浅底 */
    selBg: string;
}

const typeMeta: Record<string, TypeMeta> = {
    attendance: {
        label: '漏点名',
        icon: Clock,
        soft: 'bg-red-100 dark:bg-red-950/50',
        dot: 'bg-red-500',
        text: 'text-red-600 dark:text-red-400',
        ring: 'ring-red-500/60',
        selBg: 'bg-red-50 dark:bg-red-950/30',
    },
    trial: {
        label: '试听待确认',
        icon: UserCheck,
        soft: 'bg-blue-100 dark:bg-blue-950/50',
        dot: 'bg-blue-500',
        text: 'text-blue-600 dark:text-blue-400',
        ring: 'ring-blue-500/60',
        selBg: 'bg-blue-50 dark:bg-blue-950/30',
    },
    payment: {
        label: '待缴费',
        icon: AlertTriangle,
        soft: 'bg-amber-100 dark:bg-amber-950/50',
        dot: 'bg-amber-500',
        text: 'text-amber-600 dark:text-amber-400',
        ring: 'ring-amber-500/60',
        selBg: 'bg-amber-50 dark:bg-amber-950/30',
    },
    makeup: {
        label: '补课',
        icon: CalendarCheck,
        soft: 'bg-violet-100 dark:bg-violet-950/50',
        dot: 'bg-violet-500',
        text: 'text-violet-600 dark:text-violet-400',
        ring: 'ring-violet-500/60',
        selBg: 'bg-violet-50 dark:bg-violet-950/30',
    },
    expiring: {
        label: '即将结课',
        icon: GraduationCap,
        soft: 'bg-emerald-100 dark:bg-emerald-950/50',
        dot: 'bg-emerald-500',
        text: 'text-emerald-600 dark:text-emerald-400',
        ring: 'ring-emerald-500/60',
        selBg: 'bg-emerald-50 dark:bg-emerald-950/30',
    },
    exam: {
        label: '待录成绩',
        icon: UserPlus,
        soft: 'bg-cyan-100 dark:bg-cyan-950/50',
        dot: 'bg-cyan-500',
        text: 'text-cyan-600 dark:text-cyan-400',
        ring: 'ring-cyan-500/60',
        selBg: 'bg-cyan-50 dark:bg-cyan-950/30',
    },
};

const fallbackMeta: TypeMeta = {
    label: '其他',
    icon: CheckCircle2,
    soft: 'bg-muted',
    dot: 'bg-muted-foreground',
    text: 'text-muted-foreground',
    ring: 'ring-ring',
    selBg: 'bg-muted/40',
};

const meta = (type: string): TypeMeta => typeMeta[type] ?? fallbackMeta;

const cardOf = (type: string) => ({
    type,
    count: props.summary[type] ?? 0,
    ...typeMeta[type]!,
});

// 主行·活跃催办：漏点名 / 待缴费 / 即将结课（生产数据高频，有人在等/日期驱动）
const primaryCards = ['attendance', 'payment', 'expiring'].map(cardOf);
// 次行·低频安排：试听待确认 / 补课 / 待录成绩（生产数据恒 0 或周期性，机制保留但降位）
const secondaryCards = ['trial', 'makeup', 'exam'].map(cardOf);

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

/** 列表按分类分组（概览卡顺序）；未知类型归入「其他」兜底组 */
const groupedTodos = computed(() => {
    const known = Object.keys(typeMeta);
    const groups: { type: string; meta: TypeMeta; todos: TodoItem[] }[] = [];
    for (const type of [...known, 'other']) {
        const meta_ = type === 'other' ? fallbackMeta : typeMeta[type]!;
        const todos =
            type === 'other'
                ? filteredTodos.value.filter(
                      (todo) => !known.includes(todo.type),
                  )
                : filteredTodos.value.filter((todo) => todo.type === type);
        if (todos.length > 0) {
            groups.push({ type, meta: meta_, todos });
        }
    }
    return groups;
});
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
                    <template v-if="total > 0">
                        共
                        <span
                            class="text-base font-semibold text-foreground tabular-nums"
                            >{{ total }}</span
                        >
                        项待处理
                    </template>
                    <template v-else>当前没有需要处理的事项</template>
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

        <!-- 主行·催办类：点击筛选待办列表 -->
        <div class="grid grid-cols-3 gap-3">
            <button
                v-for="card in primaryCards"
                :key="card.type"
                type="button"
                class="group rounded-xl border bg-card p-4 text-left transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md"
                :class="[
                    activeFilter === card.type
                        ? `border-transparent ring-2 ${card.ring} ${card.selBg}`
                        : 'hover:border-foreground/25',
                    card.count === 0 ? 'pointer-events-none opacity-45' : '',
                ]"
                :aria-pressed="activeFilter === card.type"
                :disabled="card.count === 0"
                @click="toggleFilter(card.type)"
            >
                <div class="flex items-center justify-between">
                    <div
                        class="flex size-10 items-center justify-center rounded-lg transition-transform group-hover:scale-105"
                        :class="[card.soft, card.text]"
                    >
                        <component :is="card.icon" class="size-5" />
                    </div>
                    <ArrowRight
                        class="size-4 text-muted-foreground/0 transition-colors group-hover:text-muted-foreground"
                    />
                </div>
                <p
                    class="mt-3 text-2xl leading-none font-semibold tabular-nums"
                    :class="
                        card.count > 0 ? card.text : 'text-muted-foreground'
                    "
                >
                    {{ card.count }}
                </p>
                <p class="mt-1.5 truncate text-xs text-muted-foreground">
                    {{ card.label }}
                </p>
            </button>
        </div>

        <!-- 次行·安排类：hairline 细条（与仪表盘次要指标条同款） -->
        <div
            class="grid grid-cols-1 gap-px overflow-hidden rounded-xl border bg-border sm:grid-cols-3"
        >
            <button
                v-for="card in secondaryCards"
                :key="card.type"
                type="button"
                class="flex items-center gap-3 bg-card px-4 py-3 text-left transition-colors hover:bg-muted/50"
                :class="[
                    activeFilter === card.type
                        ? `${card.selBg} ring-2 ring-inset ${card.ring}`
                        : '',
                    card.count === 0 ? 'pointer-events-none opacity-45' : '',
                ]"
                :aria-pressed="activeFilter === card.type"
                :disabled="card.count === 0"
                @click="toggleFilter(card.type)"
            >
                <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-lg"
                    :class="[card.soft, card.text]"
                >
                    <component :is="card.icon" class="size-4" />
                </span>
                <p
                    class="text-lg leading-none font-semibold tabular-nums"
                    :class="
                        card.count > 0 ? card.text : 'text-muted-foreground'
                    "
                >
                    {{ card.count }}
                </p>
                <p class="truncate text-xs text-muted-foreground">
                    {{ card.label }}
                </p>
            </button>
        </div>

        <!-- 待办列表 -->
        <Card>
            <CardContent class="p-0">
                <div
                    v-if="filteredTodos.length === 0"
                    class="flex flex-col items-center gap-3 py-16 text-muted-foreground"
                >
                    <div
                        class="flex size-14 items-center justify-center rounded-full bg-emerald-100 dark:bg-emerald-950/50"
                    >
                        <CheckCircle2 class="size-7 text-emerald-500" />
                    </div>
                    <div class="text-center">
                        <p class="text-sm font-medium text-foreground">
                            全部处理完毕
                        </p>
                        <p class="mt-0.5 text-xs">
                            {{
                                activeFilter !== null
                                    ? `「${meta(activeFilter).label}」没有待处理事项`
                                    : '当前没有需要处理的事项'
                            }}
                        </p>
                    </div>
                </div>
                <div v-else class="divide-y">
                    <section v-for="group in groupedTodos" :key="group.type">
                        <div
                            class="flex items-center gap-2.5 bg-muted/40 px-4 py-2.5"
                        >
                            <span
                                class="flex size-6 shrink-0 items-center justify-center rounded-md"
                                :class="[group.meta.soft, group.meta.text]"
                            >
                                <component
                                    :is="group.meta.icon"
                                    class="size-3.5"
                                />
                            </span>
                            <span class="text-sm font-medium">
                                {{ group.meta.label }}
                            </span>
                            <span
                                class="rounded-full bg-muted px-1.5 py-0.5 text-xs text-muted-foreground tabular-nums"
                            >
                                {{ group.todos.length }}
                            </span>
                        </div>
                        <ul class="divide-y">
                            <li v-for="todo in group.todos" :key="todo.id">
                                <Link
                                    :href="todo.href"
                                    class="group flex items-center gap-3 px-4 py-2.5 pl-5 transition-colors hover:bg-muted/50"
                                >
                                    <span
                                        class="size-1.5 shrink-0 rounded-full"
                                        :class="group.meta.dot"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium">
                                            {{ todo.title }}
                                        </p>
                                        <p
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            {{ todo.description }}
                                        </p>
                                    </div>
                                    <ArrowRight
                                        class="size-4 shrink-0 text-muted-foreground/50 transition-all group-hover:translate-x-0.5 group-hover:text-foreground"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
