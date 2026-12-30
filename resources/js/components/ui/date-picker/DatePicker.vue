<script setup lang="ts">
import { ref, shallowRef, computed, watch } from "vue";
import { Calendar, RangeCalendar } from "@/components/ui/calendar";
import { Button } from "@/components/ui/button";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { ChevronLeft, ChevronRight, CalendarDays } from "lucide-vue-next";
import {
    CalendarDate,
    getLocalTimeZone,
    today,
    type DateValue,
} from "@internationalized/date";
import type { AcceptableValue, DateRange } from "reka-ui";

type SelectionMode = "single" | "multiple" | "range";

interface Props {
    modelValue?: string | string[];
    mode?: SelectionMode;
    minDate?: string;
    maxDate?: string;
    disabledDates?: string[];
    excludedDates?: string[];
    rangeStart?: string;
    rangeEnd?: string;
}

const props = withDefaults(defineProps<Props>(), {
    modelValue: "",
    mode: "single",
    minDate: "",
    maxDate: "",
    disabledDates: () => [],
    excludedDates: () => [],
    rangeStart: "",
    rangeEnd: "",
});

const emit = defineEmits<{
    "update:modelValue": [value: string | string[]];
    "update:startDate": [value: string];
    "update:endDate": [value: string];
}>();

const currentMonth = shallowRef<DateValue>(today(getLocalTimeZone()));
const rangeStart = ref<DateValue | null>(null);
const rangeEnd = ref<DateValue | null>(null);
const selectedDatesRef = ref<DateValue | DateValue[] | undefined>(undefined);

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
const currentYear = today(getLocalTimeZone()).year;
const yearOptions = Array.from({ length: 5 }, (_, i) => currentYear + i - 1);

const calendarYear = computed(() => currentMonth.value.year);
const calendarMonth = computed(() => currentMonth.value.month);

const goToYear = (year: AcceptableValue) => {
    if (year !== null) {
        currentMonth.value = currentMonth.value.set({ year: Number(year) });
    }
};

const goToMonth = (month: AcceptableValue) => {
    if (month !== null) {
        currentMonth.value = currentMonth.value.set({ month: Number(month) });
    }
};

const dateToString = (date: DateValue): string => {
    return `${date.year}-${String(date.month).padStart(2, "0")}-${String(date.day).padStart(2, "0")}`;
};

const stringToDate = (str: string): DateValue | null => {
    const [year, month, day] = str.split("-").map(Number);
    if (!year || !month || !day) return null;
    return new CalendarDate(year, month, day);
};

watch(
    () => props.modelValue,
    (newVal) => {
        if (props.mode === "multiple") {
            const dates = Array.isArray(newVal) ? newVal : [];
            selectedDatesRef.value = dates
                .map(stringToDate)
                .filter((d): d is DateValue => d !== null);
        } else if (props.mode === "single" && typeof newVal === "string") {
            const date = stringToDate(newVal);
            selectedDatesRef.value = date || undefined;
        }

        if (props.mode === "range") {
            if (Array.isArray(newVal) && newVal.length >= 2) {
                rangeStart.value = stringToDate(newVal[0]);
                rangeEnd.value = stringToDate(newVal[1]);
            } else if (typeof newVal === "string") {
                rangeStart.value = stringToDate(newVal);
                rangeEnd.value = null;
            }
        }
    },
    { immediate: true },
);

watch(
    [() => props.rangeStart, () => props.rangeEnd],
    ([start, end]) => {
        if (start && end && props.mode === "multiple") {
            rangeStart.value = stringToDate(start);
            rangeEnd.value = stringToDate(end);
        }
    },
    { immediate: true },
);

const rangeValue = computed(() => {
    if (props.mode !== "range") return null;
    if (rangeStart.value && rangeEnd.value) {
        return {
            start: rangeStart.value as CalendarDate,
            end: rangeEnd.value as CalendarDate,
        };
    }
    if (rangeStart.value) {
        return { start: rangeStart.value as CalendarDate, end: undefined };
    }
    return null;
});

const isDateExcluded = (date: DateValue): boolean => {
    return props.excludedDates.includes(dateToString(date));
};

const handleCalendarUpdate = (value: DateValue | DateValue[] | undefined) => {
    if (props.mode === "single") {
        emit(
            "update:modelValue",
            value ? dateToString(value as DateValue) : "",
        );
    } else if (props.mode === "multiple") {
        const dates = Array.isArray(value) ? value : [];
        const dateStrings = dates.map(dateToString);
        dateStrings.sort();
        emit("update:modelValue", dateStrings);

        if (dates.length === 1) {
            rangeStart.value = new CalendarDate(
                dates[0].year,
                dates[0].month,
                dates[0].day,
            );
            rangeEnd.value = null;
        } else if (dates.length === 2) {
            const sorted = dates.sort((a, b) => a.compare(b));
            rangeStart.value = new CalendarDate(
                sorted[0].year,
                sorted[0].month,
                sorted[0].day,
            );
            rangeEnd.value = new CalendarDate(
                sorted[1].year,
                sorted[1].month,
                sorted[1].day,
            );
        } else if (dates.length === 0) {
            rangeStart.value = null;
            rangeEnd.value = null;
        }
    }
};

const handleDateClick = (date: DateValue) => {
    const dateStr = dateToString(date);

    if (props.mode === "single") {
        emit("update:modelValue", dateStr);
    } else if (props.mode === "multiple") {
        const dates = Array.isArray(props.modelValue)
            ? [...props.modelValue]
            : [];
        const index = dates.indexOf(dateStr);

        if (index > -1) {
            dates.splice(index, 1);
        } else {
            dates.push(dateStr);
        }

        dates.sort();
        emit("update:modelValue", dates);
    }
};

const handleRangeUpdate = (value: DateRange | null) => {
    if (!value) {
        rangeStart.value = null;
        rangeEnd.value = null;
        emit("update:startDate", "");
        emit("update:endDate", "");
        return;
    }

    rangeStart.value = value.start ?? null;
    rangeEnd.value = value.end ?? null;

    emit("update:startDate", value.start ? dateToString(value.start) : "");
    emit("update:endDate", value.end ? dateToString(value.end) : "");
};

const selectWeekendsInRange = () => {
    if (!rangeStart.value || !rangeEnd.value) return;

    const weekends: string[] = [];
    let current = new CalendarDate(
        rangeStart.value.year,
        rangeStart.value.month,
        rangeStart.value.day,
    );
    const end = new CalendarDate(
        rangeEnd.value.year,
        rangeEnd.value.month,
        rangeEnd.value.day,
    );

    while (current.compare(end) <= 0) {
        const dayOfWeek = current.toDate(getLocalTimeZone()).getDay();
        if (dayOfWeek === 0 || dayOfWeek === 6) {
            weekends.push(dateToString(current));
        }
        current = current.add({ days: 1 });
    }

    emit("update:modelValue", weekends);
};
</script>

<template>
    <div
        class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800"
    >
        <div class="flex items-center justify-between pb-4">
            <div class="flex items-center gap-1">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    @click="currentMonth = currentMonth.subtract({ months: 1 })"
                    class="h-7 w-7 bg-transparent"
                >
                    <ChevronLeft class="h-4 w-4" />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    @click="currentMonth = currentMonth.add({ months: 1 })"
                    class="h-7 w-7 bg-transparent"
                >
                    <ChevronRight class="h-4 w-4" />
                </Button>
            </div>
            <div class="flex items-center gap-1">
                <Select
                    :model-value="String(calendarYear)"
                    @update:model-value="goToYear"
                >
                    <SelectTrigger
                        class="w-[90px] h-8 border-0 bg-transparent hover:bg-gray-100 dark:hover:bg-gray-700 font-semibold text-sm"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="year in yearOptions"
                            :key="year"
                            :value="String(year)"
                        >
                            {{ year }}年
                        </SelectItem>
                    </SelectContent>
                </Select>
                <Select
                    :model-value="String(calendarMonth)"
                    @update:model-value="goToMonth"
                >
                    <SelectTrigger
                        class="w-[90px] h-8 border-0 bg-transparent hover:bg-gray-100 dark:hover:bg-gray-700 font-semibold text-sm"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="(month, index) in months"
                            :key="index"
                            :value="String(index + 1)"
                        >
                            {{ month }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </div>

        <RangeCalendar
            v-if="mode === 'range'"
            v-model="rangeValue as any"
            :placeholder="currentMonth"
            :weekday-format="'short'"
            :week-starts-on="1"
            @update:model-value="handleRangeUpdate"
        />

        <Calendar
            v-else
            v-model="selectedDatesRef as any"
            v-model:placeholder="currentMonth"
            :multiple="mode === 'multiple'"
            :weekday-format="'short'"
            :week-starts-on="1"
            @update:model-value="handleCalendarUpdate"
        />

        <div
            v-if="mode === 'multiple'"
            class="border-t border-gray-200 dark:border-gray-700 pt-3 mt-3"
        >
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="w-full"
                @click="selectWeekendsInRange"
                :disabled="!rangeStart || !rangeEnd"
            >
                <CalendarDays class="mr-2 h-4 w-4" />
                选择范围内的所有周末
            </Button>
            <p
                class="mt-2 text-xs text-gray-500 dark:text-gray-400 text-center"
            >
                请先选择开始和结束日期范围
            </p>
        </div>

        <slot name="footer" />
    </div>
</template>
