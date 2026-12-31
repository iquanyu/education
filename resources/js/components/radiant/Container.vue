<script setup lang="ts">
import { cn } from '@/lib/utils';

defineProps<{
    class?: string;
}>();
</script>

<template>
    <div :class="cn('px-6 lg:px-8', $props.class)">
        <div class="mx-auto max-w-2xl lg:max-w-7xl">
            <slot />
        </div>
    </div>
</template>
