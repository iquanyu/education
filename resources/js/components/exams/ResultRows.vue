<script setup lang="ts">
import { CheckCircle2 } from '@lucide/vue';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

export type ResultRow = {
    student_id: number;
    score: number | '';
    total_score: number;
    remark: string;
};

export type RosterStudent = {
    id: number;
    name: string;
    existing_score?: number | null;
    existing_total_score?: number | null;
    existing_remark?: string | null;
};

const props = defineProps<{
    students: RosterStudent[];
    results: ResultRow[];
    errors: Record<string, string>;
}>();

const emit = defineEmits<{
    (e: 'update', index: number, patch: Partial<ResultRow>): void;
}>();

const rowScoreError = (index: number): string | undefined =>
    props.errors[`results.${index}.score`] ||
    props.errors[`results.${index}.total_score`];

const isFilled = (index: number): boolean =>
    props.results[index]?.score !== '' && props.results[index]?.score !== null;

const scorePercentage = (index: number): string | null => {
    const row = props.results[index];

    if (!row || row.score === '' || row.score === null) {
        return null;
    }

    if (!row.total_score || row.total_score <= 0) {
        return null;
    }

    return ((Number(row.score) / row.total_score) * 100).toFixed(1);
};

const getScoreClass = (score: number | '', total: number): string => {
    if (score === '' || score === null) {
        return '';
    }

    const percentage = (Number(score) / total) * 100;

    if (percentage >= 90) {
        return 'text-green-600 dark:text-green-400';
    }

    if (percentage >= 80) {
        return 'text-blue-600 dark:text-blue-400';
    }

    if (percentage >= 60) {
        return 'text-yellow-600 dark:text-yellow-400';
    }

    return 'text-red-600 dark:text-red-400';
};
</script>

<template>
    <div class="overflow-x-auto">
        <Table>
            <TableHeader>
                <TableRow class="bg-muted/30 hover:bg-muted/30">
                    <TableHead class="w-14 text-center font-medium"
                        >#</TableHead
                    >
                    <TableHead class="min-w-[100px] font-medium"
                        >姓名</TableHead
                    >
                    <TableHead class="w-24 font-medium">得分</TableHead>
                    <TableHead class="w-24 font-medium">总分</TableHead>
                    <TableHead class="w-20 text-center font-medium"
                        >得分率</TableHead
                    >
                    <TableHead class="min-w-[120px] font-medium"
                        >备注</TableHead
                    >
                    <TableHead class="w-14 font-medium" />
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow
                    v-for="(student, index) in students"
                    :key="student.id"
                    :class="[
                        'transition-colors',
                        isFilled(index)
                            ? 'bg-green-50/50 dark:bg-green-950/10'
                            : '',
                    ]"
                >
                    <TableCell class="text-center text-muted-foreground">
                        {{ index + 1 }}
                    </TableCell>
                    <TableCell class="font-medium">
                        {{ student.name }}
                    </TableCell>
                    <TableCell>
                        <div class="space-y-1">
                            <Input
                                :model-value="results[index]?.score ?? ''"
                                type="number"
                                min="0"
                                step="0.5"
                                placeholder="—"
                                class="h-8"
                                :class="{
                                    'border-destructive': rowScoreError(index),
                                }"
                                @update:model-value="
                                    emit('update', index, {
                                        score:
                                            $event === '' ? '' : Number($event),
                                    })
                                "
                            />
                            <p
                                v-if="rowScoreError(index)"
                                class="text-xs text-destructive"
                            >
                                {{ rowScoreError(index) }}
                            </p>
                        </div>
                    </TableCell>
                    <TableCell>
                        <Input
                            :model-value="results[index]?.total_score ?? 100"
                            type="number"
                            min="1"
                            placeholder="100"
                            class="h-8"
                            @update:model-value="
                                emit('update', index, {
                                    total_score:
                                        $event === '' ? 0 : Number($event),
                                })
                            "
                        />
                    </TableCell>
                    <TableCell class="text-center">
                        <span
                            v-if="scorePercentage(index) !== null"
                            :class="
                                getScoreClass(
                                    results[index]?.score ?? '',
                                    results[index]?.total_score ?? 1,
                                )
                            "
                            class="text-sm font-semibold"
                        >
                            {{ scorePercentage(index) }}%
                        </span>
                        <span v-else class="text-muted-foreground">-</span>
                    </TableCell>
                    <TableCell>
                        <Input
                            :model-value="results[index]?.remark ?? ''"
                            placeholder="备注"
                            class="h-8"
                            @update:model-value="
                                emit('update', index, {
                                    remark: String($event),
                                })
                            "
                        />
                    </TableCell>
                    <TableCell class="text-center">
                        <CheckCircle2
                            v-if="isFilled(index)"
                            class="h-4 w-4 text-green-500"
                        />
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
    </div>
</template>
