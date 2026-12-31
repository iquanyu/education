<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';

export type SkillItemOption = {
    id: number;
    name: string;
    category_id: number;
    category_name: string;
    grades?: string[];
};

const props = defineProps<{
    items: SkillItemOption[];
    /** 本场场合年级；有值时默认只展示关联该年级或已选的知识点 */
    focusGrades?: string[];
}>();

const selectedIds = defineModel<number[]>('selectedIds', { required: true });

const showAll = ref(false);

const focusSet = computed(() => new Set(props.focusGrades ?? []));

const hasFocus = computed(() => focusSet.value.size > 0);

watch(
    () => props.focusGrades?.join('|') ?? '',
    () => {
        showAll.value = false;
    },
);

const isSelected = (id: number) => selectedIds.value.includes(id);

const isFocused = (item: SkillItemOption) =>
    hasFocus.value &&
    (item.grades ?? []).some((grade) => focusSet.value.has(grade));

const visibleItems = computed(() => {
    if (!hasFocus.value || showAll.value) {
        return props.items;
    }

    return props.items.filter(
        (item) =>
            isSelected(item.id) ||
            isFocused(item) ||
            (item.grades ?? []).length === 0,
    );
});

const hiddenCount = computed(() => {
    if (!hasFocus.value || showAll.value) {
        return 0;
    }

    return Math.max(0, props.items.length - visibleItems.value.length);
});

const grouped = computed(() => {
    const byCategory = new Map<
        number,
        { name: string; items: SkillItemOption[] }
    >();

    for (const item of visibleItems.value) {
        if (!byCategory.has(item.category_id)) {
            byCategory.set(item.category_id, {
                name: item.category_name,
                items: [],
            });
        }
        byCategory.get(item.category_id)!.items.push(item);
    }

    return Array.from(byCategory.entries()).map(([categoryId, group]) => ({
        categoryId,
        name: group.name,
        items: group.items,
    }));
});

const toggle = (id: number, checked: boolean | 'indeterminate') => {
    const on = checked === true;

    if (on && !selectedIds.value.includes(id)) {
        selectedIds.value = [...selectedIds.value, id];
        return;
    }

    if (!on) {
        selectedIds.value = selectedIds.value.filter((value) => value !== id);
    }
};
</script>

<template>
    <div v-if="items.length === 0" class="text-sm text-muted-foreground">
        暂无知识点
    </div>
    <div v-else class="space-y-3">
        <div
            v-if="hasFocus"
            class="flex flex-wrap items-center justify-between gap-2 text-sm"
        >
            <span class="text-muted-foreground tabular-nums"
                >已选 {{ selectedIds.length }}</span
            >
            <button
                v-if="hiddenCount > 0 || showAll"
                type="button"
                class="text-primary hover:underline"
                @click="showAll = !showAll"
            >
                {{ showAll ? '只看本年级相关' : `显示其余 ${hiddenCount} 项` }}
            </button>
        </div>

        <div v-if="grouped.length === 0" class="text-sm text-muted-foreground">
            没有与本年级关联的知识点
        </div>

        <div
            v-for="category in grouped"
            :key="category.categoryId"
            class="space-y-2"
        >
            <p class="text-xs text-muted-foreground">{{ category.name }}</p>
            <div class="flex flex-wrap gap-x-4 gap-y-2">
                <label
                    v-for="item in category.items"
                    :key="item.id"
                    class="flex cursor-pointer items-center gap-2 text-sm"
                    :class="
                        isFocused(item) || isSelected(item.id)
                            ? ''
                            : 'text-muted-foreground'
                    "
                >
                    <Checkbox
                        :model-value="isSelected(item.id)"
                        @update:model-value="
                            (value: boolean | 'indeterminate') =>
                                toggle(item.id, value)
                        "
                    />
                    <span>{{ item.name }}</span>
                </label>
            </div>
        </div>
    </div>
</template>
