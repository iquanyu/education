<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArcElement, Chart as ChartJS, Legend, Tooltip } from 'chart.js';
import {
    Award,
    BookOpen,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ArrowLeft,
    FileText,
    List,
    Pencil,
    Plus,
    Target,
    Trash2,
    TrendingDown,
    TrendingUp,
    Users,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Doughnut } from 'vue-chartjs';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

const RESULTS_PAGE_SIZE = 20;

ChartJS.register(ArcElement, Tooltip, Legend);

interface ExamResultRow {
    id: number | null;
    score: number | null;
    total_score: number | null;
    percentage: number | null;
    grade: string | null;
    grade_label: string | null;
    trend: string | null;
    remark: string | null;
    essay_topic: string | null;
    recorded: boolean;
    student: {
        id: number;
        name: string;
        school_id: number | null;
        grade: string | null;
    } | null;
}

interface EssayTopic {
    id: number;
    school_id: number;
    school_name: string | null;
    grade: string;
    topic: string;
}

interface SkillItem {
    id: number;
    name: string;
    category_id: number;
    category_name: string;
    grade: string;
}

const props = defineProps<{
    exam: {
        id: number;
        name: string;
        display_name: string;
        half_year_label: string | null;
        exam_date: string;
        exam_type: string;
        exam_type_label: string;
    };
    essayTopics: EssayTopic[];
    skillItems: SkillItem[];
    results: ExamResultRow[];
    stats: {
        total_students: number;
        recorded_students: number;
        average_score: number | null;
        max_score: number | null;
        min_score: number | null;
        pass_rate: number;
        pass_percent: number;
    };
    distribution: {
        ge_97: number;
        ge_95: number;
        ge_90: number;
        ge_80: number;
        below_80: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '考试管理', href: '/admin/exams' },
            { title: '考试详情', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const essayTopicsOpen = ref(false);
const skillItemsOpen = ref(false);
const showDeleteDialog = ref(false);
const resultsPage = ref(1);

const skillItemsByGrade = computed(() => {
    const byGrade = new Map<
        string,
        Map<number, { label: string; names: string[] }>
    >();

    for (const item of props.skillItems) {
        const grade = item.grade || '未分年级';
        if (!byGrade.has(grade)) {
            byGrade.set(grade, new Map());
        }
        const byCategory = byGrade.get(grade)!;
        if (!byCategory.has(item.category_id)) {
            byCategory.set(item.category_id, {
                label: item.category_name,
                names: [],
            });
        }
        byCategory.get(item.category_id)!.names.push(item.name);
    }

    return Array.from(byGrade.entries()).map(([grade, categories]) => ({
        grade,
        categories: Array.from(categories.values()),
    }));
});

const resultsLastPage = computed(() =>
    Math.max(1, Math.ceil(props.results.length / RESULTS_PAGE_SIZE)),
);

const pagedResults = computed(() => {
    const start = (resultsPage.value - 1) * RESULTS_PAGE_SIZE;

    return props.results.slice(start, start + RESULTS_PAGE_SIZE);
});

const resultsRange = computed(() => {
    if (props.results.length === 0) {
        return { from: 0, to: 0 };
    }

    const from = (resultsPage.value - 1) * RESULTS_PAGE_SIZE + 1;
    const to = Math.min(
        resultsPage.value * RESULTS_PAGE_SIZE,
        props.results.length,
    );

    return { from, to };
});

watch(
    () => props.results.length,
    () => {
        if (resultsPage.value > resultsLastPage.value) {
            resultsPage.value = resultsLastPage.value;
        }
    },
);

const confirmDelete = () => {
    router.delete(`/admin/exams/${props.exam.id}`);
};

const distributionMeta: Record<
    keyof typeof props.distribution,
    { label: string; chartColor: string; dotClass: string }
> = {
    ge_97: {
        label: '97–100',
        chartColor: 'rgba(34, 197, 94, 0.85)',
        dotClass: 'bg-green-500',
    },
    ge_95: {
        label: '95–97',
        chartColor: 'rgba(59, 130, 246, 0.85)',
        dotClass: 'bg-blue-500',
    },
    ge_90: {
        label: '90–95',
        chartColor: 'rgba(234, 179, 8, 0.85)',
        dotClass: 'bg-yellow-500',
    },
    ge_80: {
        label: '80–90',
        chartColor: 'rgba(249, 115, 22, 0.85)',
        dotClass: 'bg-orange-500',
    },
    below_80: {
        label: '80以下',
        chartColor: 'rgba(239, 68, 68, 0.85)',
        dotClass: 'bg-red-500',
    },
};

const distributionTotal = computed(() =>
    Object.values(props.distribution).reduce((sum, n) => sum + n, 0),
);

const distributionItems = computed(() => {
    const total = distributionTotal.value;

    return (
        Object.keys(distributionMeta) as (keyof typeof props.distribution)[]
    ).map((key) => ({
        key,
        label: distributionMeta[key].label,
        count: props.distribution[key],
        color: distributionMeta[key].dotClass,
        chartColor: distributionMeta[key].chartColor,
        percent:
            total > 0 ? Math.round((props.distribution[key] / total) * 100) : 0,
    }));
});

const distributionChartData = computed(() => {
    const items = distributionItems.value.filter((item) => item.count > 0);

    return {
        labels: items.map((item) => item.label),
        datasets: [
            {
                data: items.map((item) => item.count),
                backgroundColor: items.map((item) => item.chartColor),
                borderWidth: 2,
                borderColor: '#fff',
                hoverOffset: 4,
            },
        ],
    };
});

const distributionChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    cutout: '62%',
    plugins: {
        legend: {
            display: false,
        },
        tooltip: {
            callbacks: {
                label: (context: { label?: string; parsed: number }) => {
                    const total = distributionTotal.value;
                    const value = context.parsed;
                    const percent =
                        total > 0 ? Math.round((value / total) * 100) : 0;

                    return ` ${context.label ?? ''}: ${value} 人（${percent}%）`;
                },
            },
        },
    },
};

const getTrendLabel = (trend: string | null): string => {
    const labels: Record<string, string> = {
        up: '上升',
        down: '下降',
        stable: '持平',
    };

    return (trend ? labels[trend] : undefined) || '持平';
};

const getTrendClass = (trend: string | null): string => {
    const classes: Record<string, string> = {
        up: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
        down: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
        stable: 'bg-muted text-muted-foreground',
    };

    return (trend ? classes[trend] : undefined) || classes.stable;
};
</script>

<template>
    <Head :title="`考试详情 - ${exam.display_name}`" />

    <div class="space-y-6 p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ exam.display_name }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ exam.exam_type_label }} · {{ exam.exam_date }}
                </p>
            </div>
            <div class="flex gap-2">
                <Link href="/admin/exams">
                    <Button variant="outline" size="sm" class="gap-1">
                        <ArrowLeft class="size-4" /> 返回考试列表
                    </Button>
                </Link>
                <Link :href="`/admin/exams/${exam.id}/edit`">
                    <Button variant="outline" size="sm">
                        <Pencil class="mr-2 h-4 w-4" />
                        编辑
                    </Button>
                </Link>
                <Link :href="`/admin/exams/${exam.id}/results/create`">
                    <Button size="sm">
                        <Plus class="mr-2 h-4 w-4" />
                        录入成绩
                    </Button>
                </Link>
                <Button
                    variant="destructive"
                    size="sm"
                    @click="showDeleteDialog = true"
                >
                    <Trash2 class="mr-2 h-4 w-4" />
                    删除
                </Button>
            </div>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <TrendingUp class="h-4 w-4" />
                    成绩概览
                </CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div class="flex items-center gap-3 rounded-lg bg-muted/30 p-3">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-blue-100 dark:bg-blue-900/30"
                    >
                        <Users
                            class="h-5 w-5 text-blue-600 dark:text-blue-400"
                        />
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm text-muted-foreground">应考 / 实考</p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ stats.total_students }} /
                            {{ stats.recorded_students }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3 rounded-lg bg-muted/30 p-3">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-green-100 dark:bg-green-900/30"
                    >
                        <TrendingUp
                            class="h-5 w-5 text-green-600 dark:text-green-400"
                        />
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm text-muted-foreground">平均分</p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ stats.average_score ?? '—' }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3 rounded-lg bg-muted/30 p-3">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-purple-100 dark:bg-purple-900/30"
                    >
                        <Target
                            class="h-5 w-5 text-purple-600 dark:text-purple-400"
                        />
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm text-muted-foreground">及格率</p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ stats.pass_rate }}%
                        </p>
                        <p class="text-xs text-muted-foreground">
                            按应考人数，得分率 ≥ {{ stats.pass_percent }}%
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3 rounded-lg bg-muted/30 p-3">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-yellow-100 dark:bg-yellow-900/30"
                    >
                        <Award
                            class="h-5 w-5 text-yellow-600 dark:text-yellow-400"
                        />
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm text-muted-foreground">最高分</p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ stats.max_score ?? '—' }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3 rounded-lg bg-muted/30 p-3">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-orange-100 dark:bg-orange-900/30"
                    >
                        <TrendingDown
                            class="h-5 w-5 text-orange-600 dark:text-orange-400"
                        />
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm text-muted-foreground">最低分</p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ stats.min_score ?? '—' }}
                        </p>
                    </div>
                </div>
            </CardContent>
        </Card>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,18rem)_1fr]">
            <Card class="h-fit">
                <CardHeader>
                    <CardTitle class="text-base">成绩分布</CardTitle>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="distributionTotal === 0"
                        class="py-8 text-center text-sm text-muted-foreground"
                    >
                        暂无成绩数据
                    </p>
                    <div v-else class="space-y-4">
                        <div class="relative mx-auto h-40 w-40">
                            <Doughnut
                                :data="distributionChartData"
                                :options="distributionChartOptions"
                            />
                            <div
                                class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center"
                            >
                                <span
                                    class="text-xl leading-none font-bold tabular-nums"
                                    >{{ distributionTotal }}</span
                                >
                                <span class="mt-1 text-xs text-muted-foreground"
                                    >参考</span
                                >
                            </div>
                        </div>
                        <div class="space-y-1">
                            <div
                                v-for="item in distributionItems"
                                :key="item.key"
                                class="flex items-center justify-between gap-2 rounded-md px-1 py-1 text-sm"
                            >
                                <div class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="h-2.5 w-2.5 shrink-0 rounded-full"
                                        :class="item.color"
                                    />
                                    <span>{{ item.label }}</span>
                                </div>
                                <span
                                    class="shrink-0 text-muted-foreground tabular-nums"
                                >
                                    {{ item.count }} · {{ item.percent }}%
                                </span>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card class="min-w-0">
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <List class="h-4 w-4" />
                        成绩列表
                    </CardTitle>
                </CardHeader>
                <CardContent class="p-0">
                    <div class="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow class="bg-muted/50 hover:bg-muted/50">
                                    <TableHead class="font-semibold"
                                        >学员姓名</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >作文题目</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >成绩</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >等级</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >趋势</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >备注</TableHead
                                    >
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-if="results.length === 0">
                                    <TableCell
                                        colspan="6"
                                        class="h-32 text-center text-muted-foreground"
                                    >
                                        暂无在读学员
                                    </TableCell>
                                </TableRow>
                                <TableRow
                                    v-for="(result, index) in pagedResults"
                                    :key="
                                        result.student?.id ?? result.id ?? index
                                    "
                                >
                                    <TableCell class="font-medium">
                                        {{ result.student?.name ?? '-' }}
                                    </TableCell>
                                    <TableCell
                                        class="max-w-[10rem] truncate"
                                        :title="result.essay_topic || undefined"
                                    >
                                        {{ result.essay_topic || '—' }}
                                    </TableCell>
                                    <TableCell>
                                        <template v-if="result.recorded">
                                            <span class="font-semibold">{{
                                                result.score
                                            }}</span>
                                            <span class="text-muted-foreground">
                                                / {{ result.total_score }}</span
                                            >
                                        </template>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                            >未录入</span
                                        >
                                    </TableCell>
                                    <TableCell>
                                        {{ result.grade_label || '—' }}
                                    </TableCell>
                                    <TableCell>
                                        <span
                                            v-if="result.recorded"
                                            class="rounded px-1.5 py-0.5 text-xs"
                                            :class="getTrendClass(result.trend)"
                                        >
                                            {{ getTrendLabel(result.trend) }}
                                        </span>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                            >—</span
                                        >
                                    </TableCell>
                                    <TableCell>
                                        {{ result.remark || '-' }}
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                    <div
                        v-if="resultsLastPage > 1"
                        class="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 text-sm text-muted-foreground"
                    >
                        <span>
                            第 {{ resultsRange.from }}–{{
                                resultsRange.to
                            }}
                            名，共 {{ results.length }} 名
                        </span>
                        <div class="flex items-center gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="resultsPage <= 1"
                                @click="resultsPage -= 1"
                            >
                                <ChevronLeft class="mr-1 h-4 w-4" />
                                上一页
                            </Button>
                            <span class="tabular-nums">
                                {{ resultsPage }} / {{ resultsLastPage }}
                            </span>
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="resultsPage >= resultsLastPage"
                                @click="resultsPage += 1"
                            >
                                下一页
                                <ChevronRight class="ml-1 h-4 w-4" />
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Collapsible v-model:open="skillItemsOpen">
            <Card>
                <CardHeader>
                    <div class="flex items-center justify-between">
                        <CardTitle class="flex items-center gap-2 text-base">
                            <BookOpen class="h-4 w-4" />
                            本场知识点
                            <span
                                class="text-sm font-normal text-muted-foreground"
                            >
                                {{ skillItems.length }} 项
                            </span>
                        </CardTitle>
                        <CollapsibleTrigger as-child>
                            <Button variant="ghost" size="sm" class="gap-1">
                                {{ skillItemsOpen ? '收起' : '展开' }}
                                <ChevronDown
                                    class="h-4 w-4 transition-transform"
                                    :class="skillItemsOpen ? 'rotate-180' : ''"
                                />
                            </Button>
                        </CollapsibleTrigger>
                    </div>
                </CardHeader>
                <CollapsibleContent>
                    <CardContent>
                        <p
                            v-if="skillItems.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            本场还没选知识点，
                            <Link
                                :href="`/admin/exams/${exam.id}/edit`"
                                class="text-primary hover:underline"
                            >
                                去编辑补充
                            </Link>
                        </p>
                        <div v-else class="space-y-4">
                            <div
                                v-for="gradeGroup in skillItemsByGrade"
                                :key="gradeGroup.grade"
                                class="space-y-2"
                            >
                                <p class="text-sm font-medium">
                                    {{ gradeGroup.grade }}
                                </p>
                                <div
                                    v-for="category in gradeGroup.categories"
                                    :key="`${gradeGroup.grade}-${category.label}`"
                                    class="rounded-lg border p-3"
                                >
                                    <p
                                        class="mb-2 text-xs text-muted-foreground"
                                    >
                                        {{ category.label }}
                                    </p>
                                    <div class="flex flex-wrap gap-2">
                                        <Badge
                                            v-for="name in category.names"
                                            :key="`${gradeGroup.grade}-${category.label}-${name}`"
                                            variant="secondary"
                                        >
                                            {{ name }}
                                        </Badge>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </CollapsibleContent>
            </Card>
        </Collapsible>

        <Collapsible v-model:open="essayTopicsOpen">
            <Card>
                <CardHeader>
                    <div class="flex items-center justify-between">
                        <CardTitle class="flex items-center gap-2 text-base">
                            <FileText class="h-4 w-4" />
                            作文题目
                            <span
                                class="text-sm font-normal text-muted-foreground"
                            >
                                {{ essayTopics.length }} 条
                            </span>
                        </CardTitle>
                        <CollapsibleTrigger as-child>
                            <Button variant="ghost" size="sm" class="gap-1">
                                {{ essayTopicsOpen ? '收起' : '展开' }}
                                <ChevronDown
                                    class="h-4 w-4 transition-transform"
                                    :class="essayTopicsOpen ? 'rotate-180' : ''"
                                />
                            </Button>
                        </CollapsibleTrigger>
                    </div>
                </CardHeader>
                <CollapsibleContent>
                    <CardContent class="p-0">
                        <p
                            v-if="essayTopics.length === 0"
                            class="p-6 text-sm text-muted-foreground"
                        >
                            暂未配置，
                            <Link
                                :href="`/admin/exams/${exam.id}/edit`"
                                class="text-primary hover:underline"
                            >
                                去编辑补充
                            </Link>
                        </p>
                        <div v-else class="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow
                                        class="bg-muted/50 hover:bg-muted/50"
                                    >
                                        <TableHead class="w-36 font-semibold"
                                            >学校</TableHead
                                        >
                                        <TableHead class="w-24 font-semibold"
                                            >年级</TableHead
                                        >
                                        <TableHead class="font-semibold"
                                            >题目</TableHead
                                        >
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow
                                        v-for="item in essayTopics"
                                        :key="item.id"
                                    >
                                        <TableCell
                                            class="text-muted-foreground"
                                        >
                                            {{ item.school_name || '未知学校' }}
                                        </TableCell>
                                        <TableCell>{{ item.grade }}</TableCell>
                                        <TableCell class="font-medium">{{
                                            item.topic
                                        }}</TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </CollapsibleContent>
            </Card>
        </Collapsible>

        <ConfirmDialog
            v-model:open="showDeleteDialog"
            title="确认删除考试"
            description="确定要删除这个考试吗？删除考试将同时删除所有相关成绩。"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="confirmDelete"
        />
    </div>
</template>
