<script setup lang="ts">
import { CalendarX2 } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { ScrollArea, ScrollBar } from '@/components/ui/scroll-area';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

interface MatrixCell {
    status: string;
    label: string;
}

defineProps<{
    dates: string[];
    suspendedDates: string[];
    students: {
        studentId: number;
        studentName: string;
        cells: Record<string, MatrixCell>;
    }[];
}>();

const expanded = ref(false);

const cellClass = (status: string): string => {
    switch (status) {
        case 'present':
            return 'text-emerald-600';
        case 'leave':
            return 'text-amber-600';
        case 'makeup':
            return 'text-blue-600';
        default:
            return 'text-muted-foreground';
    }
};
</script>

<template>
    <Card>
        <CardContent class="p-4 sm:p-6">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <p class="flex items-center gap-1.5 text-sm font-medium">
                    考勤矩阵（{{ dates.length }} 课次）
                </p>
                <Button
                    variant="outline"
                    size="sm"
                    @click="expanded = !expanded"
                >
                    {{ expanded ? '收起' : '展开' }}
                </Button>
            </div>

            <div
                v-if="dates.length === 0"
                class="py-6 text-center text-sm text-muted-foreground"
            >
                尚未上过课
            </div>

            <div v-else-if="expanded" class="rounded-md border">
                <ScrollArea class="w-full whitespace-nowrap">
                    <ScrollBar orientation="horizontal" />
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead class="sticky left-0 bg-background">
                                    学员
                                </TableHead>
                                <TableHead
                                    v-for="d in dates"
                                    :key="d"
                                    class="whitespace-nowrap"
                                    :class="
                                        suspendedDates.includes(d)
                                            ? 'bg-muted/50 text-muted-foreground'
                                            : ''
                                    "
                                >
                                    {{ d.slice(5) }}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="s in students" :key="s.studentId">
                                <TableCell
                                    class="sticky left-0 bg-background font-medium"
                                >
                                    {{ s.studentName }}
                                </TableCell>
                                <TableCell
                                    v-for="d in dates"
                                    :key="d"
                                    class="text-center text-xs"
                                    :class="
                                        suspendedDates.includes(d)
                                            ? 'bg-muted/40 text-muted-foreground'
                                            : cellClass(
                                                  s.cells[d]?.status ?? 'none',
                                              )
                                    "
                                >
                                    <template v-if="suspendedDates.includes(d)">
                                        <CalendarX2
                                            class="mx-auto size-3.5 text-muted-foreground"
                                        />
                                    </template>
                                    <template v-else>
                                        {{ s.cells[d]?.label ?? '未点' }}
                                    </template>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </ScrollArea>
            </div>

            <p
                v-if="suspendedDates.length > 0 && expanded"
                class="mt-2 text-xs text-muted-foreground"
            >
                灰色列为停课区间内的课次（只读）。
            </p>
        </CardContent>
    </Card>
</template>
