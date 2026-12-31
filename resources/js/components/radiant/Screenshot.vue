<script setup lang="ts">
import { cn } from '@/lib/utils';

withDefaults(
    defineProps<{
        width: number;
        height: number;
        src: string;
        alt?: string;
        class?: string;
    }>(),
    {
        alt: '课栈工作台界面预览',
    },
);
</script>

<template>
    <div :class="cn('radiant-screenshot relative w-full', $props.class)">
        <div
            class="radiant-screenshot-stage relative overflow-hidden rounded-3xl bg-linear-to-b from-[#F7EDE6] via-[#F3E4DC] to-[#E8D5C8] px-4 pt-8 pb-0 sm:rounded-4xl sm:px-8 sm:pt-12 md:px-12 md:pt-14"
        >
            <div
                class="pointer-events-none absolute -top-16 left-1/2 size-72 -translate-x-1/2 rounded-full bg-[#C45C4A]/15 blur-3xl sm:size-96"
                aria-hidden="true"
            />

            <div class="relative mx-auto w-full">
                <div
                    class="radiant-screenshot-frame relative overflow-hidden rounded-xl bg-white shadow-[0_32px_64px_-16px_oklch(0_0_0/0.28)] outline outline-1 -outline-offset-1 outline-black/10"
                >
                    <div
                        class="flex items-center gap-1.5 border-b border-black/5 bg-stone-50/90 px-3 py-2.5"
                        aria-hidden="true"
                    >
                        <span class="size-2.5 rounded-full bg-stone-300" />
                        <span class="size-2.5 rounded-full bg-stone-300" />
                        <span class="size-2.5 rounded-full bg-stone-300" />
                        <span
                            class="ml-3 h-5 flex-1 rounded-md bg-white ring-1 ring-black/5"
                        />
                    </div>
                    <img
                        :src="src"
                        :alt="alt"
                        :width="width"
                        :height="height"
                        class="block h-auto w-full"
                        loading="lazy"
                        decoding="async"
                    />
                </div>
            </div>

            <div
                class="pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-linear-to-t from-gray-100 to-transparent sm:h-20"
                aria-hidden="true"
            />
        </div>
    </div>
</template>
