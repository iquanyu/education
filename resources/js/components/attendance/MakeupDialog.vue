<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

interface MakeupTarget {
    classId: number;
    className: string;
    teacherName: string | null;
    classroomName: string | null;
    startTime: string;
    endTime: string;
    availableSpots: number | null;
}

const props = defineProps<{
    open: boolean;
    classId: number;
    className: string;
    studentId: number;
    studentName: string;
    date: string;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const targets = ref<MakeupTarget[]>([]);
const loading = ref(false);
const selected = ref<string>('0');
const submitting = ref(false);

const load = async () => {
    loading.value = true;
    try {
        const res = await fetch(
            `/admin/attendance/available-makeup-classes?original_class_id=${props.classId}&date=${props.date}`,
            { headers: { Accept: 'application/json' } },
        );
        const data = (await res.json()) as { classes: MakeupTarget[] };
        targets.value = data.classes;
        selected.value =
            data.classes.length > 0 ? String(data.classes[0]!.classId) : '0';
    } catch {
        targets.value = [];
    } finally {
        loading.value = false;
    }
};

// dialog 常驻挂载（RollCall 用 open prop 控开关）——每次打开都要重新拉候选，
// 否则页面加载后新增的同课程班级永远不出现在候选里（走查发现）
watch(
    () => props.open,
    (open) => {
        if (open) {
            load();
        }
    },
);

const submit = () => {
    if (selected.value === '0') return;
    submitting.value = true;

    router.post(
        '/admin/attendance/makeup',
        {
            student_id: props.studentId,
            original_class_id: props.classId,
            original_date: props.date,
            makeup_class_id: Number(selected.value),
            makeup_date: props.date,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                submitting.value = false;
            },
            onSuccess: () => {
                emit('update:open', false);
            },
        },
    );
};

const selectedTarget = computed(
    () =>
        targets.value.find((t) => String(t.classId) === selected.value) ?? null,
);
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    安排补课 · {{ studentName }}（{{ date }}）
                </DialogTitle>
            </DialogHeader>

            <div
                v-if="loading"
                class="py-4 text-center text-sm text-muted-foreground"
            >
                加载可选班级…
            </div>

            <div
                v-else-if="targets.length === 0"
                class="py-4 text-sm text-muted-foreground"
            >
                当天没有同课程且课表匹配的其他班级可补课。
            </div>

            <div v-else class="space-y-3">
                <p class="text-xs text-muted-foreground">
                    只能安排到当天上课的同课程班级；安排后本班该学员当日锁定为「请假」。
                </p>
                <Select v-model="selected">
                    <SelectTrigger>
                        <SelectValue placeholder="选择补入班级" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="t in targets"
                            :key="t.classId"
                            :value="String(t.classId)"
                        >
                            {{ t.className }}（{{ t.startTime }}-{{
                                t.endTime
                            }}）· 余位
                            {{
                                t.availableSpots === null
                                    ? '不限'
                                    : t.availableSpots
                            }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <p v-if="selectedTarget" class="text-xs text-muted-foreground">
                    {{ selectedTarget.teacherName || '未安排教师' }} ·
                    {{ selectedTarget.classroomName || '未排教室' }}
                </p>
            </div>

            <DialogFooter>
                <Button variant="outline" @click="emit('update:open', false)">
                    取消
                </Button>
                <Button
                    :disabled="selected === '0' || submitting"
                    @click="submit"
                >
                    安排补课
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
