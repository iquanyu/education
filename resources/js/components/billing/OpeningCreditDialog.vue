<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AmountPad from '@/components/AmountPad.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';

/**
 * 补录课次（老仓学员详情 OpeningCreditDialog 移植；班级缴费 Tab 与学员详情
 * 两个入口共用）。课次模式 = 课次 × 挂牌单价；金额模式 = 金额 ÷ 单价向下取整。
 *
 * 两种模式：传 students（班级页）= 选学员、课程固定；
 * 传 student + courses（学员详情页）= 学员锁定、选课程（含已结课抵欠）。
 */
const props = defineProps<{
    open: boolean;
    /** 班级页模式：固定课程 + 学员下拉 */
    classId?: number;
    courseId?: number;
    courseName?: string | null;
    students?: { id: number; name: string }[];
    /** 学员详情页模式：锁定学员 + 课程下拉 */
    student?: { id: number; name: string } | null;
    courses?: { id: number; name: string }[];
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const studentMode = () => props.student !== null && props.student !== undefined;

const mode = ref<'lessons' | 'amount'>('lessons');
const studentId = ref('');
const courseId = ref(0);
const lessons = ref(1);
const amount = ref(0);
const unitPrice = ref(0);
const remark = ref('');
const processing = ref(false);
const errors = ref<Record<string, string>>({});

const submit = () => {
    const targetId = studentMode()
        ? props.student!.id
        : Number(studentId.value);
    const targetCourseId = studentMode() ? courseId.value : props.courseId;

    if (!targetId || !targetCourseId) {
        errors.value = studentMode()
            ? { course_id: '请选择课程' }
            : { student: '请选择学员' };

        return;
    }

    processing.value = true;
    errors.value = {};

    const payload: Record<string, string | number> = {
        mode: mode.value,
        course_id: targetCourseId,
        remark: remark.value,
        payment_date: new Date().toISOString().slice(0, 10),
    };

    if (mode.value === 'lessons') {
        payload.lessons = Math.max(1, Math.floor(Number(lessons.value) || 1));
    } else {
        payload.amount = Number(amount.value) || 0;
        payload.unit_price = Number(unitPrice.value) || 0;
    }

    router.post(`/admin/billing/students/${targetId}/opening-credit`, payload, {
        preserveScroll: true,
        onFinish: () => {
            processing.value = false;
        },
        onError: (bag) => {
            errors.value = bag as Record<string, string>;
        },
        onSuccess: () => {
            emit('update:open', false);
        },
    });
};

watch(
    () => props.open,
    (open) => {
        if (open) {
            studentId.value =
                props.students && props.students.length > 0
                    ? String(props.students[0]!.id)
                    : '';
            courseId.value = props.courses?.[0]?.id ?? 0;
            errors.value = {};
        }
    },
);

const dialogOpen = computed({
    get: () => props.open,
    set: (value: boolean) => emit('update:open', value),
});
</script>

<template>
    <Dialog v-model:open="dialogOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>补录课次（课次结转）</DialogTitle>
            </DialogHeader>

            <div class="space-y-4">
                <p class="text-xs text-muted-foreground">
                    {{
                        studentMode()
                            ? `学员：${props.student!.name} · `
                            : props.courseName
                              ? `课程：${props.courseName} · `
                              : ''
                    }}补录计入已缴覆盖、金额计可退、不计今日现金实收。
                </p>

                <div v-if="studentMode()" class="space-y-2">
                    <Label>课程</Label>
                    <Select
                        :model-value="String(courseId)"
                        @update:model-value="courseId = Number($event)"
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="选择课程" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="course in props.courses"
                                :key="course.id"
                                :value="String(course.id)"
                            >
                                {{ course.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p v-if="errors.course_id" class="text-xs text-destructive">
                        {{ errors.course_id }}
                    </p>
                </div>

                <div v-else class="space-y-2">
                    <Label>学员</Label>
                    <Select v-model="studentId">
                        <SelectTrigger>
                            <SelectValue placeholder="选择学员" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="student in props.students"
                                :key="student.id"
                                :value="String(student.id)"
                            >
                                {{ student.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p v-if="errors.student" class="text-xs text-destructive">
                        {{ errors.student }}
                    </p>
                </div>

                <div class="space-y-2">
                    <Label>模式</Label>
                    <Select
                        :model-value="mode"
                        @update:model-value="
                            (value) => {
                                mode =
                                    value === 'amount' ? 'amount' : 'lessons';
                            }
                        "
                    >
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="lessons">按课次</SelectItem>
                            <SelectItem value="amount">按金额</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div v-if="mode === 'lessons'" class="space-y-2">
                    <Label>课次数量</Label>
                    <Input
                        v-model.number="lessons"
                        type="number"
                        min="1"
                        required
                    />
                    <p v-if="errors.lessons" class="text-xs text-destructive">
                        {{ errors.lessons }}
                    </p>
                </div>

                <div v-else class="grid grid-cols-2 gap-3">
                    <div class="space-y-2">
                        <Label>金额（元）</Label>
                        <AmountPad
                            :model-value="amount || null"
                            @update:model-value="amount = $event ?? 0"
                            title="补录金额"
                            hint="金额 ÷ 单价向下取整，余数留痕备注"
                        />
                        <p
                            v-if="errors.amount"
                            class="text-xs text-destructive"
                        >
                            {{ errors.amount }}
                        </p>
                    </div>
                    <div class="space-y-2">
                        <Label>折算单价</Label>
                        <Input
                            v-model.number="unitPrice"
                            type="number"
                            min="0.01"
                            step="0.01"
                            required
                        />
                        <p
                            v-if="errors.unit_price"
                            class="text-xs text-destructive"
                        >
                            {{ errors.unit_price }}
                        </p>
                    </div>
                </div>

                <div class="space-y-2">
                    <Label>备注（结转来源，必填）</Label>
                    <Textarea
                        v-model="remark"
                        rows="2"
                        placeholder="例：暑假剩余课次结转"
                    />
                    <p v-if="errors.remark" class="text-xs text-destructive">
                        {{ errors.remark }}
                    </p>
                    <p v-if="errors.course" class="text-xs text-destructive">
                        {{ errors.course }}
                    </p>
                    <p v-if="errors.course_id" class="text-xs text-destructive">
                        {{ errors.course_id }}
                    </p>
                </div>
            </div>

            <DialogFooter>
                <Button
                    variant="outline"
                    :disabled="processing"
                    @click="emit('update:open', false)"
                >
                    取消
                </Button>
                <Button :disabled="processing" @click="submit">
                    确认补录
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
