<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

interface NavItemWithChildren extends NavItem {
    children?: NavItemWithChildren[];
}

const props = defineProps<{
    items: NavItemWithChildren[];
}>();

const page = usePage();
const currentUrl = computed(() => page.url);

const openGroups = ref<string[]>([]);

const isOpen = (title: string) => openGroups.value.includes(title);

const setGroupOpen = (title: string, open: boolean) => {
    const isCurrentlyOpen = openGroups.value.includes(title);

    if (open && !isCurrentlyOpen) {
        openGroups.value.push(title);
    } else if (!isCurrentlyOpen) {
        openGroups.value = openGroups.value.filter((group) => group !== title);
    }
};

const bestParentMatch = (
    items: NavItemWithChildren[],
    url: string,
    parents: string[] = [],
): { parents: string[]; length: number } | null => {
    let best: { parents: string[]; length: number } | null = null;

    for (const item of items) {
        const href = typeof item.href === 'string' ? item.href : '';

        if (href !== '' && href !== '#' && url.startsWith(href)) {
            if (!best || href.length > best.length) {
                best = { parents, length: href.length };
            }
        }

        if (item.children) {
            const child = bestParentMatch(item.children, url, [
                ...parents,
                item.title,
            ]);

            if (child && (!best || child.length > best.length)) {
                best = child;
            }
        }
    }

    return best;
};

const autoOpenGroups = computed(() => {
    const match = bestParentMatch(props.items, currentUrl.value);

    return match ? match.parents : [];
});

const isChildActive = (href: string) => currentUrl.value.startsWith(href);

const isGroupActive = (item: NavItemWithChildren): boolean => {
    if (item.href !== '#' && isChildActive(item.href as string)) {
        return true;
    }

    return (item.children ?? []).some((child) =>
        isChildActive(child.href as string),
    );
};

// 初始展开当前路由所在分组（一次性）
const initialized = ref(false);

if (!initialized.value) {
    initialized.value = true;

    for (const group of autoOpenGroups.value) {
        if (!isOpen(group)) {
            openGroups.value.push(group);
        }
    }
}
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>平台</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <template v-if="item.children?.length">
                    <Collapsible
                        :open="isOpen(item.title)"
                        @update:open="setGroupOpen(item.title, $event)"
                    >
                        <CollapsibleTrigger as-child>
                            <SidebarMenuButton
                                :tooltip="item.title"
                                :is-active="isGroupActive(item)"
                            >
                                <component :is="item.icon" v-if="item.icon" />
                                <span>{{ item.title }}</span>
                                <ChevronRight
                                    class="ml-auto h-4 w-4 transition-transform duration-200"
                                    :class="{
                                        'rotate-90': isOpen(item.title),
                                    }"
                                />
                            </SidebarMenuButton>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <SidebarMenuSub>
                                <SidebarMenuSubItem
                                    v-for="child in item.children"
                                    :key="child.title"
                                >
                                    <SidebarMenuSubButton
                                        as-child
                                        :is-active="
                                            isChildActive(child.href as string)
                                        "
                                    >
                                        <Link :href="child.href">
                                            <component
                                                :is="child.icon"
                                                v-if="child.icon"
                                            />
                                            <span>{{ child.title }}</span>
                                        </Link>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>
                            </SidebarMenuSub>
                        </CollapsibleContent>
                    </Collapsible>
                </template>
                <template v-else>
                    <SidebarMenuButton
                        as-child
                        :is-active="
                            item.href !== '#' &&
                            currentUrl.startsWith(item.href as string)
                        "
                        :tooltip="item.title"
                    >
                        <Link :href="item.href">
                            <component :is="item.icon" v-if="item.icon" />
                            <span>{{ item.title }}</span>
                        </Link>
                    </SidebarMenuButton>
                </template>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
