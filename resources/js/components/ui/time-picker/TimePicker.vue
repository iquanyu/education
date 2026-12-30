<script setup lang="ts">
import { ref, computed, watch } from "vue";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { Clock } from "lucide-vue-next";
import type { AcceptableValue } from "reka-ui";

interface Props {
    modelValue?: string;
    placeholder?: string;
    disabled?: boolean;
    minuteStep?: number;
}

const props = withDefaults(defineProps<Props>(), {
    modelValue: "",
    placeholder: "选择时间",
    disabled: false,
    minuteStep: 15,
});

const emit = defineEmits<{
    "update:modelValue": [value: string];
}>();

const hours = Array.from({ length: 24 }, (_, i) => String(i).padStart(2, "0"));
const minutes = Array.from({ length: 60 / props.minuteStep }, (_, i) =>
    String(i * props.minuteStep).padStart(2, "0"),
);

const selectedHour = ref("");
const selectedMinute = ref("");

const parsedTime = computed(() => {
    if (!props.modelValue) return { hour: "", minute: "" };
    const [hour, minute] = props.modelValue.split(":");
    return { hour: hour || "", minute: minute || "" };
});

watch(
    () => props.modelValue,
    (newVal) => {
        if (newVal) {
            const { hour, minute } = parsedTime.value;
            selectedHour.value = hour;
            selectedMinute.value = minute;
        }
    },
    { immediate: true },
);

const handleHourChange = (hour: AcceptableValue) => {
    selectedHour.value = hour === null ? "" : String(hour);
    emitTime();
};

const handleMinuteChange = (minute: AcceptableValue) => {
    selectedMinute.value = minute === null ? "" : String(minute);
    emitTime();
};

const emitTime = () => {
    if (selectedHour.value && selectedMinute.value) {
        emit(
            "update:modelValue",
            `${selectedHour.value}:${selectedMinute.value}`,
        );
    }
};
</script>

<template>
    <div class="flex items-center gap-2">
        <div class="relative flex-1">
            <Select
                :model-value="selectedHour"
                @update:model-value="handleHourChange"
                :disabled="disabled"
            >
                <SelectTrigger class="w-full">
                    <div class="flex items-center gap-2">
                        <Clock class="h-4 w-4 text-muted-foreground" />
                        <SelectValue :placeholder="placeholder">
                            {{ selectedHour || "时" }}
                        </SelectValue>
                    </div>
                </SelectTrigger>
                <SelectContent class="max-h-48">
                    <SelectItem v-for="hour in hours" :key="hour" :value="hour">
                        {{ hour }}时
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>
        <span class="text-muted-foreground">:</span>
        <Select
            :model-value="selectedMinute"
            @update:model-value="handleMinuteChange"
            :disabled="disabled"
        >
            <SelectTrigger class="w-full">
                <SelectValue placeholder="分">
                    {{ selectedMinute || "分" }}
                </SelectValue>
            </SelectTrigger>
            <SelectContent class="max-h-48">
                <SelectItem
                    v-for="minute in minutes"
                    :key="minute"
                    :value="minute"
                >
                    {{ minute }}分
                </SelectItem>
            </SelectContent>
        </Select>
    </div>
</template>
