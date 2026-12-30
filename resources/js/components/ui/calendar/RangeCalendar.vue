<script setup lang="ts">
import type { RangeCalendarRootEmits, RangeCalendarRootProps } from "reka-ui";
import type { HTMLAttributes } from "vue";
import { reactiveOmit } from "@vueuse/core";
import {
    RangeCalendarCell,
    RangeCalendarCellTrigger,
    RangeCalendarGrid,
    RangeCalendarGridBody,
    RangeCalendarGridHead,
    RangeCalendarGridRow,
    RangeCalendarHeadCell,
    RangeCalendarHeader,
    RangeCalendarHeading,
    RangeCalendarNext,
    RangeCalendarPrev,
    RangeCalendarRoot,
    useForwardPropsEmits,
} from "reka-ui";
import { ChevronLeft, ChevronRight } from "lucide-vue-next";
import { cn } from "@/lib/utils";

const props = defineProps<
    RangeCalendarRootProps & { class?: HTMLAttributes["class"] }
>();
const emits = defineEmits<RangeCalendarRootEmits>();

const delegatedProps = reactiveOmit(props, "class");

const forwarded = useForwardPropsEmits(delegatedProps, emits);
</script>

<template>
    <RangeCalendarRoot
        v-slot="{ grid, weekDays }"
        data-slot="range-calendar"
        :class="
            cn(
                'rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800',
                props.class,
            )
        "
        v-bind="forwarded"
    >
        <RangeCalendarHeader
            class="relative flex items-center justify-between pb-4"
        >
            <div class="flex items-center gap-1">
                <RangeCalendarPrev
                    class="inline-flex items-center justify-center rounded-md text-sm font-medium text-gray-700 transition-colors hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gray-950 focus-visible:ring-offset-2 dark:focus-visible:ring-gray-300 disabled:opacity-50 disabled:pointer-events-none h-7 w-7 bg-transparent p-0"
                >
                    <ChevronLeft class="h-4 w-4" />
                </RangeCalendarPrev>
                <RangeCalendarNext
                    class="inline-flex items-center justify-center rounded-md text-sm font-medium text-gray-700 transition-colors hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gray-950 focus-visible:ring-offset-2 dark:focus-visible:ring-gray-300 disabled:opacity-50 disabled:pointer-events-none h-7 w-7 bg-transparent p-0"
                >
                    <ChevronRight class="h-4 w-4" />
                </RangeCalendarNext>
            </div>
            <RangeCalendarHeading
                class="text-sm font-semibold text-gray-900 dark:text-gray-100"
            />
        </RangeCalendarHeader>

        <div class="flex flex-col gap-y-4 sm:flex-row sm:gap-x-4 sm:gap-y-0">
            <RangeCalendarGrid
                v-for="month in grid"
                :key="month.value.toString()"
            >
                <RangeCalendarGridHead>
                    <RangeCalendarGridRow>
                        <RangeCalendarHeadCell
                            v-for="day in weekDays"
                            :key="day"
                            class="w-8 text-xs font-medium text-gray-500 dark:text-gray-400"
                        >
                            {{ day }}
                        </RangeCalendarHeadCell>
                    </RangeCalendarGridRow>
                </RangeCalendarGridHead>
                <RangeCalendarGridBody>
                    <RangeCalendarGridRow
                        v-for="(weekDates, index) in month.rows"
                        :key="`weekDate-${index}`"
                        class="mt-1"
                    >
                        <RangeCalendarCell
                            v-for="weekDate in weekDates"
                            :key="weekDate.toString()"
                            :date="weekDate"
                            class="relative p-0 text-center text-sm focus-within:relative focus-within:z-20 [&:has([data-selected])]:bg-gray-100 dark:[&:has([data-selected])]:bg-gray-700 first:[&:has([data-selected])]:rounded-l-md last:[&:has([data-selected])]:rounded-r-md"
                        >
                            <RangeCalendarCellTrigger
                                :day="weekDate"
                                :month="month.value"
                                type="button"
                                class="inline-flex items-center justify-center rounded-md text-sm font-normal text-gray-900 ring-offset-white transition-colors hover:bg-gray-100 hover:text-gray-900 dark:text-gray-100 dark:ring-offset-gray-800 dark:hover:bg-gray-700 dark:hover:text-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gray-950 focus-visible:ring-offset-2 dark:focus-visible:ring-gray-300 disabled:pointer-events-none disabled:opacity-50 data-[disabled]:opacity-50 data-[selected]:bg-gray-900 data-[selected]:text-white dark:data-[selected]:bg-gray-100 dark:data-[selected]:text-gray-900 data-[outside-view]:text-gray-400 dark:data-[outside-view]:text-gray-500 h-8 w-8 p-0 aria-selected:opacity-100 cursor-pointer"
                            />
                        </RangeCalendarCell>
                    </RangeCalendarGridRow>
                </RangeCalendarGridBody>
            </RangeCalendarGrid>
        </div>
    </RangeCalendarRoot>
</template>
