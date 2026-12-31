<script setup lang="ts">
import { computed } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{
    class?: string;
    placement: `${'top' | 'bottom'} ${'right' | 'left'}`;
}>();

const positionClass = computed(() => {
    const [yAxis, xAxis] = props.placement.split(' ');

    return [
        yAxis === 'top' ? '-top-2' : '-bottom-2',
        xAxis === 'left' ? '-left-2' : '-right-2',
    ];
});
</script>

<template>
    <svg
        viewBox="0 0 15 15"
        aria-hidden="true"
        :class="
            cn('absolute size-[15px] fill-black/10', positionClass, props.class)
        "
    >
        <path d="M8 0H7V7H0V8H7V15H8V8H15V7H8V0Z" />
    </svg>
</template>
