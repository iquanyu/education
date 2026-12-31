<script setup lang="ts">
import { Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type EssayTopicRow = {
    school_id: string;
    grade: string;
    topic: string;
};

const props = defineProps<{
    grade: string;
    schools: { id: number; name: string; type: string }[];
    gradesBySchoolType: Record<string, string[]>;
    errors?: Record<string, string>;
}>();

const topics = defineModel<EssayTopicRow[]>('topics', { required: true });

const bulkTopic = ref('');
const showUnfilledOnly = ref(false);

const schoolNameById = computed(() => {
    return new Map(
        props.schools.map((school) => [String(school.id), school.name]),
    );
});

const schoolsForGrade = (grade: string) => {
    return props.schools.filter((school) =>
        (props.gradesBySchoolType[school.type] ?? []).includes(grade),
    );
};

const ensureRowsForGrade = (grade: string) => {
    const matchingSchools = schoolsForGrade(grade);

    if (matchingSchools.length === 0) {
        return;
    }

    const existing = new Set(
        topics.value
            .filter((row) => row.grade === grade)
            .map((row) => row.school_id),
    );

    for (const school of matchingSchools) {
        const schoolId = String(school.id);

        if (existing.has(schoolId)) {
            continue;
        }

        topics.value.push({
            school_id: schoolId,
            grade,
            topic: '',
        });
    }
};

watch(
    () => props.grade,
    (grade) => {
        bulkTopic.value = '';
        ensureRowsForGrade(grade);
    },
    { immediate: true },
);

const gradeRows = computed(() => {
    const allRows = topics.value
        .map((row, index) => ({ row, index }))
        .filter(({ row }) => row.grade === props.grade);

    const filled = allRows.filter(({ row }) => row.topic.trim() !== '').length;

    const rows = showUnfilledOnly.value
        ? allRows.filter(({ row }) => row.topic.trim() === '')
        : allRows;

    return {
        rows,
        filled,
        total: allRows.length,
    };
});

const applyBulkTopic = () => {
    const topic = bulkTopic.value.trim();

    if (topic === '') {
        return;
    }

    ensureRowsForGrade(props.grade);

    for (const row of topics.value) {
        if (row.grade === props.grade) {
            row.topic = topic;
        }
    }
};

const showRemoveDialog = ref(false);
const pendingRemoveIndex = ref<number | null>(null);
const removeDescription = ref('确定删除该作文题行？');

const removeTopicRow = (index: number) => {
    const row = topics.value[index];
    const label = row
        ? `${row.grade} · ${schoolNameById.value.get(row.school_id) || '未知学校'}`
        : '该行';

    pendingRemoveIndex.value = index;
    removeDescription.value = `确定删除「${label}」的作文题行？`;
    showRemoveDialog.value = true;
};

const confirmRemoveTopicRow = () => {
    if (pendingRemoveIndex.value === null) {
        return;
    }

    topics.value.splice(pendingRemoveIndex.value, 1);
    pendingRemoveIndex.value = null;
    showRemoveDialog.value = false;
};

const errorFor = (index: number, field: string): string | undefined => {
    return props.errors?.[`essay_topics.${index}.${field}`];
};
</script>

<template>
    <div class="space-y-3">
        <p v-if="schools.length === 0" class="text-sm text-muted-foreground">
            请先维护学校
        </p>
        <p
            v-else-if="gradeRows.total === 0"
            class="text-sm text-muted-foreground"
        >
            该年级暂无匹配学校
        </p>
        <template v-else>
            <div
                class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
            >
                <label
                    class="flex items-center gap-2 text-sm text-muted-foreground"
                >
                    <input
                        v-model="showUnfilledOnly"
                        type="checkbox"
                        class="size-4 rounded border-input"
                    />
                    只显示未填
                    <span class="tabular-nums"
                        >{{ gradeRows.filled }}/{{ gradeRows.total }}</span
                    >
                </label>
                <div
                    class="flex min-w-0 flex-1 flex-col gap-2 sm:max-w-md sm:flex-row sm:items-center sm:justify-end"
                >
                    <Input
                        v-model="bulkTopic"
                        class="sm:max-w-xs"
                        placeholder="同题一键填入"
                        @keydown.enter.prevent="applyBulkTopic"
                    />
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        class="shrink-0"
                        :disabled="bulkTopic.trim() === ''"
                        @click="applyBulkTopic"
                    >
                        应用到本年级
                    </Button>
                </div>
            </div>

            <p
                v-if="gradeRows.rows.length === 0"
                class="text-sm text-muted-foreground"
            >
                当前没有未填的作文题行
            </p>

            <div v-else class="space-y-2">
                <div
                    class="hidden grid-cols-[minmax(0,9rem)_1fr_auto] gap-2 px-1 text-xs text-muted-foreground sm:grid"
                >
                    <span>学校</span>
                    <span>作文题目</span>
                    <span class="w-9" />
                </div>
                <div
                    v-for="{ row, index } in gradeRows.rows"
                    :key="`${row.school_id}-${row.grade}-${index}`"
                    class="grid gap-2 rounded-md border bg-background p-3 sm:grid-cols-[minmax(0,9rem)_1fr_auto] sm:items-center"
                >
                    <div class="truncate text-sm font-medium">
                        {{ schoolNameById.get(row.school_id) || '未知学校' }}
                    </div>
                    <div class="space-y-1">
                        <Label class="sr-only">
                            {{ grade }} ·
                            {{ schoolNameById.get(row.school_id) }}
                        </Label>
                        <Input
                            v-model="row.topic"
                            placeholder="请输入作文题目"
                        />
                        <p
                            v-if="
                                errorFor(index, 'topic') ||
                                errorFor(index, 'school_id') ||
                                errorFor(index, 'grade')
                            "
                            class="text-sm text-destructive"
                        >
                            {{
                                errorFor(index, 'topic') ||
                                errorFor(index, 'school_id') ||
                                errorFor(index, 'grade')
                            }}
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="text-destructive"
                        title="删除该行"
                        :aria-label="`删除 ${schoolNameById.get(row.school_id) || '未知学校'} 作文题`"
                        @click="removeTopicRow(index)"
                    >
                        <Trash2 class="h-4 w-4" />
                    </Button>
                </div>
            </div>
        </template>

        <ConfirmDialog
            v-model:open="showRemoveDialog"
            title="删除作文题"
            :description="removeDescription"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="confirmRemoveTopicRow"
        />
    </div>
</template>
