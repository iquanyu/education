<script setup lang="ts">
import { ref, computed } from "vue";
import { Button } from "@/components/ui/button";
import { ChevronLeft, ChevronRight } from "lucide-vue-next";
import {
    CalendarDate,
    getLocalTimeZone,
    today,
    type DateValue,
} from "@internationalized/date";

interface Props {
    modelValue?: DateValue;
    minDate?: DateValue;
    maxDate?: DateValue;
    highlightRange?: {
        start: string;
        end: string;
    };
}

const props = withDefaults(defineProps<Props>(), {
    modelValue: undefined,
    minDate: undefined,
    maxDate: undefined,
    highlightRange: undefined,
});

const emit = defineEmits<{
    "update:modelValue": [value: DateValue];
    selectMonth: [value: { year: number; month: number }];
}>();

const currentYear = ref(
    props.modelValue?.year || today(getLocalTimeZone()).year,
);

const months = [
    "一月",
    "二月",
    "三月",
    "四月",
    "五月",
    "六月",
    "七月",
    "八月",
    "九月",
    "十月",
    "十一月",
    "十二月",
];

const weekDays = ["日", "一", "二", "三", "四", "五", "六"];

const goToPreviousYear = () => {
    currentYear.value -= 1;
};

const goToNextYear = () => {
    currentYear.value += 1;
};

const isMonthSelected = (month: number): boolean => {
    if (!props.modelValue) return false;
    return (
        props.modelValue.year === currentYear.value &&
        props.modelValue.month === month
    );
};

const isMonthDisabled = (month: number): boolean => {
    const monthDate = new CalendarDate(currentYear.value, month, 1);

    if (props.minDate && monthDate.compare(props.minDate) < 0) {
        return true;
    }

    if (props.maxDate) {
        const lastDayOfMonth = monthDate
            .add({ months: 1 })
            .subtract({ days: 1 });
        if (lastDayOfMonth.compare(props.maxDate) > 0) {
            return true;
        }
    }

    return false;
};

const handleMonthClick = (month: number) => {
    if (isMonthDisabled(month)) return;

    const selectedDate = new CalendarDate(currentYear.value, month, 1);
    emit("update:modelValue", selectedDate);
    emit("selectMonth", { year: currentYear.value, month });
};

const getMonthDays = (
    month: number,
): { date: DateValue; isCurrentMonth: boolean }[] => {
    const firstDay = new CalendarDate(currentYear.value, month, 1);
    const lastDay = firstDay.add({ months: 1 }).subtract({ days: 1 });

    const startWeekday = firstDay.toDate(getLocalTimeZone()).getDay();
    const endWeekday = lastDay.toDate(getLocalTimeZone()).getDay();

    const days: { date: DateValue; isCurrentMonth: boolean }[] = [];

    const startPadding = startWeekday;
    for (let i = startPadding - 1; i >= 0; i--) {
        const date = firstDay.subtract({ days: i + 1 });
        days.push({ date, isCurrentMonth: false });
    }

    for (let day = 1; day <= lastDay.day; day++) {
        const date = new CalendarDate(currentYear.value, month, day);
        days.push({ date, isCurrentMonth: true });
    }

    const endPadding = 6 - endWeekday;
    for (let i = 1; i <= endPadding; i++) {
        const date = lastDay.add({ days: i });
        days.push({ date, isCurrentMonth: false });
    }

    return days;
};

const isDateSelected = (date: DateValue): boolean => {
    if (!props.modelValue) return false;
    return date.compare(props.modelValue) === 0;
};

const isDateDisabled = (date: DateValue): boolean => {
    if (props.minDate && date.compare(props.minDate) < 0) {
        return true;
    }

    if (props.maxDate && date.compare(props.maxDate) > 0) {
        return true;
    }

    return false;
};

const isDateInRange = (date: DateValue): boolean => {
    if (!props.highlightRange) return false;

    const startDate = parseDate(props.highlightRange.start);
    const endDate = parseDate(props.highlightRange.end);

    if (!startDate || !endDate) return false;

    return date.compare(startDate) >= 0 && date.compare(endDate) <= 0;
};

const parseDate = (dateStr: string): DateValue | null => {
    const parts = dateStr.split("-");
    if (parts.length !== 3) return null;

    const year = parseInt(parts[0], 10);
    const month = parseInt(parts[1], 10);
    const day = parseInt(parts[2], 10);

    if (isNaN(year) || isNaN(month) || isNaN(day)) return null;

    return new CalendarDate(year, month, day);
};

const handleDateClick = (date: DateValue) => {
    if (isDateDisabled(date)) return;
    emit("update:modelValue", date);
};
</script>

<template>
    <div
        class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800"
    >
        <div class="flex items-center justify-between pb-4">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                {{ currentYear }}年
            </h2>
            <div class="flex items-center gap-1">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    @click="goToPreviousYear"
                    class="h-7 w-7 bg-transparent"
                >
                    <ChevronLeft class="h-4 w-4" />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    @click="goToNextYear"
                    class="h-7 w-7 bg-transparent"
                >
                    <ChevronRight class="h-4 w-4" />
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-2">
            <div
                v-for="(month, index) in months"
                :key="index"
                class="rounded-lg border border-gray-200 dark:border-gray-700"
            >
                <button
                    type="button"
                    :disabled="isMonthDisabled(index + 1)"
                    :class="[
                        'w-full rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                        'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gray-950 focus-visible:ring-offset-2',
                        'dark:focus-visible:ring-gray-300',
                        isMonthSelected(index + 1)
                            ? 'bg-gray-900 text-white dark:bg-gray-100 dark:text-gray-900'
                            : 'text-gray-900 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700',
                        isMonthDisabled(index + 1) &&
                            'opacity-50 cursor-not-allowed',
                    ]"
                    @click="handleMonthClick(index + 1)"
                >
                    {{ month }}
                </button>

                <div class="border-t border-gray-200 dark:border-gray-700 p-2">
                    <div class="grid grid-cols-7 gap-0.5 mb-1">
                        <div
                            v-for="day in weekDays"
                            :key="day"
                            class="text-center text-[10px] font-medium text-gray-500 dark:text-gray-400"
                        >
                            {{ day }}
                        </div>
                    </div>
                    <div class="grid grid-cols-7 gap-0.5">
                        <button
                            v-for="{ date, isCurrentMonth } in getMonthDays(
                                index + 1,
                            )"
                            :key="date.toString()"
                            type="button"
                            :disabled="isDateDisabled(date)"
                            :class="[
                                'inline-flex items-center justify-center rounded text-[10px] font-normal transition-colors',
                                'focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-gray-950',
                                'dark:focus-visible:ring-gray-300',
                                'h-5 w-5',
                                isDateSelected(date)
                                    ? 'bg-gray-900 text-white dark:bg-gray-100 dark:text-gray-900'
                                    : isDateInRange(date)
                                      ? 'bg-primary/20 text-primary font-semibold hover:bg-primary/30'
                                      : isCurrentMonth
                                        ? 'text-gray-900 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-700'
                                        : 'text-gray-400 dark:text-gray-500',
                                isDateDisabled(date) &&
                                    'opacity-50 cursor-not-allowed',
                            ]"
                            @click="handleDateClick(date)"
                        >
                            {{ date.day }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
