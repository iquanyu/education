<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Component } from 'vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        href?: string;
        variant?: 'primary' | 'secondary' | 'outline';
        class?: string;
        as?: string | Component;
        /** Disable press scale when motion would distract */
        static?: boolean;
    }>(),
    {
        variant: 'primary',
        as: 'button',
        static: false,
    },
);

const variants = {
    primary: cn(
        'inline-flex items-center justify-center px-4 py-[calc(--spacing(2)-1px)]',
        'rounded-full border border-transparent bg-gray-950 shadow-md',
        'text-base font-medium whitespace-nowrap text-white',
        'hover:bg-gray-800 disabled:bg-gray-950 disabled:opacity-40',
    ),
    secondary: cn(
        'relative inline-flex items-center justify-center px-4 py-[calc(--spacing(2)-1px)]',
        'rounded-full border border-transparent bg-white/15 shadow-md ring-1 ring-[#D15052]/15',
        'after:absolute after:inset-0 after:rounded-full after:shadow-[inset_0_0_2px_1px_#ffffff4d]',
        'text-base font-medium whitespace-nowrap text-gray-950',
        'hover:bg-white/20 disabled:bg-white/15 disabled:opacity-40',
    ),
    outline: cn(
        'inline-flex items-center justify-center px-2 py-[calc(--spacing(1.5)-1px)]',
        'rounded-lg border border-transparent shadow-sm ring-1 ring-black/10',
        'text-sm font-medium whitespace-nowrap text-gray-950',
        'hover:bg-gray-50 disabled:bg-transparent disabled:opacity-40',
    ),
};

const isHashOrExternal = computed(
    () =>
        Boolean(props.href) &&
        (props.href!.startsWith('#') ||
            props.href!.startsWith('http://') ||
            props.href!.startsWith('https://')),
);

const classes = computed(() =>
    cn(
        variants[props.variant],
        'transition-transform duration-150 ease-out',
        !props.static && 'active:not-disabled:scale-[0.96]',
        props.class,
    ),
);
</script>

<template>
    <a v-if="href && isHashOrExternal" :href="href" :class="classes">
        <slot />
    </a>
    <Link v-else-if="href" :href="href" :class="classes">
        <slot />
    </Link>
    <component :is="as" v-else :class="classes">
        <slot />
    </component>
</template>
