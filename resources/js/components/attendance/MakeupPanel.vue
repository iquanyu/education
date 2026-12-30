<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CheckCircle2, UserCheck, XCircle } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

interface MakeupHint {
    studentId: number;
    studentName: string;
    targetClassName: string | null;
    makeupId: number;
}

interface VisitorHint {
    studentId: number;
    studentName: string;
    sourceClassName: string | null;
}

defineProps<{
    pending: MakeupHint[];
    completed: MakeupHint[];
    visitors: VisitorHint[];
    canRecord: boolean;
}>();

const complete = (makeupId: number) => {
    router.post(
        `/admin/attendance/makeup/${makeupId}/complete`,
        {},
        { preserveScroll: true },
    );
};

const cancel = (makeupId: number) => {
    router.post(
        `/admin/attendance/makeup/${makeupId}/cancel`,
        {},
        { preserveScroll: true },
    );
};
</script>

<template>
    <Card
        v-if="pending.length > 0 || completed.length > 0 || visitors.length > 0"
    >
        <CardContent class="space-y-3 p-4 sm:p-6">
            <!-- 待完成补课（本班流出） -->
            <div v-if="pending.length > 0">
                <p class="mb-2 text-sm font-medium">
                    待完成补课（{{ pending.length }}）
                </p>
                <div class="space-y-1.5">
                    <div
                        v-for="m in pending"
                        :key="m.makeupId"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm"
                    >
                        <span>
                            {{ m.studentName }} →
                            {{ m.targetClassName ?? '（班级已删除）' }}
                        </span>
                        <div v-if="canRecord" class="flex gap-1">
                            <Button size="sm" @click="complete(m.makeupId)">
                                <CheckCircle2 class="size-4" /> 完成补课
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                @click="cancel(m.makeupId)"
                            >
                                <XCircle class="size-4" /> 取消
                            </Button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 已完成补课提示 -->
            <div
                v-if="completed.length > 0"
                class="text-sm text-muted-foreground"
            >
                <p class="mb-1 flex items-center gap-1">
                    <UserCheck class="size-4" /> 已补回（{{
                        completed.length
                    }}）
                </p>
                <p v-for="m in completed" :key="m.makeupId" class="ml-5">
                    {{ m.studentName }} 已在「{{
                        m.targetClassName ?? '?'
                    }}」补回
                </p>
            </div>

            <!-- 补入本班的访客 -->
            <div
                v-if="visitors.length > 0"
                class="text-sm text-muted-foreground"
            >
                <p class="mb-1 flex items-center gap-1">
                    <UserCheck class="size-4" /> 今日补入学员（{{
                        visitors.length
                    }}）
                </p>
                <p v-for="v in visitors" :key="v.studentId" class="ml-5">
                    {{ v.studentName }}（来自「{{
                        v.sourceClassName ?? '?'
                    }}」，补课完成自动记）
                </p>
            </div>
        </CardContent>
    </Card>
</template>
