<script lang="ts" setup>
import type { CalendarCellTriggerProps } from "reka-ui";
import type { HTMLAttributes } from "vue";
import { reactiveOmit } from "@vueuse/core";
import { CalendarCellTrigger, useForwardProps } from "reka-ui";
import { cn } from "@/lib/utils";

const props = withDefaults(
    defineProps<
        CalendarCellTriggerProps & { class?: HTMLAttributes["class"] }
    >(),
    {
        as: "button",
    },
);

const delegatedProps = reactiveOmit(props, "class");

const forwardedProps = useForwardProps(delegatedProps);
</script>

<template>
    <CalendarCellTrigger
        data-slot="calendar-cell-trigger"
        type="button"
        :class="
            cn(
                'inline-flex items-center justify-center rounded-md text-sm font-normal text-gray-900 ring-offset-white transition-colors hover:bg-gray-100 hover:text-gray-900 dark:text-gray-100 dark:ring-offset-gray-800 dark:hover:bg-gray-700 dark:hover:text-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gray-950 focus-visible:ring-offset-2 dark:focus-visible:ring-gray-300 disabled:pointer-events-none disabled:opacity-50 data-[disabled]:opacity-50 data-[selected]:bg-gray-900 data-[selected]:text-white dark:data-[selected]:bg-gray-100 dark:data-[selected]:text-gray-900 data-[outside-view]:text-gray-400 dark:data-[outside-view]:text-gray-500 h-8 w-8 p-0 aria-selected:opacity-100 cursor-pointer',
                '[&[data-today]:not([data-selected])]:bg-gray-100 [&[data-today]:not([data-selected])]:text-gray-900 dark:[&[data-today]:not([data-selected])]:bg-gray-700 dark:[&[data-today]:not([data-selected])]:text-gray-100',
                'data-[unavailable]:text-red-500 data-[unavailable]:line-through dark:data-[unavailable]:text-red-400',
                props.class,
            )
        "
        v-bind="forwardedProps"
    >
        <slot />
    </CalendarCellTrigger>
</template>
