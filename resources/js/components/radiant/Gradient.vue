<script setup lang="ts">
import { cn } from '@/lib/utils';

defineProps<{
    class?: string;
}>();
</script>

<template>
    <div
        :class="
            cn(
                // 课栈珊瑚暖金：暖纸 → 浅珊瑚 → 柔金，去掉粉紫模板色
                'bg-linear-115 from-[#FFF6EE] from-20% via-[#F3C4B4] via-65% to-[#E8A090] sm:bg-linear-145',
                $props.class,
            )
        "
    >
        <slot />
    </div>
</template>
