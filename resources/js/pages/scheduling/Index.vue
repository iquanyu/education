<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    CalendarDays,
    Clock,
    MoreHorizontal,
    Pencil,
    Plus,
    Search,
    Trash2,
    Users,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Pagination from '@/components/Pagination.vue';
import ResponsiveDialog from '@/components/ResponsiveDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import type { BreadcrumbItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '班级管理', href: '/admin/classes' },
        ] satisfies BreadcrumbItem[],
    },
});

interface ClassRow {
    id: number;
    courseId: number;
    courseName: string;
    name: string;
    teacherId: number | null;
    teacherName: string | null;
    classroomId: number | null;
    classroomName: string | null;
    startTime: string;
    endTime: string;
    maxStudents: number;
    activeStudents: number;
    lessonsCount: number;
    firstDate: string | null;
    lastDate: string | null;
    status: string;
}

interface SelectOption {
    value: number;
    label: string;
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

const props = defineProps<{
    classes: Paginated<ClassRow>;
    courses: SelectOption[];
    teachers: SelectOption[];
    classrooms: { value: number; label: string; capacity: number }[];
    filters: { search?: string; status?: string; course_id?: string };
}>();

const showDialog = ref(false);
const editing = ref<ClassRow | null>(null);
const deleting = ref<ClassRow | null>(null);
const showDeleteDialog = ref(false);

const search = ref(props.filters.search || '');
const statusFilter = ref(props.filters.status || 'all');
const courseFilter = ref(props.filters.course_id || 'all');

const weekdayOptions = [
    { value: 1, label: '一' },
    { value: 2, label: '二' },
    { value: 3, label: '三' },
    { value: 4, label: '四' },
    { value: 5, label: '五' },
    { value: 6, label: '六' },
    { value: 0, label: '日' },
];

const form = useForm({
    course_id: '' as string | number,
    teacher_id: '' as string | number,
    name: '',
    classroom_id: '' as string | number,
    start_time: '09:00',
    end_time: '10:30',
    max_students: 12,
    weekdays: [] as number[],
    start_from: '',
    weeks: 16,
    target_lessons: '' as string | number,
    extra_dates: [] as string[],
    excluded_dates: [] as string[],
    remark: '',
});

// 排课冲突/零课次错误挂在 class_dates 键上（后端 ScheduleConflictService 与
// ClassService 零课次守卫），但该字段不由表单提交（由 weekdays 生成），
// 用本地 ref 接住 onError 桥接展示。
const classDatesError = ref('');

const openCreate = () => {
    editing.value = null;
    form.reset();
    form.clearErrors();
    classDatesError.value = '';
    form.start_time = '09:00';
    form.end_time = '10:30';
    form.max_students = 12;
    form.weeks = 16;
    showDialog.value = true;
};

const openEdit = (cls: ClassRow) => {
    editing.value = cls;
    form.reset();
    form.clearErrors();
    classDatesError.value = '';
    form.course_id = cls.courseId;
    form.teacher_id = cls.teacherId ?? '';
    form.name = cls.name;
    form.classroom_id = cls.classroomId ?? '';
    form.start_time = cls.startTime;
    form.end_time = cls.endTime;
    form.max_students = cls.maxStudents;
    showDialog.value = true;
};

const toggleWeekday = (day: number) => {
    const idx = form.weekdays.indexOf(day);
    if (idx >= 0) {
        form.weekdays.splice(idx, 1);
    } else {
        form.weekdays.push(day);
    }
};

const submit = () => {
    classDatesError.value = '';
    if (editing.value) {
        form.put(`/admin/classes/${editing.value.id}`, {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
            onError: (errors) => {
                classDatesError.value =
                    (errors as Record<string, string>).class_dates ?? '';
            },
        });
    } else {
        form.post('/admin/classes', {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
            onError: (errors) => {
                classDatesError.value =
                    (errors as Record<string, string>).class_dates ?? '';
            },
        });
    }
};

const confirmDelete = () => {
    if (deleting.value) {
        router.delete(`/admin/classes/${deleting.value.id}`);
        deleting.value = null;
    }
};

const statusLabel: Record<string, string> = {
    active: '开课中',
    inactive: '已停课',
    finished: '已结课',
};

const statusBadgeClass: Record<string, string> = {
    active: 'bg-emerald-100 text-emerald-700',
    inactive: 'bg-amber-100 text-amber-700',
    finished: 'bg-muted text-muted-foreground',
};

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

watch([search, statusFilter, courseFilter], () => {
    if (debounceTimer) clearTimeout(debounceTimer);

    debounceTimer = setTimeout(() => {
        router.get(
            '/admin/classes',
            {
                search: search.value || undefined,
                status:
                    statusFilter.value !== 'all'
                        ? statusFilter.value
                        : undefined,
                course_id:
                    courseFilter.value !== 'all'
                        ? courseFilter.value
                        : undefined,
            },
            { preserveState: true, replace: true },
        );
    }, 300);
});
</script>

<template>
    <Head title="班级管理" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">班级管理</h1>
                <p class="text-sm text-muted-foreground">
                    共 {{ classes.total }} 个班级
                </p>
            </div>
            <Button size="sm" @click="openCreate">
                <Plus class="mr-2 h-4 w-4" />
                新增班级
            </Button>
        </div>

        <Card>
            <CardContent class="pt-6">
                <div class="flex flex-wrap gap-4">
                    <div class="relative">
                        <Search
                            class="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            placeholder="搜索班级 / 课程名..."
                            class="w-[240px] pl-9"
                        />
                    </div>
                    <Select v-model="statusFilter">
                        <SelectTrigger class="w-[130px]">
                            <SelectValue placeholder="状态" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">全部状态</SelectItem>
                            <SelectItem value="active">开课中</SelectItem>
                            <SelectItem value="finished">已结课</SelectItem>
                        </SelectContent>
                    </Select>
                    <Select v-model="courseFilter">
                        <SelectTrigger class="w-[180px]">
                            <SelectValue placeholder="课程" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">全部课程</SelectItem>
                            <SelectItem
                                v-for="c in courses"
                                :key="c.value"
                                :value="String(c.value)"
                            >
                                {{ c.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow class="bg-muted/50 hover:bg-muted/50">
                                <TableHead class="font-semibold"
                                    >班级</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >授课教师</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >时段</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >课次区间</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >在读/上限</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >状态</TableHead
                                >
                                <TableHead class="w-[70px]"></TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="classes.data.length === 0">
                                <TableCell colspan="7" class="h-32 text-center">
                                    <div
                                        class="flex flex-col items-center gap-2"
                                    >
                                        <Users
                                            class="h-8 w-8 text-muted-foreground/50"
                                        />
                                        <p class="text-muted-foreground">
                                            暂无班级，点击右上角新增
                                        </p>
                                    </div>
                                </TableCell>
                            </TableRow>
                            <TableRow v-for="cls in classes.data" :key="cls.id">
                                <TableCell>
                                    <div class="font-medium">
                                        <Link
                                            :href="`/admin/classes/${cls.id}`"
                                            class="hover:underline"
                                        >
                                            {{ cls.courseName }} ·
                                            {{ cls.name }}
                                        </Link>
                                    </div>
                                    <div
                                        v-if="cls.classroomName"
                                        class="text-xs text-muted-foreground"
                                    >
                                        {{ cls.classroomName }}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    {{ cls.teacherName || '待定' }}
                                </TableCell>
                                <TableCell>
                                    <div
                                        class="flex items-center gap-1 text-sm"
                                    >
                                        <Clock class="h-3.5 w-3.5" />
                                        {{ cls.startTime }}-{{ cls.endTime }}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <div
                                        class="flex items-center gap-1 text-sm"
                                    >
                                        <CalendarDays class="h-3.5 w-3.5" />
                                        {{ cls.firstDate }} ~ {{ cls.lastDate }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        共 {{ cls.lessonsCount }} 次
                                    </div>
                                </TableCell>
                                <TableCell class="tabular-nums">
                                    <span
                                        :class="
                                            cls.maxStudents > 0 &&
                                            cls.activeStudents >=
                                                cls.maxStudents
                                                ? 'font-medium text-red-600 dark:text-red-400'
                                                : ''
                                        "
                                    >
                                        {{ cls.activeStudents
                                        }}<template v-if="cls.maxStudents > 0">
                                            /{{ cls.maxStudents }}</template
                                        >
                                    </span>
                                </TableCell>
                                <TableCell>
                                    <span
                                        :class="[
                                            'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
                                            statusBadgeClass[cls.status],
                                        ]"
                                    >
                                        {{ statusLabel[cls.status] }}
                                    </span>
                                </TableCell>
                                <TableCell>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                title="更多操作"
                                                :aria-label="`操作 ${cls.name}`"
                                            >
                                                <MoreHorizontal
                                                    class="h-4 w-4"
                                                />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @click="
                                                    router.get(
                                                        `/admin/classes/${cls.id}`,
                                                    )
                                                "
                                            >
                                                <Users class="mr-2 h-4 w-4" />
                                                班级详情
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @click="openEdit(cls)"
                                            >
                                                <Pencil class="mr-2 h-4 w-4" />
                                                编辑
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                class="cursor-pointer text-destructive"
                                                @click="
                                                    deleting = cls;
                                                    showDeleteDialog = true;
                                                "
                                            >
                                                <Trash2 class="mr-2 h-4 w-4" />
                                                删除
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
                <div v-if="classes.last_page > 1" class="border-t p-4">
                    <Pagination
                        :current-page="classes.current_page"
                        :last-page="classes.last_page"
                        :from="classes.from"
                        :to="classes.to"
                        :total="classes.total"
                        :links="classes.links"
                    />
                </div>
            </CardContent>
        </Card>

        <ResponsiveDialog
            v-model:open="showDialog"
            :title="editing ? '编辑班级' : '新增班级'"
            content-class="sm:max-w-xl"
        >
            <form class="grid gap-4 py-4" @submit.prevent="submit">
                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label>课程</Label>
                        <Select v-model="form.course_id" :disabled="!!editing">
                            <SelectTrigger>
                                <SelectValue placeholder="选择课程" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="c in courses"
                                    :key="c.value"
                                    :value="String(c.value)"
                                >
                                    {{ c.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="form.errors.course_id"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.course_id }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="name">班级名称</Label>
                        <Input
                            id="name"
                            v-model="form.name"
                            placeholder="如：周六上午1班"
                            required
                        />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label>授课教师</Label>
                        <!-- Reka Select 不允许空字符串 value 的 SelectItem（渲染抛
                             异常打断组件更新，错误只在 console），用 none 哨兵值 -->
                        <Select
                            :model-value="
                                form.teacher_id === ''
                                    ? 'none'
                                    : String(form.teacher_id)
                            "
                            @update:model-value="
                                (v: unknown) => {
                                    form.teacher_id =
                                        v == null || v === 'none'
                                            ? ''
                                            : String(v);
                                }
                            "
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="选择教师" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">待定</SelectItem>
                                <SelectItem
                                    v-for="t in teachers"
                                    :key="t.value"
                                    :value="String(t.value)"
                                >
                                    {{ t.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid gap-2">
                        <Label>教室</Label>
                        <Select
                            :model-value="
                                form.classroom_id === ''
                                    ? 'none'
                                    : String(form.classroom_id)
                            "
                            @update:model-value="
                                (v: unknown) => {
                                    form.classroom_id =
                                        v == null || v === 'none'
                                            ? ''
                                            : String(v);
                                }
                            "
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="选择教室" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">暂不指定</SelectItem>
                                <SelectItem
                                    v-for="c in classrooms"
                                    :key="c.value"
                                    :value="String(c.value)"
                                >
                                    {{ c.label }}（{{ c.capacity }}人）
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-4">
                    <div class="grid gap-2">
                        <Label for="start_time">开始时间</Label>
                        <Input
                            id="start_time"
                            v-model="form.start_time"
                            type="time"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="end_time">结束时间</Label>
                        <Input
                            id="end_time"
                            v-model="form.end_time"
                            type="time"
                            required
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="max_students">人数上限</Label>
                        <Input
                            id="max_students"
                            v-model.number="form.max_students"
                            type="number"
                            min="0"
                            required
                        />
                        <p class="text-xs text-muted-foreground">0 = 不限</p>
                    </div>
                </div>

                <div v-if="!editing" class="space-y-3 rounded-lg border p-4">
                    <div class="text-sm font-medium">排课（周几重复）</div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-for="d in weekdayOptions"
                            :key="d.value"
                            type="button"
                            :variant="
                                form.weekdays.includes(d.value)
                                    ? 'default'
                                    : 'outline'
                            "
                            size="sm"
                            class="min-w-10"
                            @click="toggleWeekday(d.value)"
                        >
                            {{ d.label }}
                        </Button>
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div class="grid gap-2">
                            <Label for="start_from">起始日期</Label>
                            <Input
                                id="start_from"
                                v-model="form.start_from"
                                type="date"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="weeks">持续周数</Label>
                            <Input
                                id="weeks"
                                v-model.number="form.weeks"
                                type="number"
                                min="1"
                                max="52"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="target_lessons">目标课次</Label>
                            <Input
                                id="target_lessons"
                                v-model="form.target_lessons"
                                type="number"
                                min="1"
                                placeholder="优先于周数"
                            />
                        </div>
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="remark">备注</Label>
                    <Textarea
                        id="remark"
                        v-model="form.remark"
                        placeholder="内部备注"
                        rows="2"
                    />
                </div>

                <p
                    v-if="classDatesError"
                    class="text-xs text-destructive"
                    role="alert"
                >
                    {{ classDatesError }}
                </p>

                <div class="flex justify-end gap-2">
                    <Button variant="outline" @click="showDialog = false">
                        取消
                    </Button>
                    <Button :disabled="form.processing" @click="submit">
                        {{ editing ? '保存修改' : '创建班级' }}
                    </Button>
                </div>
            </form>
        </ResponsiveDialog>

        <ConfirmDialog
            v-model:open="showDeleteDialog"
            title="确认删除班级"
            description="已结课班级无法删除；有报名记录后班级不可删除。"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="confirmDelete"
        />
    </div>
</template>
