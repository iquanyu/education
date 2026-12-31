<script setup lang="ts">
import { CheckCircle2, GraduationCap, School } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';

export type RosterFilters = {
    type: 'training' | 'school';
    class_id: string | null;
    grade: string | null;
    school_id: string | null;
};

export type TrainingClassOption = {
    id: number;
    name: string;
    course_name?: string | null;
};

export type SchoolClassOption = {
    school_id: number;
    school_name: string | null;
    grade: string;
    label: string;
    student_count: number;
};

const props = defineProps<{
    trainingClasses: TrainingClassOption[];
    schoolClasses: SchoolClassOption[];
    filters: RosterFilters;
}>();

const emit = defineEmits<{
    (e: 'update', filters: RosterFilters): void;
}>();

const inputType = defineModel<'training' | 'school'>('inputType', {
    default: 'training',
});
const selectedClassId = defineModel<string>('selectedClassId', { default: '' });
const selectedGrade = defineModel<string>('selectedGrade', { default: '' });
const selectedSchoolId = defineModel<string>('selectedSchoolId', {
    default: '',
});

const schoolsWithStudents = computed(() => {
    const seen = new Map<number, { school_id: number; school_name: string }>();

    for (const item of props.schoolClasses) {
        if (!seen.has(item.school_id)) {
            seen.set(item.school_id, {
                school_id: item.school_id,
                school_name: item.school_name ?? '',
            });
        }
    }

    return Array.from(seen.values()).sort((a, b) =>
        a.school_name.localeCompare(b.school_name, 'zh-CN'),
    );
});

const gradesForSelectedSchool = computed(() => {
    if (!selectedSchoolId.value) {
        return [];
    }

    const schoolId = Number(selectedSchoolId.value);

    return props.schoolClasses
        .filter((item) => item.school_id === schoolId)
        .map((item) => ({
            grade: item.grade,
            student_count: item.student_count,
        }));
});
</script>

<template>
    <div class="space-y-6">
        <Card>
            <CardHeader>
                <CardTitle class="text-sm font-medium">录入方式</CardTitle>
            </CardHeader>
            <CardContent class="space-y-3">
                <div
                    :class="[
                        'group cursor-pointer rounded-lg border-2 p-3 transition-all',
                        inputType === 'training'
                            ? 'border-primary bg-primary/5'
                            : 'border-muted hover:border-muted-foreground/30',
                    ]"
                    @click="emit('update', { ...filters, type: 'training' })"
                >
                    <div class="flex items-start gap-3">
                        <div
                            :class="[
                                'flex h-9 w-9 shrink-0 items-center justify-center rounded-md',
                                inputType === 'training'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted',
                            ]"
                        >
                            <GraduationCap class="h-5 w-5" />
                        </div>
                        <div class="flex-1 space-y-1">
                            <p class="text-sm leading-none font-medium">
                                培训班班级
                            </p>
                        </div>
                        <CheckCircle2
                            v-if="inputType === 'training'"
                            class="h-4 w-4 text-primary"
                        />
                    </div>
                </div>

                <div
                    :class="[
                        'group cursor-pointer rounded-lg border-2 p-3 transition-all',
                        inputType === 'school'
                            ? 'border-primary bg-primary/5'
                            : 'border-muted hover:border-muted-foreground/30',
                    ]"
                    @click="emit('update', { ...filters, type: 'school' })"
                >
                    <div class="flex items-start gap-3">
                        <div
                            :class="[
                                'flex h-9 w-9 shrink-0 items-center justify-center rounded-md',
                                inputType === 'school'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted',
                            ]"
                        >
                            <School class="h-5 w-5" />
                        </div>
                        <div class="flex-1 space-y-1">
                            <p class="text-sm leading-none font-medium">
                                学校班级
                            </p>
                        </div>
                        <CheckCircle2
                            v-if="inputType === 'school'"
                            class="h-4 w-4 text-primary"
                        />
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-sm font-medium">
                    {{ inputType === 'school' ? '选择学校年级' : '选择班级' }}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <NativeSelect
                    v-if="inputType === 'training'"
                    :model-value="selectedClassId"
                    @update:model-value="
                        emit('update', {
                            ...filters,
                            type: 'training',
                            class_id: String($event),
                        })
                    "
                >
                    <NativeSelectOption
                        value=""
                        :selected="selectedClassId === ''"
                    >
                        请选择培训班班级
                    </NativeSelectOption>
                    <NativeSelectOption
                        v-for="cls in trainingClasses"
                        :key="cls.id"
                        :value="String(cls.id)"
                        :selected="selectedClassId === String(cls.id)"
                    >
                        {{ cls.name
                        }}{{ cls.course_name ? ` · ${cls.course_name}` : '' }}
                    </NativeSelectOption>
                </NativeSelect>

                <div v-if="inputType === 'school'" class="space-y-3">
                    <div class="space-y-2">
                        <Label class="text-xs text-muted-foreground"
                            >学校</Label
                        >
                        <NativeSelect
                            :model-value="selectedSchoolId"
                            @update:model-value="
                                emit('update', {
                                    ...filters,
                                    type: 'school',
                                    school_id: String($event),
                                    grade: null,
                                })
                            "
                        >
                            <NativeSelectOption
                                value=""
                                :selected="selectedSchoolId === ''"
                            >
                                请先选择学校
                            </NativeSelectOption>
                            <NativeSelectOption
                                v-for="school in schoolsWithStudents"
                                :key="school.school_id"
                                :value="String(school.school_id)"
                                :selected="
                                    selectedSchoolId ===
                                    String(school.school_id)
                                "
                            >
                                {{ school.school_name }}
                            </NativeSelectOption>
                        </NativeSelect>
                    </div>
                    <div class="space-y-2">
                        <Label class="text-xs text-muted-foreground"
                            >年级</Label
                        >
                        <NativeSelect
                            :model-value="selectedGrade"
                            :disabled="!selectedSchoolId"
                            @update:model-value="
                                emit('update', {
                                    ...filters,
                                    type: 'school',
                                    grade: String($event),
                                })
                            "
                        >
                            <NativeSelectOption
                                value=""
                                :selected="selectedGrade === ''"
                            >
                                {{
                                    selectedSchoolId
                                        ? '请选择年级'
                                        : '请先选择学校'
                                }}
                            </NativeSelectOption>
                            <NativeSelectOption
                                v-for="item in gradesForSelectedSchool"
                                :key="item.grade"
                                :value="item.grade"
                                :selected="selectedGrade === item.grade"
                            >
                                {{ item.grade }}（{{ item.student_count }}人）
                            </NativeSelectOption>
                        </NativeSelect>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
