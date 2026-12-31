<script setup lang="ts">
import { TrendingDown, TrendingUp } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed } from 'vue';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';

interface Props {
    label: string;
    value: string | number;
    /** 较上期变化（正=涨 emerald / 负=跌 rose）；label 如「较上月」 */
    delta?: { value: number; label?: string };
    /** 迷你趋势线（时间正序）；少于 2 个点不渲染 */
    trend?: number[];
    icon?: LucideIcon;
    /** 数值强调色 */
    tone?: 'default' | 'positive' | 'negative' | 'warning';
    /** 追加在数值上的补充说明（如 / 共 20） */
    suffix?: string;
    valueClass?: string;
    /** 紧凑模式：窄内边距 + 小字号，KPI 一行多卡场景 */
    compact?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    tone: 'default',
    valueClass: '',
    compact: false,
});

const toneClass = computed(
    () =>
        (
            {
                default: 'text-foreground',
                positive: 'text-emerald-600 dark:text-emerald-400',
                negative: 'text-red-600 dark:text-red-400',
                warning: 'text-amber-600 dark:text-amber-400',
            } as const
        )[props.tone],
);

/** Catmull-Rom 样条平滑的 sparkline 路径（Kokonut Metric Card 口径的精简版） */
const spark = computed(() => {
    const data = props.trend ?? [];

    if (data.length < 2) {
        return null;
    }

    const W = 100;
    const H = 36;
    const PAD = 4;
    const min = Math.min(...data);
    const max = Math.max(...data);
    const span = max - min || 1;

    const points = data.map((value, index) => ({
        x: (index / (data.length - 1)) * W,
        y: PAD + (1 - (value - min) / span) * (H - 2 * PAD),
    }));

    let line = `M ${points[0]!.x.toFixed(2)} ${points[0]!.y.toFixed(2)}`;

    for (let i = 0; i < points.length - 1; i++) {
        const p0 = points[Math.max(0, i - 1)]!;
        const p1 = points[i]!;
        const p2 = points[i + 1]!;
        const p3 = points[Math.min(points.length - 1, i + 2)]!;

        line += ` C ${(p1.x + (p2.x - p0.x) / 6).toFixed(2)} ${(
            p1.y +
            (p2.y - p0.y) / 6
        ).toFixed(2)}, ${(p2.x - (p3.x - p1.x) / 6).toFixed(2)} ${(
            p2.y -
            (p3.y - p1.y) / 6
        ).toFixed(2)}, ${p2.x.toFixed(2)} ${p2.y.toFixed(2)}`;
    }

    return {
        line,
        area: `${line} L ${W} ${H} L 0 ${H} Z`,
        width: W,
        height: H,
    };
});
</script>

<template>
    <Card class="select-none">
        <CardContent :class="compact ? 'p-3.5' : 'p-5'">
            <div class="flex items-start justify-between">
                <p class="text-sm text-muted-foreground">{{ label }}</p>
                <component
                    :is="icon"
                    v-if="icon"
                    class="mt-0.5 h-5 w-5 text-muted-foreground/60"
                />
            </div>

            <p
                class="flex items-baseline gap-2 font-semibold tracking-tight tabular-nums"
                :class="[
                    toneClass,
                    valueClass || (compact ? 'text-2xl' : 'text-4xl'),
                    compact ? 'mt-1.5' : 'mt-3',
                ]"
            >
                {{ value }}
                <span
                    v-if="suffix"
                    class="text-sm font-normal text-muted-foreground"
                >
                    {{ suffix }}
                </span>
            </p>

            <div
                class="flex h-5 items-center gap-1.5 text-sm"
                :class="compact ? 'mt-0.5' : 'mt-1'"
            >
                <span
                    v-if="delta"
                    class="flex items-center gap-0.5 font-medium"
                    :class="
                        delta.value >= 0
                            ? 'text-emerald-700 dark:text-emerald-400'
                            : 'text-red-600 dark:text-red-400'
                    "
                >
                    <TrendingUp v-if="delta.value >= 0" class="h-3.5 w-3.5" />
                    <TrendingDown v-else class="h-3.5 w-3.5" />
                    {{ Math.abs(delta.value) }}%
                </span>
                <span
                    v-if="delta?.label"
                    class="truncate text-muted-foreground"
                >
                    {{ delta.label }}
                </span>
            </div>

            <svg
                v-if="spark"
                :viewBox="`0 0 ${spark.width} ${spark.height}`"
                preserveAspectRatio="none"
                :class="compact ? 'mt-2 h-6 w-full' : 'mt-3 h-9 w-full'"
                aria-hidden="true"
            >
                <path :d="spark.area" class="fill-foreground/[0.05]" />
                <path
                    :d="spark.line"
                    class="stroke-foreground"
                    fill="none"
                    stroke-width="2"
                    vector-effect="non-scaling-stroke"
                />
            </svg>
        </CardContent>
    </Card>
</template>
