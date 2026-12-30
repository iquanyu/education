<script setup lang="ts">
defineProps<{
    studentName: string | null;
    classLabel: string;
    planMonths: number;
    collectableMonths: number;
    unitPrice: number;
    estimatedAmount: number;
    estimatedLessons: number;
}>();
</script>

<template>
    <div class="space-y-2 rounded-lg border bg-muted/30 p-3 text-sm">
        <div class="flex justify-between">
            <span class="text-muted-foreground">学员</span>
            <span>{{ studentName || '—' }}</span>
        </div>
        <div class="flex justify-between">
            <span class="text-muted-foreground">班级</span>
            <span class="text-right">{{ classLabel }}</span>
        </div>
        <div class="flex justify-between">
            <span class="text-muted-foreground">计划月数</span>
            <span class="tabular-nums">{{ planMonths }} 个月</span>
        </div>
        <div class="flex justify-between">
            <span class="text-muted-foreground">可收月数</span>
            <span class="tabular-nums">{{ collectableMonths }} 个月</span>
        </div>
        <div class="flex justify-between">
            <span class="text-muted-foreground">计费单价</span>
            <span>¥{{ unitPrice.toFixed(2) }}/节 · 按到课</span>
        </div>
        <div class="flex justify-between border-t pt-2 font-medium">
            <span>预计收费</span>
            <span class="tabular-nums"
                >¥{{ estimatedAmount.toFixed(2) }} ·
                {{ estimatedLessons }} 节</span
            >
        </div>
    </div>
</template>
