<script setup lang="ts">
import { cn } from '@/lib/utils';

defineProps<{
    class?: string;
}>();
</script>

<template>
    <!-- 落地页始终浅色；用透明主标，避免炭灰色块在白底上「挖洞」 -->
    <div :class="cn('flex items-center gap-2', $props.class)">
        <img
            src="/images/logo.svg"
            alt=""
            width="32"
            height="32"
            class="size-8"
        />
        <span
            class="font-display text-[1.05rem] font-semibold tracking-tight text-stone-900"
            >课栈</span
        >
    </div>
</template>
