<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import ExamGradeWorkspace from '@/components/exams/ExamGradeWorkspace.vue';
import type { EssayTopicRow } from '@/components/exams/ExamEssayTopicsEditor.vue';
import type { SkillItemOption } from '@/components/exams/ExamSkillItemsPicker.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import type { BreadcrumbItem } from '@/types';

interface SchoolOption {
    id: number;
    name: string;
    type: string;
}

const props = defineProps<{
    exam: {
        id: number;
        name: string;
        exam_date: string;
        exam_type: string;
        essay_topics: { school_id: number; grade: string; topic: string }[];
        skill_items_by_grade: { grade: string; skill_item_ids: number[] }[];
    };
    schools: SchoolOption[];
    grades: string[];
    gradesBySchoolType: Record<string, string[]>;
    examTypeOptions: Record<string, string>;
    skillItems: SkillItemOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '考试管理', href: '/admin/exams' },
            { title: '编辑考试', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const initialSkillItems = () => {
    const byGrade: Record<string, number[]> = {};

    for (const entry of props.exam.skill_items_by_grade) {
        byGrade[entry.grade] = [...entry.skill_item_ids];
    }

    return byGrade;
};

const form = useForm({
    name: props.exam.name,
    exam_date: props.exam.exam_date,
    exam_type: props.exam.exam_type,
    essay_topics: props.exam.essay_topics.map((row) => ({
        school_id: String(row.school_id),
        grade: row.grade,
        topic: row.topic,
    })) as EssayTopicRow[],
    skill_items_by_grade: initialSkillItems(),
});

const skillPayload = (data: {
    skill_items_by_grade: Record<string, number[]>;
}) => {
    const order = new Map(props.grades.map((grade, index) => [grade, index]));

    return Object.entries(data.skill_items_by_grade)
        .filter(([, ids]) => ids.length > 0)
        .map(([grade, skill_item_ids]) => ({ grade, skill_item_ids }))
        .sort(
            (a, b) => (order.get(a.grade) ?? 999) - (order.get(b.grade) ?? 999),
        );
};

const submit = () => {
    form.transform((data) => ({
        _method: 'put',
        name: data.name,
        exam_date: data.exam_date,
        exam_type: data.exam_type,
        essay_topics: data.essay_topics
            .filter((row) => row.topic.trim() !== '')
            .map((row) => ({
                school_id: Number(row.school_id),
                grade: row.grade,
                topic: row.topic.trim(),
            })),
        skill_items_by_grade: skillPayload(data),
    })).post(`/admin/exams/${props.exam.id}`);
};
</script>

<template>
    <Head title="编辑考试" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-semibold tracking-tight">编辑考试</h1>
            <Link href="/admin/exams">
                <Button variant="outline" size="sm">
                    <ArrowLeft class="mr-2 h-4 w-4" />
                    返回考试列表
                </Button>
            </Link>
        </div>

        <form class="space-y-6" @submit.prevent="submit">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">基本信息</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-4 md:grid-cols-3">
                    <div class="space-y-2">
                        <Label
                            >考试名称
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            v-model="form.name"
                            :class="{ 'border-destructive': form.errors.name }"
                        />
                        <p
                            v-if="form.errors.name"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label
                            >考试日期
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            v-model="form.exam_date"
                            type="date"
                            :class="{
                                'border-destructive': form.errors.exam_date,
                            }"
                        />
                        <p
                            v-if="form.errors.exam_date"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.exam_date }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label
                            >考试类型
                            <span class="text-destructive">*</span></Label
                        >
                        <NativeSelect v-model="form.exam_type">
                            <NativeSelectOption
                                v-for="(label, value) in examTypeOptions"
                                :key="value"
                                :value="value"
                                :selected="form.exam_type === value"
                            >
                                {{ label }}
                            </NativeSelectOption>
                        </NativeSelect>
                        <p
                            v-if="form.errors.exam_type"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.exam_type }}
                        </p>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">按年级填写</CardTitle>
                </CardHeader>
                <CardContent>
                    <ExamGradeWorkspace
                        v-model:topics="form.essay_topics"
                        v-model:skill-items-by-grade="form.skill_items_by_grade"
                        :grades="grades"
                        :schools="schools"
                        :grades-by-school-type="gradesBySchoolType"
                        :skill-items="skillItems"
                        :errors="form.errors"
                    />
                </CardContent>
            </Card>

            <div class="flex gap-2">
                <Button type="submit" :disabled="form.processing">保存</Button>
                <Link href="/admin/exams">
                    <Button type="button" variant="outline">取消</Button>
                </Link>
            </div>
        </form>
    </div>
</template>
