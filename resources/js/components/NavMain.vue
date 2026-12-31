<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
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

const props = withDefaults(
    defineProps<{
        label?: string;
        items: NavItem[];
        /** 折叠组：默认收起，触发按钮替代分组标签，子项以子菜单渲染 */
        collapsible?: boolean;
        icon?: LucideIcon;
    }>(),
    {
        label: '',
        collapsible: false,
    },
);

const page = usePage();
const currentUrl = computed(() => page.url);

const isActive = (href: string) => currentUrl.value.startsWith(href);

const isGroupActive = computed(() =>
    props.items.some((item) => isActive(item.href as string)),
);

const open = ref(false);

// 当前路由命中组内入口时自动展开（只开不关——用户手动收起不被抢）
watch(
    isGroupActive,
    (hit) => {
        if (hit) {
            open.value = true;
        }
    },
    { immediate: true },
);
</script>

<template>
    <SidebarGroup
        class="gap-0 px-2 py-1 [&:first-child]:pb-0 [&:not(:first-child)]:pt-2 [&:not(:first-child)]:pb-1"
    >
        <SidebarGroupLabel
            v-if="label && !collapsible"
            class="text-[11px] font-medium tracking-widest text-muted-foreground/60"
        >
            {{ label }}
        </SidebarGroupLabel>
        <SidebarMenu>
            <template v-if="collapsible">
                <SidebarMenuItem>
                    <Collapsible v-model:open="open">
                        <CollapsibleTrigger as-child>
                            <SidebarMenuButton
                                :tooltip="label"
                                :is-active="isGroupActive"
                            >
                                <component :is="icon" v-if="icon" />
                                <span>{{ label }}</span>
                                <ChevronRight
                                    class="ml-auto h-4 w-4 transition-transform duration-200"
                                    :class="{ 'rotate-90': open }"
                                />
                            </SidebarMenuButton>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <SidebarMenuSub>
                                <SidebarMenuSubItem
                                    v-for="item in items"
                                    :key="item.title"
                                >
                                    <SidebarMenuSubButton
                                        as-child
                                        :is-active="
                                            isActive(item.href as string)
                                        "
                                    >
                                        <Link :href="item.href">
                                            <component
                                                :is="item.icon"
                                                v-if="item.icon"
                                            />
                                            <span>{{ item.title }}</span>
                                        </Link>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>
                            </SidebarMenuSub>
                        </CollapsibleContent>
                    </Collapsible>
                </SidebarMenuItem>
            </template>
            <template v-else>
                <SidebarMenuItem v-for="item in items" :key="item.title">
                    <SidebarMenuButton
                        as-child
                        :is-active="isActive(item.href as string)"
                        :tooltip="item.title"
                    >
                        <Link :href="item.href">
                            <component :is="item.icon" v-if="item.icon" />
                            <span>{{ item.title }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </template>
        </SidebarMenu>
    </SidebarGroup>
</template>
