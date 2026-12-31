<script setup lang="ts">
import { ref, watch } from 'vue';
import SlideToConfirm from '@/components/SlideToConfirm.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

/**
 * 退费确认（老仓 Show 页退费弹窗移植）：
 * 报价由后端三层封顶（lot 剩余 × 实际入账 × 当前正余额，折后单价计价）。
 */
const props = defineProps<{
    open: boolean;
    payment: {
        id: number;
        studentName: string;
        refundableLessons: number;
        consumedLessons: number;
        refundAmount: number;
    };
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (e: 'submit', payload: { remark: string; removeFromClass: boolean }): void;
}>();

const remark = ref('');
const removeFromClass = ref(false);

const slide = ref<InstanceType<typeof SlideToConfirm> | null>(null);

watch(
    () => props.open,
    (open) => {
        if (open) {
            remark.value = '';
            removeFromClass.value = false;
            slide.value?.reset();
        }
    },
);
</script>

<template>
    <Dialog
        :open="open"
        @update:open="(value: boolean) => emit('update:open', value)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>退费确认</DialogTitle>
            </DialogHeader>

            <div class="space-y-4">
                <div
                    class="space-y-2 rounded-lg border bg-muted/30 p-3 text-sm"
                >
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">学员</span>
                        <span>{{ payment.studentName }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">未上课次</span>
                        <span class="tabular-nums"
                            >{{ payment.refundableLessons }} 节</span
                        >
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">已上课次</span>
                        <span class="tabular-nums"
                            >{{ payment.consumedLessons }} 节</span
                        >
                    </div>
                    <div
                        class="flex justify-between border-t pt-2 font-semibold"
                    >
                        <span>应退金额</span>
                        <span class="text-destructive tabular-nums"
                            >¥{{ payment.refundAmount.toFixed(2) }}</span
                        >
                    </div>
                </div>

                <div class="space-y-2">
                    <Label>退费备注</Label>
                    <Textarea
                        v-model="remark"
                        rows="2"
                        placeholder="退费原因（可选）"
                    />
                </div>

                <label
                    class="flex cursor-pointer items-center gap-2 text-sm select-none"
                >
                    <Checkbox
                        :model-value="removeFromClass"
                        @update:model-value="
                            (value: boolean | 'indeterminate') =>
                                (removeFromClass = value === true)
                        "
                    />
                    同时移出班级（退班留痕）
                </label>

                <p
                    v-if="payment.refundAmount <= 0"
                    class="text-sm text-destructive"
                >
                    无可退金额
                </p>
                <SlideToConfirm
                    v-else
                    ref="slide"
                    label="滑动确认退费"
                    busy-text="退费处理中…"
                    done-text="已退费"
                    destructive
                    @confirm="
                        emit('submit', {
                            remark,
                            removeFromClass,
                        })
                    "
                />
            </div>

            <DialogFooter>
                <Button variant="outline" @click="emit('update:open', false)">
                    取消
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
