<script setup lang="ts">
import { cn } from '@/lib/utils';
import PlusGridIcon from './PlusGridIcon.vue';

defineProps<{
    class?: string;
}>();
</script>

<template>
    <div :class="cn('group/item relative', $props.class)">
        <PlusGridIcon
            placement="top left"
            class="hidden group-first/item:block"
        />
        <PlusGridIcon placement="top right" />
        <PlusGridIcon
            placement="bottom left"
            class="hidden group-first/item:group-last/row:block"
        />
        <PlusGridIcon
            placement="bottom right"
            class="hidden group-last/row:block"
        />
        <slot />
    </div>
</template>
