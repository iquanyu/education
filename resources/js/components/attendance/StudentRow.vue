<script setup lang="ts">
import { ChevronDown, Undo2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { TableCell, TableRow } from '@/components/ui/table';

interface StatusHistory {
    from: string;
    to: string;
    remark: string | null;
    changerName: string | null;
    changedAt: string | null;
}

interface Student {
    studentId: number;
    studentName: string;
    status: string;
    remark: string | null;
    existing: boolean;
    histories: StatusHistory[];
}

const props = withDefaults(
    defineProps<{
        student: Student;
        draft: { status: string; remark: string };
        canRecord: boolean;
        showMakeup?: boolean;
        tableMode?: boolean;
    }>(),
    { showMakeup: false, tableMode: false },
);

const emit = defineEmits<{
    (e: 'arrange-makeup'): void;
}>();

const statusOptions = [
    { value: 'present', label: '出勤' },
    { value: 'leave', label: '请假' },
];

const statusLabel = computed(
    () =>
        statusOptions.find((o) => o.value === props.draft.status)?.label ??
        props.draft.status,
);

const showHistory = ref(false);
const toggleHistory = () => {
    showHistory.value = !showHistory.value;
};
</script>

<template>
    <!-- 手机：卡片 -->
    <div
        v-if="!tableMode"
        class="rounded-lg border p-3"
        :class="student.existing ? 'bg-muted/30' : ''"
    >
        <div class="flex items-center justify-between gap-2">
            <div>
                <p class="font-medium">{{ student.studentName }}</p>
                <p class="text-xs text-muted-foreground">
                    <template v-if="student.existing">
                        已登记 · 当前：{{ statusLabel }}
                    </template>
                    <template v-else>未点名</template>
                </p>
            </div>
            <Select v-model="draft.status" :disabled="!canRecord">
                <SelectTrigger class="w-28">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="o in statusOptions"
                        :key="o.value"
                        :value="o.value"
                    >
                        {{ o.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>
        <Input
            v-model="draft.remark"
            :disabled="!canRecord"
            class="mt-2"
            placeholder="备注（可空）"
        />
        <div class="mt-2 flex items-center justify-between">
            <button
                v-if="student.histories.length > 0"
                class="flex items-center gap-1 text-xs text-muted-foreground"
                type="button"
                @click="toggleHistory"
            >
                <ChevronDown
                    class="size-3.5 transition-transform"
                    :class="showHistory ? 'rotate-180' : ''"
                />
                状态历史（{{ student.histories.length }}）
            </button>
            <Button
                v-if="showMakeup && draft.status === 'leave'"
                variant="ghost"
                size="sm"
                class="h-7 gap-1 px-2 text-xs"
                @click="emit('arrange-makeup')"
            >
                <Undo2 class="size-3.5" /> 安排补课
            </Button>
        </div>
        <div
            v-if="showHistory"
            class="mt-2 space-y-1 border-l-2 pl-3 text-xs text-muted-foreground"
        >
            <p v-for="(h, i) in student.histories" :key="i">
                {{ h.from }} → {{ h.to }} · {{ h.changerName ?? '系统' }}
                <template v-if="h.changedAt">· {{ h.changedAt }}</template>
                <template v-if="h.remark">· {{ h.remark }}</template>
            </p>
        </div>
    </div>

    <!-- 桌面：表格行 -->
    <template v-else>
        <TableRow :class="student.existing ? 'bg-muted/30' : ''">
            <TableCell>
                <button
                    v-if="student.histories.length > 0"
                    class="flex items-center gap-1 font-medium"
                    type="button"
                    @click="toggleHistory"
                >
                    <ChevronDown
                        class="size-3.5 text-muted-foreground transition-transform"
                        :class="showHistory ? 'rotate-180' : ''"
                    />
                    {{ student.studentName }}
                </button>
                <span v-else class="font-medium">{{
                    student.studentName
                }}</span>
            </TableCell>
            <TableCell>
                <Select v-model="draft.status" :disabled="!canRecord">
                    <SelectTrigger class="w-28">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="o in statusOptions"
                            :key="o.value"
                            :value="o.value"
                        >
                            {{ o.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </TableCell>
            <TableCell>
                <Input
                    v-model="draft.remark"
                    :disabled="!canRecord"
                    placeholder="备注（可空）"
                />
            </TableCell>
            <TableCell>
                <span class="text-xs text-muted-foreground">
                    <template v-if="student.existing">已登记</template>
                    <template v-else>—</template>
                </span>
                <Button
                    v-if="showMakeup && draft.status === 'leave'"
                    variant="ghost"
                    size="sm"
                    class="ml-2 h-7 gap-1 px-2 text-xs"
                    @click="emit('arrange-makeup')"
                >
                    <Undo2 class="size-3.5" /> 补课
                </Button>
            </TableCell>
            <TableCell class="text-xs text-muted-foreground" />
        </TableRow>
        <TableRow v-if="showHistory">
            <TableCell
                colspan="5"
                class="bg-muted/20 text-xs text-muted-foreground"
            >
                <p v-for="(h, i) in student.histories" :key="i">
                    {{ h.from }} → {{ h.to }} · {{ h.changerName ?? '系统' }}
                    <template v-if="h.changedAt">· {{ h.changedAt }}</template>
                    <template v-if="h.remark">· {{ h.remark }}</template>
                </p>
            </TableCell>
        </TableRow>
    </template>
</template>
