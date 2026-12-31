<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Menu } from '@lucide/vue';
import { ref } from 'vue';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import BrandLogo from './BrandLogo.vue';
import PlusGrid from './PlusGrid.vue';
import PlusGridItem from './PlusGridItem.vue';
import PlusGridRow from './PlusGridRow.vue';

defineProps<{
    class?: string;
}>();

const open = ref(false);

const links = [
    { href: '#features', label: '功能介绍', type: 'anchor' as const },
    { href: '#modules', label: '业务模块', type: 'anchor' as const },
    { href: '#roles', label: '岗位权限', type: 'anchor' as const },
    { href: '#faq', label: '常见问题', type: 'anchor' as const },
    { href: login.url(), label: '登录', type: 'inertia' as const },
];
</script>

<template>
    <header :class="cn('pt-6 sm:pt-8', $props.class)">
        <PlusGrid>
            <PlusGridRow class="relative flex justify-between">
                <div class="relative flex gap-6">
                    <PlusGridItem class="py-3">
                        <Link href="/" title="首页">
                            <BrandLogo />
                        </Link>
                    </PlusGridItem>
                    <div
                        v-if="$slots.banner"
                        class="relative hidden items-center py-3 lg:flex"
                    >
                        <slot name="banner" />
                    </div>
                </div>

                <nav class="relative hidden lg:flex" aria-label="页面导航">
                    <PlusGridItem
                        v-for="link in links"
                        :key="link.label"
                        class="relative flex"
                    >
                        <Link
                            v-if="link.type === 'inertia'"
                            :href="link.href"
                            class="flex items-center px-4 py-3 text-base font-medium text-gray-950 bg-blend-multiply hover:bg-black/[2.5%]"
                        >
                            {{ link.label }}
                        </Link>
                        <a
                            v-else
                            :href="link.href"
                            class="flex items-center px-4 py-3 text-base font-medium text-gray-950 bg-blend-multiply hover:bg-black/[2.5%]"
                        >
                            {{ link.label }}
                        </a>
                    </PlusGridItem>
                </nav>

                <button
                    type="button"
                    class="flex size-12 cursor-pointer items-center justify-center self-center rounded-lg hover:bg-black/5 lg:hidden"
                    aria-label="打开菜单"
                    @click="open = !open"
                >
                    <Menu class="size-6" :stroke-width="1.5" />
                </button>
            </PlusGridRow>
        </PlusGrid>

        <div v-if="open" class="relative lg:hidden">
            <div class="flex flex-col gap-6 py-4">
                <template v-for="link in links" :key="link.label">
                    <Link
                        v-if="link.type === 'inertia'"
                        :href="link.href"
                        class="text-base font-medium text-gray-950"
                        @click="open = false"
                    >
                        {{ link.label }}
                    </Link>
                    <a
                        v-else
                        :href="link.href"
                        class="text-base font-medium text-gray-950"
                        @click="open = false"
                    >
                        {{ link.label }}
                    </a>
                </template>
            </div>
            <div class="absolute left-1/2 w-screen -translate-x-1/2">
                <div class="absolute inset-x-0 top-0 border-t border-black/5" />
                <div class="absolute inset-x-0 top-2 border-t border-black/5" />
            </div>
        </div>
    </header>
</template>
