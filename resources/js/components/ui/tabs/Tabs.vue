<script setup lang="ts">
import { ref, provide, watch } from "vue";

interface Tab {
    value: string;
    label: string;
}

interface Props {
    tabs: Tab[];
    defaultValue?: string;
    modelValue?: string;
}

const props = withDefaults(defineProps<Props>(), {
    defaultValue: "",
    modelValue: undefined,
});

const emit = defineEmits<{
    (e: "update:modelValue", value: string): void;
}>();

const activeTab = ref(
    props.modelValue || props.defaultValue || props.tabs[0]?.value || "",
);

watch(
    () => props.modelValue,
    (value) => {
        if (value !== undefined && value !== activeTab.value) {
            activeTab.value = value;
        }
    },
);

const setActiveTab = (value: string) => {
    activeTab.value = value;
    emit("update:modelValue", value);
};

provide("activeTab", activeTab);
provide("setActiveTab", setActiveTab);
</script>

<template>
    <div class="space-y-4">
        <div class="border-b">
            <div class="-mx-1 flex gap-4 overflow-x-auto px-1">
                <button
                    v-for="tab in tabs"
                    :key="tab.value"
                    type="button"
                    @click="setActiveTab(tab.value)"
                    :class="[
                        'shrink-0 border-b-2 px-4 py-2 text-sm font-medium transition-colors',
                        activeTab === tab.value
                            ? 'border-primary text-primary'
                            : 'border-transparent text-muted-foreground hover:text-foreground',
                    ]"
                >
                    {{ tab.label }}
                </button>
            </div>
        </div>
        <slot :activeTab="activeTab" />
    </div>
</template>
