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
                'text-sm font-semibold tracking-wide text-gray-500 data-dark:text-gray-400',
                $props.class,
            )
        "
    >
        <slot />
    </component>
</template>
