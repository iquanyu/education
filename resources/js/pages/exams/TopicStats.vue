<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { BarChart3 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Card, CardContent } from '@/components/ui/card';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import { Progress } from '@/components/ui/progress';
import type { BreadcrumbItem } from '@/types';

interface FrequencyRow {
    topic: string;
    occurrence_count: number;
    exam_count: number;
    school_count: number;
    percent: number;
    exams: {
        id: number;
        name: string;
        display_name: string;
        exam_date: string;
    }[];
}

interface GradeBlock {
    grade: string;
    totals: {
        topic_rows: number;
        distinct_topics: number;
        exams: number;
    };
    rows: FrequencyRow[];
}

const props = defineProps<{
    filters: {
        exam_type: string;
        term: string;
    };
    term_label: string;
    term_months: string;
    totals: {
        topic_rows: number;
        distinct_topics: number;
        exams: number;
        grades: number;
    };
    by_grade: GradeBlock[];
    examTypeOptions: Record<string, string>;
    termOptions: Record<string, string>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '考试管理', href: '/admin/exams' },
            { title: '作文题出现次数', href: '/admin/exams/topic-stats' },
        ] satisfies BreadcrumbItem[],
    },
});

const termFilter = ref(props.filters.term);
const examTypeFilter = ref(props.filters.exam_type);

watch([termFilter, examTypeFilter], () => {
    router.get(
        '/admin/exams/topic-stats',
        {
            term: termFilter.value,
            exam_type: examTypeFilter.value,
        },
        { preserveState: true, preserveScroll: true },
    );
});

const headerDescription = computed(
    () =>
        `${props.term_label} · ${props.examTypeOptions[props.filters.exam_type]} · ${props.totals.topic_rows} 条配置 · ${props.totals.distinct_topics} 道题 · ${props.totals.exams} 场考试`,
);

const maxOccurrenceByGrade = computed(() => {
    const map = new Map<string, number>();

    for (const block of props.by_grade) {
        const max = block.rows.reduce(
            (current, row) => Math.max(current, row.occurrence_count),
            0,
        );
        map.set(block.grade, Math.max(max, 1));
    }

    return map;
});

const barPercent = (grade: string, count: number): number => {
    const max = maxOccurrenceByGrade.value.get(grade) ?? 1;

    return Math.round((count / max) * 100);
};
</script>

<template>
    <Head title="作文题出现次数" />

    <div class="space-y-6 p-6">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">
                作文题出现次数
            </h1>
            <p class="text-sm text-muted-foreground">{{ headerDescription }}</p>
        </div>

        <Card>
            <CardContent class="flex flex-wrap items-end gap-4 p-4">
                <div class="w-36">
                    <NativeSelect v-model="termFilter">
                        <NativeSelectOption
                            v-for="(label, value) in termOptions"
                            :key="value"
                            :value="value"
                            :selected="termFilter === value"
                        >
                            {{ label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>
                <div class="w-36">
                    <NativeSelect v-model="examTypeFilter">
                        <NativeSelectOption
                            v-for="(label, value) in examTypeOptions"
                            :key="value"
                            :value="value"
                            :selected="examTypeFilter === value"
                        >
                            {{ label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>
                <p class="text-xs text-muted-foreground">{{ term_months }}</p>
            </CardContent>
        </Card>

        <Card v-if="by_grade.length === 0">
            <CardContent class="p-10 text-center text-sm text-muted-foreground">
                所选学期和类型下暂无作文题
            </CardContent>
        </Card>

        <div v-else class="grid gap-4 md:grid-cols-2">
            <Card v-for="block in by_grade" :key="block.grade">
                <CardContent class="space-y-3.5 p-4">
                    <p class="text-base font-semibold tracking-tight">
                        {{ block.grade }}
                    </p>

                    <div class="space-y-3">
                        <div
                            v-for="(row, index) in block.rows"
                            :key="`${block.grade}-${row.topic}`"
                            class="space-y-1.5"
                        >
                            <div
                                class="flex items-baseline justify-between gap-3 text-sm"
                            >
                                <span class="min-w-0 truncate">
                                    <span
                                        class="mr-1.5 text-muted-foreground tabular-nums"
                                        >{{ index + 1 }}.</span
                                    >
                                    {{ row.topic }}
                                </span>
                                <span class="shrink-0 font-medium tabular-nums">
                                    {{ row.occurrence_count }}
                                </span>
                            </div>
                            <Progress
                                :model-value="
                                    barPercent(
                                        block.grade,
                                        row.occurrence_count,
                                    )
                                "
                                class="h-1.5"
                            />
                            <div
                                v-if="row.exams.length"
                                class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
                            >
                                <Link
                                    v-for="exam in row.exams.slice(0, 2)"
                                    :key="exam.id"
                                    :href="`/admin/exams/${exam.id}`"
                                    class="text-primary hover:underline"
                                >
                                    {{ exam.display_name }}
                                </Link>
                                <span v-if="row.exams.length > 2">
                                    +{{ row.exams.length - 2 }}
                                </span>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
