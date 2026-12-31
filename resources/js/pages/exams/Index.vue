<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus, Search, Trash2 } from '@lucide/vue';
import { ref, watch } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import Pagination from '@/components/Pagination.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

interface ExamRow {
    id: number;
    name: string;
    display_name: string;
    half_year_label: string | null;
    exam_date: string;
    exam_type: string;
    exam_type_label: string;
    is_term_default: boolean;
    results_count: number;
    essay_topics_count: number;
    results_avg_score: number | null;
    created_at: string | null;
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

const props = defineProps<{
    exams: Paginated<ExamRow>;
    examTypeOptions: Record<string, string>;
    filters: {
        search?: string;
        exam_type?: string;
        date_from?: string;
        date_to?: string;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '考试管理', href: '/admin/exams' },
        ] satisfies BreadcrumbItem[],
    },
});

const search = ref(props.filters.search ?? '');
const examType = ref(props.filters.exam_type ?? 'all');
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');

watch(
    [search, examType, dateFrom, dateTo],
    () => {
        router.get(
            '/admin/exams',
            {
                search: search.value || undefined,
                exam_type:
                    examType.value !== 'all' ? examType.value : undefined,
                date_from: dateFrom.value || undefined,
                date_to: dateTo.value || undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    },
    { deep: true },
);

const deleting = ref<ExamRow | null>(null);
const showDeleteDialog = ref(false);

const openDelete = (exam: ExamRow) => {
    deleting.value = exam;
    showDeleteDialog.value = true;
};

const submitDelete = () => {
    if (deleting.value === null) {
        return;
    }

    router.delete(`/admin/exams/${deleting.value.id}`, {
        onFinish: () => {
            showDeleteDialog.value = false;
        },
    });
};
</script>

<template>
    <Head title="考试管理" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">考试管理</h1>
                <p class="text-sm text-muted-foreground">
                    共 {{ exams.total }} 场考试
                </p>
            </div>
            <Link href="/admin/exams/create">
                <Button size="sm">
                    <Plus class="mr-2 h-4 w-4" />
                    新增考试
                </Button>
            </Link>
        </div>

        <Card>
            <CardContent class="flex flex-wrap items-end gap-3 p-4">
                <div class="relative min-w-56 flex-1">
                    <Search
                        class="absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="search"
                        class="pl-8"
                        placeholder="搜索考试名称"
                    />
                </div>
                <div class="w-40">
                    <NativeSelect v-model="examType">
                        <NativeSelectOption
                            value="all"
                            :selected="examType === 'all'"
                        >
                            全部类型
                        </NativeSelectOption>
                        <NativeSelectOption
                            v-for="(label, value) in examTypeOptions"
                            :key="value"
                            :value="value"
                            :selected="examType === value"
                        >
                            {{ label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>
                <div class="w-36">
                    <Input v-model="dateFrom" type="date" />
                </div>
                <div class="w-36">
                    <Input v-model="dateTo" type="date" />
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>考试名称</TableHead>
                            <TableHead>类型</TableHead>
                            <TableHead>考试日期</TableHead>
                            <TableHead>作文题</TableHead>
                            <TableHead>参考人数</TableHead>
                            <TableHead>平均分</TableHead>
                            <TableHead>创建时间</TableHead>
                            <TableHead class="text-right">操作</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="exams.data.length === 0">
                            <TableCell
                                :colspan="8"
                                class="h-24 text-center text-muted-foreground"
                            >
                                暂无考试
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="exam in exams.data" :key="exam.id">
                            <TableCell class="font-medium">
                                <Link
                                    :href="`/admin/exams/${exam.id}`"
                                    class="hover:underline"
                                >
                                    {{ exam.display_name }}
                                </Link>
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded bg-primary/10 px-1.5 py-0.5 text-xs text-primary"
                                >
                                    {{ exam.exam_type_label }}
                                </span>
                                <span
                                    v-if="exam.is_term_default"
                                    class="ml-1 rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground"
                                >
                                    学年默认
                                </span>
                            </TableCell>
                            <TableCell class="tabular-nums">{{
                                exam.exam_date
                            }}</TableCell>
                            <TableCell class="tabular-nums">{{
                                exam.essay_topics_count
                            }}</TableCell>
                            <TableCell class="tabular-nums">{{
                                exam.results_count
                            }}</TableCell>
                            <TableCell class="tabular-nums">
                                {{
                                    exam.results_avg_score !== null
                                        ? exam.results_avg_score.toFixed(2)
                                        : '—'
                                }}
                            </TableCell>
                            <TableCell class="text-xs text-muted-foreground">
                                {{ exam.created_at ?? '—' }}
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-1">
                                    <Link
                                        :href="`/admin/exams/${exam.id}/results/create`"
                                    >
                                        <Button variant="ghost" size="sm"
                                            >录入成绩</Button
                                        >
                                    </Link>
                                    <Link
                                        :href="`/admin/exams/${exam.id}/edit`"
                                    >
                                        <Button variant="ghost" size="sm"
                                            >编辑</Button
                                        >
                                    </Link>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        class="text-destructive"
                                        @click="openDelete(exam)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <Pagination
            v-if="exams.last_page > 1"
            :current-page="exams.current_page"
            :last-page="exams.last_page"
            :from="exams.from"
            :to="exams.to"
            :total="exams.total"
            :links="exams.links"
        />

        <ConfirmDialog
            v-model:open="showDeleteDialog"
            title="删除考试"
            :description="`确定删除「${deleting?.name ?? ''}」？相关成绩与作文题会一并删掉。`"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="submitDelete"
        />
    </div>
</template>
