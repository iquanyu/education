<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { BreadcrumbItem } from '@/types';

interface MatrixCell {
    id: number;
    name: string;
}

interface MatrixData {
    summary: { total: number; schools: number; grades: number };
    school_columns: { id: number; name: string; total: number }[];
    rows: {
        grade: string;
        total: number;
        cells: Record<string, MatrixCell[]>;
    }[];
}

interface ChannelsData {
    sources: { name: string; count: number }[];
    top_referrers: {
        id: number;
        name: string;
        count: number;
        referrals: { id: number; name: string }[];
    }[];
    month_new_total: number;
    month_new_referral: number;
    month_referral_share: number | null;
}

interface EgoData {
    center: {
        id: number;
        name: string;
        school: string | null;
        grade: string | null;
        class_name: string | null;
        community: string | null;
    };
    summary: {
        classmate: number;
        community: number;
        referrer: number;
        referral: number;
    };
    groups: Record<
        string,
        { id: number; name: string; grade: string | null }[]
    >;
}

const props = defineProps<{
    tab: string;
    filters: { school_id: number | null; student_id: number | null };
    schools: { id: number; name: string }[];
    matrix: MatrixData | null;
    channels: ChannelsData | null;
    ego: EgoData | null;
    trialFunnel: {
        month_trials: number;
        month_confirmed: number;
        conversion_rate: number | null;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '学员洞察', href: '/admin/insights' },
        ] satisfies BreadcrumbItem[],
    },
});

const tabs = [
    { value: 'matrix', label: '学校×年级矩阵' },
    { value: 'channels', label: '来源渠道' },
    { value: 'graph', label: '学员关系图' },
];

const groupLabels: Record<string, string> = {
    referrer: 'TA的推荐人',
    referral: 'TA推荐的学员',
    classmate: '同校同年级同班',
    community: '同小区',
};

const switchTab = (tab: string) => {
    router.get(
        '/admin/insights',
        {
            tab,
            school_id: props.filters.school_id || undefined,
            student_id: props.filters.student_id || undefined,
        },
        { preserveState: true },
    );
};

const switchSchool = (value: string) => {
    router.get(
        '/admin/insights',
        {
            tab: props.tab,
            school_id: value !== 'all' ? value : undefined,
        },
        { preserveState: true },
    );
};

const maxSourceCount = computed(() =>
    Math.max(1, ...(props.channels?.sources ?? []).map((s) => s.count)),
);
</script>

<template>
    <Head title="学员洞察" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">学员洞察</h1>
                <p class="text-sm text-muted-foreground">
                    在读学员结构、来源渠道与关系网络
                </p>
            </div>
            <div class="flex gap-2">
                <button
                    v-for="option in tabs"
                    :key="option.value"
                    class="rounded border px-3 py-1.5 text-sm"
                    :class="
                        tab === option.value
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-muted'
                    "
                    @click="switchTab(option.value)"
                >
                    {{ option.label }}
                </button>
            </div>
        </div>

        <!-- 试听转化漏斗（近 30 天） -->
        <div
            class="grid grid-cols-3 gap-px overflow-hidden rounded-xl border bg-border"
        >
            <div class="bg-card p-3.5">
                <p class="text-xs text-muted-foreground">近 30 天试听</p>
                <p class="mt-0.5 text-lg font-semibold tabular-nums">
                    {{ trialFunnel.month_trials }}
                    <span class="text-xs font-normal text-muted-foreground"
                        >人</span
                    >
                </p>
            </div>
            <div class="bg-card p-3.5">
                <p class="text-xs text-muted-foreground">已确认报名</p>
                <p class="mt-0.5 text-lg font-semibold tabular-nums">
                    {{ trialFunnel.month_confirmed }}
                    <span class="text-xs font-normal text-muted-foreground"
                        >人</span
                    >
                </p>
            </div>
            <div class="bg-card p-3.5">
                <p class="text-xs text-muted-foreground">试听转化率</p>
                <p
                    class="mt-0.5 text-lg font-semibold tabular-nums"
                    :class="
                        (trialFunnel.conversion_rate ?? 0) >= 50
                            ? 'text-emerald-600 dark:text-emerald-400'
                            : 'text-amber-600 dark:text-amber-400'
                    "
                >
                    {{ trialFunnel.conversion_rate ?? '—'
                    }}<span
                        v-if="trialFunnel.conversion_rate !== null"
                        class="text-xs font-normal text-muted-foreground"
                        >%</span
                    >
                </p>
            </div>
        </div>

        <!-- 矩阵 -->
        <template v-if="tab === 'matrix' && matrix">
            <div class="flex items-center gap-3">
                <span class="text-sm text-muted-foreground">学校筛选</span>
                <Select
                    :model-value="
                        filters.school_id ? String(filters.school_id) : 'all'
                    "
                    @update:model-value="switchSchool(String($event ?? 'all'))"
                >
                    <SelectTrigger class="w-48">
                        <SelectValue placeholder="全部学校" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">全部学校</SelectItem>
                        <SelectItem
                            v-for="school in schools"
                            :key="school.id"
                            :value="String(school.id)"
                        >
                            {{ school.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <Card>
                    <CardContent class="p-4 text-center">
                        <p class="text-2xl font-semibold tabular-nums">
                            {{ matrix.summary.total }}
                        </p>
                        <p class="text-xs text-muted-foreground">在读学员</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent class="p-4 text-center">
                        <p class="text-2xl font-semibold tabular-nums">
                            {{ matrix.summary.schools }}
                        </p>
                        <p class="text-xs text-muted-foreground">学校数</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent class="p-4 text-center">
                        <p class="text-2xl font-semibold tabular-nums">
                            {{ matrix.summary.grades }}
                        </p>
                        <p class="text-xs text-muted-foreground">年级数</p>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardContent class="overflow-x-auto p-4">
                    <table class="w-full border-collapse text-sm">
                        <thead>
                            <tr>
                                <th class="border p-2 text-left">年级</th>
                                <th
                                    v-for="column in matrix.school_columns"
                                    :key="column.id"
                                    class="border p-2 text-left"
                                >
                                    {{ column.name }}（{{ column.total }}）
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in matrix.rows" :key="row.grade">
                                <td class="border p-2 font-medium">
                                    {{ row.grade }}（{{ row.total }}）
                                </td>
                                <td
                                    v-for="column in matrix.school_columns"
                                    :key="column.id"
                                    class="border p-2 align-top"
                                >
                                    <template
                                        v-if="row.cells[String(column.id)]"
                                    >
                                        <div
                                            v-for="cell in row.cells[
                                                String(column.id)
                                            ]"
                                            :key="cell.id"
                                        >
                                            {{ cell.name }}
                                        </div>
                                    </template>
                                    <span v-else class="text-muted-foreground">
                                        —
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </template>

        <!-- 渠道 -->
        <template v-else-if="tab === 'channels' && channels">
            <div class="grid grid-cols-3 gap-3">
                <Card>
                    <CardContent class="p-4 text-center">
                        <p class="text-2xl font-semibold tabular-nums">
                            {{ channels.month_new_total }}
                        </p>
                        <p class="text-xs text-muted-foreground">本月新增</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent class="p-4 text-center">
                        <p class="text-2xl font-semibold tabular-nums">
                            {{ channels.month_new_referral }}
                        </p>
                        <p class="text-xs text-muted-foreground">本月转介绍</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent class="p-4 text-center">
                        <p class="text-2xl font-semibold tabular-nums">
                            {{
                                channels.month_referral_share === null
                                    ? '—'
                                    : `${Math.round(
                                          channels.month_referral_share * 100,
                                      )}%`
                            }}
                        </p>
                        <p class="text-xs text-muted-foreground">转介绍占比</p>
                    </CardContent>
                </Card>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">来源分布</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-2">
                        <div
                            v-for="source in channels.sources"
                            :key="source.name"
                            class="flex items-center gap-3"
                        >
                            <span class="w-20 text-sm">{{ source.name }}</span>
                            <div class="flex-1">
                                <div
                                    class="h-4 rounded bg-blue-100"
                                    :style="{
                                        width: `${
                                            (source.count / maxSourceCount) *
                                            100
                                        }%`,
                                    }"
                                />
                            </div>
                            <span class="w-8 text-right text-sm tabular-nums">
                                {{ source.count }}
                            </span>
                        </div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">推荐榜 Top 20</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-2">
                        <div
                            v-for="referrer in channels.top_referrers"
                            :key="referrer.id"
                            class="rounded border p-2"
                        >
                            <p class="text-sm font-medium">
                                {{ referrer.name }}（{{ referrer.count }} 人）
                            </p>
                            <p class="text-xs text-muted-foreground">
                                <template v-if="referrer.referrals.length > 0">
                                    {{
                                        referrer.referrals
                                            .map((r) => r.name)
                                            .join('、')
                                    }}
                                </template>
                                <template v-else>—</template>
                            </p>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </template>

        <!-- 关系图 -->
        <template v-else-if="tab === 'graph'">
            <Card>
                <CardContent
                    class="p-4 text-center text-sm text-muted-foreground"
                >
                    <p v-if="!ego">
                        在上方学员列表中选择学员查看关系图（从学员详情页进入）
                    </p>
                    <template v-else>
                        <div class="mb-4">
                            <p class="text-lg font-semibold">
                                {{ ego.center.name }}
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{ ego.center.school ?? '—' }} ·
                                {{ ego.center.grade ?? '—' }}
                                {{ ego.center.class_name ?? '' }}
                            </p>
                        </div>
                        <div class="grid gap-4 md:grid-cols-4">
                            <div
                                v-for="(members, group) in ego.groups"
                                :key="group"
                                class="rounded border p-3"
                            >
                                <p class="mb-2 text-sm font-medium">
                                    {{ groupLabels[group] ?? group }}（{{
                                        (ego.summary as Record<string, number>)[
                                            group
                                        ] ?? members.length
                                    }}）
                                </p>
                                <div
                                    v-for="member in members"
                                    :key="member.id"
                                    class="text-sm"
                                >
                                    {{ member.name }}
                                    <span
                                        v-if="member.grade"
                                        class="text-xs text-muted-foreground"
                                    >
                                        （{{ member.grade }}）
                                    </span>
                                </div>
                            </div>
                        </div>
                    </template>
                </CardContent>
            </Card>
        </template>
    </div>
</template>
