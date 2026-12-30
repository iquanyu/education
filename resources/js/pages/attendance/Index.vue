<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { AlertCircle, CheckCircle2, PauseCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { BreadcrumbItem } from '@/types';

interface CalendarEntry {
    classId: number;
    className: string;
    courseName: string;
    teacherName: string | null;
    status: string;
    suspended: boolean;
    finished: boolean;
    hasAttendance: boolean;
    needsAttendance: boolean;
    markedCount: number;
    studentCount: number;
}

const props = defineProps<{
    calendar: Record<string, CalendarEntry[]>;
    month: string;
    today: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '教学日历', href: '/admin/attendance' },
        ] satisfies BreadcrumbItem[],
    },
});

// ---- 月历网格（周一起始，前后补位）----
const weeks = computed(() => {
    const [y, m] = props.month.split('-').map(Number);
    const first = new Date(y!, m! - 1, 1);
    const daysInMonth = new Date(y!, m!, 0).getDate();

    // 周一=0 ... 周日=6
    const leading = (first.getDay() + 6) % 7;
    const cells: (string | null)[] = Array(leading).fill(null);

    for (let d = 1; d <= daysInMonth; d++) {
        cells.push(`${props.month}-${String(d).padStart(2, '0')}`);
    }

    while (cells.length % 7 !== 0) {
        cells.push(null);
    }

    const result: (string | null)[][] = [];
    for (let i = 0; i < cells.length; i += 7) {
        result.push(cells.slice(i, i + 7));
    }

    return result;
});

const weekdayHeaders = ['一', '二', '三', '四', '五', '六', '日'];

const monthLabel = computed(() => {
    const [y, m] = props.month.split('-').map(Number);
    return `${y} 年 ${m} 月`;
});

const prevMonth = () => {
    const [y, m] = props.month.split('-').map(Number);
    const d = new Date(y!, m! - 2, 1);
    router.get('/admin/attendance', {
        month: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`,
    });
};

const nextMonth = () => {
    const [y, m] = props.month.split('-').map(Number);
    const d = new Date(y!, m!, 1);
    router.get('/admin/attendance', {
        month: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`,
    });
};

const goToday = () => {
    router.get('/admin/attendance', { month: props.today.slice(0, 7) });
};

// 本月待点名统计
const needsCount = computed(
    () =>
        Object.values(props.calendar)
            .flat()
            .filter((e) => e.needsAttendance).length,
);

// ---- 当日详情 Dialog ----
interface DayEntry extends CalendarEntry {
    rollCallHref: string;
}

const openDate = ref<string | null>(null);
const dayEntries = ref<DayEntry[]>([]);
const loadingDay = ref(false);

const openDay = async (date: string) => {
    openDate.value = date;
    loadingDay.value = true;
    try {
        const res = await fetch(`/admin/attendance/day-classes?date=${date}`, {
            headers: { Accept: 'application/json' },
        });
        const data = (await res.json()) as { classes: CalendarEntry[] };
        dayEntries.value = data.classes.map((c) => ({
            ...c,
            rollCallHref: `/admin/attendance/roll-call?class_id=${c.classId}&date=${date}`,
        }));
    } catch {
        dayEntries.value = [];
    } finally {
        loadingDay.value = false;
    }
};

const entryTone = (entry: CalendarEntry): string => {
    if (entry.suspended)
        return 'border-muted bg-muted/40 text-muted-foreground';
    if (entry.finished)
        return 'border-transparent bg-muted/30 text-muted-foreground';
    if (entry.hasAttendance)
        return 'border-emerald-200 bg-emerald-50 text-emerald-800';
    return 'border-amber-200 bg-amber-50 text-amber-800';
};
</script>

<template>
    <Head title="教学日历" />

    <div class="space-y-4 p-4 sm:p-6">
        <!-- 月份切换 -->
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold">{{ monthLabel }}</h1>
            <div class="flex items-center gap-2">
                <Button
                    v-if="needsCount > 0"
                    variant="outline"
                    size="sm"
                    class="gap-1 text-amber-700"
                >
                    <AlertCircle class="size-4" /> {{ needsCount }} 课次待点名
                </Button>
                <Button
                    variant="ghost"
                    size="sm"
                    @click="router.get('/admin/attendance/gaps')"
                >
                    漏点名
                </Button>
                <Button
                    variant="ghost"
                    size="sm"
                    @click="router.get('/admin/attendance/statistics')"
                >
                    统计
                </Button>
                <Button variant="outline" size="sm" @click="prevMonth">
                    上月
                </Button>
                <Button variant="outline" size="sm" @click="goToday">
                    今天
                </Button>
                <Button variant="outline" size="sm" @click="nextMonth">
                    下月
                </Button>
            </div>
        </div>

        <!-- 月历网格 -->
        <Card>
            <CardContent class="p-2 sm:p-4">
                <div
                    class="grid grid-cols-7 gap-1 text-center text-xs text-muted-foreground sm:gap-2"
                >
                    <div v-for="w in weekdayHeaders" :key="w" class="py-1">
                        周{{ w }}
                    </div>
                </div>

                <div
                    v-for="(week, wi) in weeks"
                    :key="wi"
                    class="mt-1 grid grid-cols-7 gap-1 sm:gap-2"
                >
                    <div
                        v-for="(date, di) in week"
                        :key="di"
                        class="min-h-20 rounded-md border p-1 sm:min-h-28 sm:p-1.5"
                        :class="
                            date === null
                                ? 'border-transparent'
                                : date === today
                                  ? 'border-primary/60'
                                  : 'border-border/60'
                        "
                    >
                        <template v-if="date !== null">
                            <p
                                class="text-xs font-medium"
                                :class="
                                    date === today
                                        ? 'text-primary'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{ Number(date.slice(8)) }}
                            </p>
                            <div class="mt-1 space-y-1">
                                <button
                                    v-for="entry in (
                                        calendar[date] ?? []
                                    ).slice(0, 3)"
                                    :key="entry.classId"
                                    type="button"
                                    class="block w-full truncate rounded border px-1 py-0.5 text-left text-[11px] leading-tight sm:text-xs"
                                    :class="entryTone(entry)"
                                    :title="`${entry.courseName} · ${entry.className}${entry.teacherName ? ' · ' + entry.teacherName : ''}`"
                                    @click="openDay(date)"
                                >
                                    {{ entry.className }}
                                </button>
                                <p
                                    v-if="(calendar[date] ?? []).length > 3"
                                    class="text-[11px] text-muted-foreground"
                                >
                                    +{{ (calendar[date] ?? []).length - 3 }}
                                    更多
                                </p>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- 图例 -->
                <div
                    class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
                >
                    <span class="flex items-center gap-1">
                        <CheckCircle2 class="size-3.5 text-emerald-600" />
                        已打卡
                    </span>
                    <span class="flex items-center gap-1">
                        <AlertCircle class="size-3.5 text-amber-600" /> 待点名
                    </span>
                    <span class="flex items-center gap-1">
                        <PauseCircle class="size-3.5 text-muted-foreground" />
                        停课区间（只读）
                    </span>
                    <span>灰底 = 已结课（历史）</span>
                </div>
            </CardContent>
        </Card>
    </div>

    <!-- 当日班级 Dialog -->
    <Dialog
        :open="openDate !== null"
        @update:open="openDate = $event ? openDate : null"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ openDate }} 课次</DialogTitle>
            </DialogHeader>
            <div
                v-if="loadingDay"
                class="py-6 text-center text-sm text-muted-foreground"
            >
                加载中…
            </div>
            <div
                v-else-if="dayEntries.length === 0"
                class="py-6 text-center text-sm text-muted-foreground"
            >
                当日无课次
            </div>
            <div v-else class="space-y-2">
                <div
                    v-for="entry in dayEntries"
                    :key="entry.classId"
                    class="flex items-center justify-between gap-2 rounded-md border px-3 py-2"
                    :class="entry.suspended ? 'border-muted bg-muted/40' : ''"
                >
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium">
                            {{ entry.courseName }} · {{ entry.className }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ entry.teacherName || '未安排教师' }} ·
                            {{
                                entry.suspended
                                    ? '停课区间（只读）'
                                    : entry.finished
                                      ? '已结课（历史）'
                                      : entry.hasAttendance
                                        ? `已打卡 ${entry.markedCount}/${entry.studentCount}`
                                        : `待点名 ${entry.markedCount}/${entry.studentCount}`
                            }}
                        </p>
                    </div>
                    <Button
                        v-if="!entry.suspended && !entry.finished"
                        variant="outline"
                        size="sm"
                        @click="router.get(entry.rollCallHref)"
                    >
                        {{ entry.hasAttendance ? '修改考勤' : '开始点名' }}
                    </Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
