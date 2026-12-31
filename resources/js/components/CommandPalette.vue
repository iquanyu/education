<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { useDebounceFn, useEventListener } from '@vueuse/core';
import { computed, ref } from 'vue';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { navigationGroups } from '@/lib/navigation';

/**
 * ⌘K 全局命令面板（Kokonut Command Palette 的 Vue 重写）：
 * 页面跳转（与侧边栏同源 lib/navigation）+ 快捷操作 + 学员/班级/课程实体搜索（/admin/search）。
 * ↑↓ 导航、Enter 跳转、Esc 关闭。
 */

interface SearchRow {
    type: string;
    id: number;
    title: string;
    subtitle: string;
    href: string;
}

interface PaletteItem {
    id: string;
    title: string;
    subtitle?: string;
    href: string;
}

const page = usePage();
const role = computed(
    () => (page.props.auth.user?.role as string | undefined) ?? '',
);
const canManageOperations = computed(
    () => role.value === 'admin' || role.value === 'staff',
);

const open = ref(false);

const openFromTrigger = () => {
    open.value = true;
};

// SSR 防护：window 监听只在客户端注册（本组件挂在布局上，SSR 渲染每个页面）
if (typeof window !== 'undefined') {
    useEventListener(window, 'command-palette:open', openFromTrigger);

    useEventListener(window, 'keydown', (event: KeyboardEvent) => {
        if (
            event.key.toLowerCase() === 'k' &&
            (event.metaKey || event.ctrlKey)
        ) {
            event.preventDefault();
            open.value = !open.value;
        }
    });
}
const query = ref('');
const searchResults = ref<SearchRow[]>([]);
const searchLoading = ref(false);
const activeIndex = ref(0);

// 页面跳转项（侧边栏同源）
const navItems = computed<PaletteItem[]>(() => {
    const groups = navigationGroups(canManageOperations.value);

    return groups
        .flatMap((group) => group.items)
        .map((item) => ({
            id: `nav-${item.title}`,
            title: item.title,
            href: item.href as string,
        }));
});

// 快捷操作
const quickActions = computed<PaletteItem[]>(() => [
    {
        id: 'action-new-payment',
        title: '新建缴费',
        href: '/admin/billing/payments/create',
    },
    { id: 'action-roll-call', title: '今日点名', href: '/admin/attendance' },
    ...(canManageOperations.value
        ? [
              {
                  id: 'action-new-student',
                  title: '新增学员',
                  href: '/admin/students/create',
              },
          ]
        : []),
]);

// 实体搜索结果
const entityItems = computed<PaletteItem[]>(() =>
    searchResults.value.map((row) => ({
        id: `${row.type}-${row.id}`,
        title: row.title,
        subtitle: row.subtitle,
        href: row.href,
    })),
);

const queryLower = computed(() => query.value.trim().toLowerCase());

const filteredNav = computed<PaletteItem[]>(() => {
    if (queryLower.value === '') {
        return navItems.value;
    }

    return navItems.value.filter((item) =>
        item.title.toLowerCase().includes(queryLower.value),
    );
});

const filteredActions = computed<PaletteItem[]>(() => {
    if (queryLower.value === '') {
        return quickActions.value;
    }

    return quickActions.value.filter((item) =>
        item.title.toLowerCase().includes(queryLower.value),
    );
});

const flatItems = computed<PaletteItem[]>(() => [
    ...entityItems.value,
    ...filteredNav.value,
    ...filteredActions.value,
]);

/** 渲染分组：每段带全局起始索引（active 高亮用 flat 全局索引对齐键盘导航） */
const sections = computed(() => {
    const list: { label: string; items: PaletteItem[] }[] = [];
    const offsets: number[] = [];
    let offset = 0;

    for (const [label, items] of [
        ['搜索结果', entityItems.value],
        ['页面', filteredNav.value],
        ['快捷操作', filteredActions.value],
    ] as const) {
        if (items.length > 0) {
            list.push({ label, items });
            offsets.push(offset);
        }

        offset += items.length;
    }

    return { list, offsets };
});

const navigate = (item: PaletteItem) => {
    open.value = false;
    router.visit(item.href);
};

const runSearch = useDebounceFn(async () => {
    const q = query.value.trim();

    if (q.length === 0) {
        searchResults.value = [];
        searchLoading.value = false;

        return;
    }

    searchLoading.value = true;

    try {
        const response = await fetch(
            `/admin/search?q=${encodeURIComponent(q)}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );

        if (response.ok) {
            const json = (await response.json()) as { results: SearchRow[] };
            searchResults.value = json.results;
        }
    } catch {
        // 网络异常静默——面板降级为纯导航
    } finally {
        searchLoading.value = false;
        activeIndex.value = 0;
    }
}, 250);

const onQueryInput = () => {
    activeIndex.value = 0;
    void runSearch();
};

const move = (delta: number) => {
    if (flatItems.value.length === 0) {
        return;
    }

    activeIndex.value =
        (activeIndex.value + delta + flatItems.value.length) %
        flatItems.value.length;
};

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        move(1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        move(-1);
    } else if (event.key === 'Enter') {
        event.preventDefault();
        const item = flatItems.value[activeIndex.value];
        if (item) {
            navigate(item);
        }
    }
};

const onOpenChange = (value: boolean) => {
    open.value = value;

    if (value) {
        query.value = '';
        searchResults.value = [];
        activeIndex.value = 0;
    }
};
</script>

<template>
    <Dialog :open="open" @update:open="onOpenChange">
        <DialogContent
            class="top-[20%] max-w-lg translate-y-0 gap-0 overflow-hidden p-0"
            aria-describedby="undefined"
            @keydown="onKeydown"
        >
            <DialogTitle class="sr-only">命令面板</DialogTitle>

            <!-- 搜索框 -->
            <div class="flex items-center gap-2 border-b px-4">
                <span
                    v-if="!searchLoading"
                    class="size-4 shrink-0 rounded-full border border-muted-foreground/40"
                />
                <span
                    v-else
                    class="size-4 shrink-0 animate-spin rounded-full border-2 border-muted-foreground/30 border-t-foreground"
                />
                <input
                    v-model="query"
                    type="text"
                    placeholder="搜索学员、班级、课程或页面…"
                    class="h-12 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                    autofocus
                    @input="onQueryInput"
                />
                <kbd
                    class="pointer-events-none hidden shrink-0 rounded border bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground sm:inline-block"
                >
                    ESC
                </kbd>
            </div>

            <!-- 结果区 -->
            <div class="max-h-80 overflow-y-auto p-2">
                <div
                    v-if="flatItems.length === 0"
                    class="py-8 text-center text-sm text-muted-foreground"
                >
                    无匹配结果
                </div>

                <template
                    v-for="(section, sectionIndex) in sections.list"
                    :key="section.label"
                >
                    <p
                        class="px-2 py-1.5 text-xs font-medium text-muted-foreground"
                        :class="sectionIndex > 0 ? 'mt-1' : ''"
                    >
                        {{ section.label }}
                    </p>
                    <button
                        v-for="(item, itemIndex) in section.items"
                        :key="item.id"
                        type="button"
                        class="flex w-full items-center justify-between gap-4 rounded-md px-2 py-2 text-left text-sm"
                        :class="
                            sections.offsets[sectionIndex]! + itemIndex ===
                            activeIndex
                                ? 'bg-accent'
                                : 'hover:bg-accent/50'
                        "
                        @mouseenter="
                            activeIndex =
                                sections.offsets[sectionIndex]! + itemIndex
                        "
                        @click="navigate(item)"
                    >
                        <span class="flex min-w-0 items-center gap-2">
                            <span
                                class="size-1.5 shrink-0 rounded-full bg-chart-2"
                            />
                            <span class="truncate font-medium">{{
                                item.title
                            }}</span>
                        </span>
                        <span
                            v-if="item.subtitle"
                            class="shrink-0 text-xs text-muted-foreground"
                        >
                            {{ item.subtitle }}
                        </span>
                    </button>
                </template>
            </div>
        </DialogContent>
    </Dialog>
</template>
