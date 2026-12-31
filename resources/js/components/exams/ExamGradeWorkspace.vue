<script setup lang="ts">
import { computed } from 'vue';
import ExamEssayTopicsEditor from '@/components/exams/ExamEssayTopicsEditor.vue';
import type { EssayTopicRow } from '@/components/exams/ExamEssayTopicsEditor.vue';
import ExamSkillItemsPicker from '@/components/exams/ExamSkillItemsPicker.vue';
import type { SkillItemOption } from '@/components/exams/ExamSkillItemsPicker.vue';
import Tabs from '@/components/ui/tabs/Tabs.vue';

const props = defineProps<{
    grades: string[];
    schools: { id: number; name: string; type: string }[];
    gradesBySchoolType: Record<string, string[]>;
    skillItems: SkillItemOption[];
    errors?: Record<string, string>;
}>();

const topics = defineModel<EssayTopicRow[]>('topics', { required: true });
const skillItemsByGrade = defineModel<Record<string, number[]>>(
    'skillItemsByGrade',
    {
        required: true,
    },
);

const defaultGrade = computed(() => props.grades[0] ?? '');

const tabs = computed(() =>
    props.grades.map((grade) => {
        const topicFilled = topics.value.filter(
            (row) => row.grade === grade && row.topic.trim() !== '',
        ).length;
        const skillCount = (skillItemsByGrade.value[grade] ?? []).length;
        const marks: string[] = [];

        if (topicFilled > 0) {
            marks.push(`作文 ${topicFilled}`);
        }

        if (skillCount > 0) {
            marks.push(`知识点 ${skillCount}`);
        }

        return {
            value: grade,
            label: marks.length > 0 ? `${grade} · ${marks.join(' · ')}` : grade,
        };
    }),
);

const idsForGrade = (grade: string) => skillItemsByGrade.value[grade] ?? [];

const setIdsForGrade = (grade: string, ids: number[]) => {
    skillItemsByGrade.value = {
        ...skillItemsByGrade.value,
        [grade]: ids,
    };
};
</script>

<template>
    <div v-if="grades.length === 0" class="text-sm text-muted-foreground">
        当前没有可编辑的年级
    </div>
    <Tabs v-else :key="defaultGrade" :tabs="tabs" :default-value="defaultGrade">
        <template #default="{ activeTab }">
            <div
                v-for="grade in grades"
                v-show="activeTab === grade"
                :key="grade"
                class="grid gap-6 lg:grid-cols-2"
            >
                <div class="space-y-2">
                    <p class="text-sm font-medium">作文题目</p>
                    <ExamEssayTopicsEditor
                        v-if="activeTab === grade"
                        v-model:topics="topics"
                        :grade="grade"
                        :schools="schools"
                        :grades-by-school-type="gradesBySchoolType"
                        :errors="errors"
                    />
                </div>
                <div class="space-y-2">
                    <p class="text-sm font-medium">本场知识点</p>
                    <ExamSkillItemsPicker
                        v-if="activeTab === grade"
                        :selected-ids="idsForGrade(grade)"
                        :items="skillItems"
                        :focus-grades="[grade]"
                        @update:selected-ids="
                            (ids) => setIdsForGrade(grade, ids)
                        "
                    />
                    <p
                        v-if="errors?.skill_items_by_grade"
                        class="text-sm text-destructive"
                    >
                        {{ errors.skill_items_by_grade }}
                    </p>
                </div>
            </div>
        </template>
    </Tabs>
</template>
