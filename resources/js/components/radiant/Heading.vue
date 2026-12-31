<script setup lang="ts">
import { cn } from '@/lib/utils';

withDefaults(
    defineProps<{
        as?: string;
        dark?: boolean;
        class?: string;
    }>(),
    {
        as: 'h2',
        dark: false,
    },
);
</script>

<template>
    <component
        :is="as"
        :data-dark="dark ? 'true' : undefined"
        :class="
            cn(
                'text-4xl font-medium tracking-tighter text-balance text-gray-950 data-dark:text-white sm:text-6xl',
                $props.class,
            )
        "
    >
        <slot />
    </component>
</template>
