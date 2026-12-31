<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, GraduationCap } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

interface TeacherDto {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    title: string | null;
    bio: string | null;
    status: string;
    hasLogin: boolean;
    loginName: string | null;
}

interface ClassRow {
    id: number;
    name: string;
    course_name: string;
    time_range: string;
    date_range: string;
    lesson_count: number;
    status: string;
    status_label: string;
    enrollment_count: number;
}

const props = defineProps<{
    teacher: TeacherDto;
    statusLabel: string;
    classes: ClassRow[];
    stats: {
        active_classes: number;
        total_classes: number;
        total_lessons: number;
        month_lessons: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '教师管理', href: '/admin/teachers' },
            { title: '教师详情', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});
</script>

<template>
    <Head :title="`教师详情 - ${teacher.name}`" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1
                    class="flex items-center gap-2 text-2xl font-semibold tracking-tight"
                >
                    {{ teacher.name }}
                    <span
                        class="rounded px-1.5 py-0.5 align-middle text-xs font-normal"
                        :class="
                            teacher.status === 'active'
                                ? 'bg-emerald-100 text-emerald-700'
                                : 'bg-gray-200 text-gray-600'
                        "
                    >
                        {{ statusLabel }}
                    </span>
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ teacher.title || '教师' }}
                </p>
            </div>
            <Link href="/admin/teachers">
                <Button variant="outline" size="sm">
                    <ArrowLeft class="mr-2 h-4 w-4" />
                    返回教师列表
                </Button>
            </Link>
        </div>

        <!-- 档案 + 统计 -->
        <div class="grid gap-4 lg:grid-cols-3">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">档案</CardTitle>
                </CardHeader>
                <CardContent class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">联系电话</span>
                        <PhoneLink :phone="teacher.phone" />
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">邮箱</span>
                        <span>{{ teacher.email ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">登录账号</span>
                        <span>{{
                            teacher.hasLogin
                                ? (teacher.loginName ?? '已开通')
                                : '未开通'
                        }}</span>
                    </div>
                    <div v-if="teacher.bio" class="border-t pt-2">
                        <p class="text-xs text-muted-foreground">
                            {{ teacher.bio }}
                        </p>
                    </div>
                </CardContent>
            </Card>

            <Card class="lg:col-span-2">
                <CardHeader>
                    <CardTitle class="text-base">任教概况</CardTitle>
                </CardHeader>
                <CardContent class="grid grid-cols-4 gap-4">
                    <div class="rounded-md border p-3">
                        <p class="text-xs text-muted-foreground">本月课次</p>
                        <p class="text-xl font-semibold tabular-nums">
                            {{ stats.month_lessons }}
                        </p>
                    </div>
                    <div class="rounded-md border p-3">
                        <p class="text-xs text-muted-foreground">开课中班级</p>
                        <p class="text-xl font-semibold tabular-nums">
                            {{ stats.active_classes }}
                        </p>
                    </div>
                    <div class="rounded-md border p-3">
                        <p class="text-xs text-muted-foreground">累计带班</p>
                        <p class="text-xl font-semibold tabular-nums">
                            {{ stats.total_classes }}
                        </p>
                    </div>
                    <div class="rounded-md border p-3">
                        <p class="text-xs text-muted-foreground">累计课次</p>
                        <p class="text-xl font-semibold tabular-nums">
                            {{ stats.total_lessons }}
                        </p>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- 班级列表 -->
        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <CalendarDays class="size-4" />
                    任教班级（{{ classes.length }}）
                </CardTitle>
            </CardHeader>
            <CardContent class="p-0">
                <div
                    v-if="classes.length === 0"
                    class="py-12 text-center text-sm text-muted-foreground"
                >
                    暂无任教班级
                </div>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>班级</TableHead>
                            <TableHead>课程</TableHead>
                            <TableHead>时段</TableHead>
                            <TableHead>课表区间</TableHead>
                            <TableHead>课次</TableHead>
                            <TableHead>在读人数</TableHead>
                            <TableHead>状态</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="cls in classes" :key="cls.id">
                            <TableCell>
                                <Link
                                    :href="`/admin/classes/${cls.id}`"
                                    class="font-medium hover:underline"
                                >
                                    {{ cls.name }}
                                </Link>
                            </TableCell>
                            <TableCell>{{ cls.course_name }}</TableCell>
                            <TableCell class="tabular-nums">{{
                                cls.time_range
                            }}</TableCell>
                            <TableCell class="text-xs text-muted-foreground">
                                {{ cls.date_range }}
                            </TableCell>
                            <TableCell class="tabular-nums"
                                >{{ cls.lesson_count }} 次</TableCell
                            >
                            <TableCell class="tabular-nums">{{
                                cls.enrollment_count
                            }}</TableCell>
                            <TableCell>
                                <span
                                    :class="
                                        cls.status === 'active'
                                            ? 'text-emerald-600'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{ cls.status_label }}
                                </span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <!-- 教学日历入口 -->
        <div class="flex justify-end">
            <Link href="/admin/attendance">
                <Button variant="outline" size="sm">
                    <GraduationCap class="mr-2 h-4 w-4" />
                    查看教学日历
                </Button>
            </Link>
        </div>
    </div>
</template>
