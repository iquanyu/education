<script setup lang="ts">
/**
 * 极光背景（Kokonut Backgrounds 风格的纯 CSS 实现，无 Canvas/依赖）：
 * 三层模糊渐变球体 keyframes 漂移 + 底部网格。motion-reduce 时静止。
 */

withDefaults(
    defineProps<{
        /** 装饰强度：full=门面页、subtle=登录等表单页 */
        intensity?: 'full' | 'subtle';
    }>(),
    { intensity: 'full' },
);
</script>

<template>
    <div
        class="pointer-events-none absolute inset-0 overflow-hidden"
        aria-hidden="true"
    >
        <!-- 极光球体 -->
        <div
            class="absolute -top-[30%] left-1/2 h-[70vh] w-[70vw] -translate-x-1/2 rounded-full blur-3xl motion-safe:animate-[aurora-drift-a_18s_ease-in-out_infinite_alternate]"
            :class="
                intensity === 'full'
                    ? 'bg-primary/20 dark:bg-primary/25'
                    : 'bg-primary/10 dark:bg-primary/15'
            "
        />
        <div
            class="absolute top-[20%] -left-[15%] h-[60vh] w-[50vw] rounded-full blur-3xl motion-safe:animate-[aurora-drift-b_24s_ease-in-out_infinite_alternate]"
            :class="
                intensity === 'full'
                    ? 'bg-chart-2/15 dark:bg-chart-2/20'
                    : 'bg-chart-2/8 dark:bg-chart-2/12'
            "
        />
        <div
            class="absolute right-[-10%] bottom-[-20%] h-[60vh] w-[45vw] rounded-full blur-3xl motion-safe:animate-[aurora-drift-c_21s_ease-in-out_infinite_alternate]"
            :class="
                intensity === 'full'
                    ? 'bg-chart-4/15 dark:bg-chart-4/20'
                    : 'bg-chart-4/8 dark:bg-chart-4/12'
            "
        />

        <!-- 底部渐隐 -->
        <div
            class="absolute inset-x-0 bottom-0 h-1/3 bg-gradient-to-t from-background to-transparent"
        />
    </div>
</template>

<style scoped>
@keyframes aurora-drift-a {
    0% {
        transform: translate(-50%, 0) scale(1);
    }
    100% {
        transform: translate(-42%, 6%) scale(1.15);
    }
}

@keyframes aurora-drift-b {
    0% {
        transform: translate(0, 0) scale(1);
    }
    100% {
        transform: translate(8%, -6%) scale(1.1);
    }
}

@keyframes aurora-drift-c {
    0% {
        transform: translate(0, 0) scale(1);
    }
    100% {
        transform: translate(-6%, -8%) scale(1.12);
    }
}
</style>
