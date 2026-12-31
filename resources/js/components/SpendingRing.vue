<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

interface RingCategory {
    name: string;
    amount: number;
    /** Tailwind 描边类，如 stroke-chart-1（圆点自动换成 fill-） */
    color: string;
    /** 图例/中心显示文本（缺省用 amount） */
    label?: string;
}

interface Props {
    title?: string;
    categories: RingCategory[];
    /** 中心固定展示（不随选中段切换）；缺省则跟随选中段 */
    center?: { label: string; value: string; caption?: string };
}

const props = defineProps<Props>();

const total = computed(() =>
    props.categories.reduce((sum, item) => sum + item.amount, 0),
);

const selectedIndex = ref(0);

// 数据变化时保持选中索引有效
watch(
    () => props.categories.length,
    (length) => {
        if (selectedIndex.value >= length) {
            selectedIndex.value = 0;
        }
    },
);

const selected = computed(
    () => props.categories[selectedIndex.value] ?? props.categories[0],
);

const selectedPercent = computed(() => {
    if (total.value === 0) {
        return 0;
    }

    return Math.round(((selected.value?.amount ?? 0) / total.value) * 100);
});

/** 中心展示：固定 center 优先，否则跟随选中段（名称+数值+占比） */
const centerContent = computed(() => {
    if (props.center) {
        return props.center;
    }

    const current = selected.value;

    return {
        label: current?.name ?? '',
        value: current?.label ?? String(current?.amount ?? 0),
        caption: total.value === 0 ? undefined : `${selectedPercent.value}%`,
    };
});

const SIZE = 240;
const CENTER = 120;
const RADIUS = 90;
const STROKE = 22;
const GAP = 2.4;

interface Segment {
    path: string;
    color: string;
}

/** 弧线路径（Kokonut Spending Ring 口径：path 弧线而非 dasharray，细段自动缩 gap） */
const segments = computed<Segment[]>(() => {
    if (total.value === 0 || props.categories.length === 0) {
        return [];
    }

    const arcs: Segment[] = [];
    let angle = -90;

    for (const category of props.categories) {
        const sweep = (category.amount / total.value) * 360;

        if (sweep <= 0) {
            continue;
        }

        // 细段先让出 gap，快消失时归零（Kokonut: thin slice gives up its gap）
        const gap = Math.min(GAP, sweep * 0.6);
        const start = angle + gap / 2;
        const end = angle + sweep - gap / 2;

        if (end > start) {
            const startRad = ((start - 90) * Math.PI) / 180;
            const endRad = ((end - 90) * Math.PI) / 180;

            const x0 = CENTER + RADIUS * Math.cos(startRad);
            const y0 = CENTER + RADIUS * Math.sin(startRad);
            const x1 = CENTER + RADIUS * Math.cos(endRad);
            const y1 = CENTER + RADIUS * Math.sin(endRad);
            const largeArc = end - start > 180 ? 1 : 0;

            arcs.push({
                path: `M ${x0.toFixed(2)} ${y0.toFixed(2)} A ${RADIUS} ${RADIUS} 0 ${largeArc} 1 ${x1.toFixed(2)} ${y1.toFixed(2)}`,
                color: category.color,
            });
        }

        angle += sweep;
    }

    return arcs;
});

const dotClass = (color: string) => color.replace('stroke-', 'fill-');

const select = (index: number) => {
    selectedIndex.value = index;
};
</script>

<template>
    <Card class="select-none">
        <CardHeader v-if="title">
            <CardTitle class="text-base">{{ title }}</CardTitle>
        </CardHeader>
        <CardContent>
            <div class="relative mx-auto aspect-square max-w-[240px]">
                <svg
                    :viewBox="`0 0 ${SIZE} ${SIZE}`"
                    class="w-full"
                    role="img"
                    :aria-label="title ?? '占比环'"
                >
                    <g
                        v-for="(segment, index) in segments"
                        :key="categories[index]?.name"
                        :class="
                            selectedIndex === index
                                ? 'opacity-100'
                                : 'opacity-40 dark:opacity-50'
                        "
                        class="cursor-pointer transition-opacity duration-200"
                        @click="select(index)"
                    >
                        <path
                            :d="segment.path"
                            :class="segment.color"
                            :stroke-width="
                                selectedIndex === index ? STROKE + 8 : STROKE
                            "
                            fill="none"
                            stroke-linecap="round"
                            class="transition-all duration-200"
                        />
                    </g>
                </svg>

                <div
                    class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center"
                >
                    <p
                        class="flex items-center gap-1 text-xs text-muted-foreground"
                    >
                        <span
                            v-if="selected"
                            class="size-1.5 rounded-full"
                            :class="dotClass(selected.color)"
                        />
                        <span class="max-w-[7rem] truncate">
                            {{ centerContent.label }}
                        </span>
                    </p>
                    <p
                        class="mt-1 font-semibold tabular-nums"
                        :class="
                            String(centerContent.value).length > 14
                                ? 'text-lg'
                                : 'text-2xl'
                        "
                    >
                        {{ centerContent.value }}
                    </p>
                    <p
                        v-if="centerContent.caption"
                        class="text-xs text-muted-foreground"
                    >
                        {{ centerContent.caption }}
                    </p>
                </div>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-1">
                <button
                    v-for="(category, index) in categories"
                    :key="category.name"
                    type="button"
                    class="flex items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors"
                    :class="
                        selectedIndex === index
                            ? 'bg-muted'
                            : 'hover:bg-muted/50'
                    "
                    @click="select(index)"
                >
                    <span
                        class="size-2 shrink-0 rounded-full"
                        :class="dotClass(category.color)"
                    />
                    <span class="truncate" :title="category.name">
                        {{ category.name }}
                    </span>
                    <span class="ml-auto font-medium tabular-nums">
                        {{ category.label ?? category.amount }}
                    </span>
                </button>
            </div>
        </CardContent>
    </Card>
</template>
