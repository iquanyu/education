<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    BookOpen,
    MoreHorizontal,
    Pencil,
    Plus,
    Search,
    Trash2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import { Switch } from '@/components/ui/switch';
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
            { title: '课程管理', href: '/admin/courses' },
        ] satisfies BreadcrumbItem[],
    },
});

interface Course {
    id: number;
    name: string;
    courseType: string;
    courseTypeLabel: string;
    gradeType: string;
    grade: string | null;
    totalLessons: number;
    lessonDuration: number;
    lessonPrice: string;
    totalPrice: string | null;
    status: string;
    isEnrollable: boolean;
    remark: string | null;
    classesCount: number;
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
    courses: Paginated<Course>;
    filters: {
        search?: string;
        status?: string;
        course_type?: string;
    };
}>();

const showDialog = ref(false);
const editing = ref<Course | null>(null);
const deleting = ref<Course | null>(null);
const showDeleteDialog = ref(false);

const search = ref(props.filters.search || '');
const statusFilter = ref(props.filters.status || 'all');
const courseTypeFilter = ref(props.filters.course_type || 'all');

const form = useForm({
    name: '',
    description: '',
    course_type: 'spring_autumn',
    grade_type: 'general',
    grade: '',
    total_lessons: 16,
    lesson_duration: 90,
    lesson_price: 40,
    total_price: '' as string | number,
    is_enrollable: true,
    start_date: null as string | null,
    end_date: null as string | null,
    remark: '',
});

const gradeOptions = [
    '幼儿园小班',
    '幼儿园中班',
    '幼儿园大班',
    '一年级',
    '二年级',
    '三年级',
    '四年级',
    '五年级',
    '六年级',
    '初一',
    '初二',
    '初三',
    '高一',
    '高二',
    '高三',
];

const computedTotal = computed(() => {
    const manual = Number(form.total_price);
    if (form.total_price !== '' && !Number.isNaN(manual) && manual > 0) {
        return manual;
    }
    return form.total_lessons * form.lesson_price;
});

const openCreate = () => {
    editing.value = null;
    form.reset();
    form.clearErrors();
    showDialog.value = true;
};

const openEdit = (course: Course) => {
    editing.value = course;
    form.reset();
    form.clearErrors();
    form.name = course.name;
    form.course_type = course.courseType;
    form.grade_type = course.gradeType;
    form.grade = course.grade || '';
    form.total_lessons = course.totalLessons;
    form.lesson_duration = course.lessonDuration;
    form.lesson_price = Number(course.lessonPrice);
    form.total_price = course.totalPrice ? Number(course.totalPrice) : '';
    form.is_enrollable = course.isEnrollable;
    form.remark = course.remark || '';
    showDialog.value = true;
};

const submit = () => {
    if (editing.value) {
        form.put(`/admin/courses/${editing.value.id}`, {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
        });
    } else {
        form.post('/admin/courses', {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
        });
    }
};

const confirmDelete = () => {
    if (deleting.value) {
        router.delete(`/admin/courses/${deleting.value.id}`);
        deleting.value = null;
    }
};

const statusLabel = (course: Course) => {
    if (course.status === 'finished') return '已结课';
    return course.isEnrollable ? '在营' : '停止招生';
};

const statusBadgeClass = (course: Course) => {
    if (course.status === 'finished') return 'bg-muted text-muted-foreground';
    return course.isEnrollable
        ? 'bg-emerald-100 text-emerald-700'
        : 'bg-amber-100 text-amber-700';
};

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

watch([search, statusFilter, courseTypeFilter], () => {
    if (debounceTimer) clearTimeout(debounceTimer);

    debounceTimer = setTimeout(() => {
        router.get(
            '/admin/courses',
            {
                search: search.value || undefined,
                status:
                    statusFilter.value !== 'all'
                        ? statusFilter.value
                        : undefined,
                course_type:
                    courseTypeFilter.value !== 'all'
                        ? courseTypeFilter.value
                        : undefined,
            },
            { preserveState: true, replace: true },
        );
    }, 300);
});
</script>

<template>
    <Head title="课程管理" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">课程管理</h1>
                <p class="text-sm text-muted-foreground">
                    共 {{ courses.total }} 门课程
                </p>
            </div>
            <Button size="sm" @click="openCreate">
                <Plus class="mr-2 h-4 w-4" />
                新增课程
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
                            placeholder="搜索课程名..."
                            class="w-[240px] pl-9"
                        />
                    </div>
                    <Select v-model="statusFilter">
                        <SelectTrigger class="w-[140px]">
                            <SelectValue placeholder="状态" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">全部状态</SelectItem>
                            <SelectItem value="active">在营</SelectItem>
                            <SelectItem value="finished">已结课</SelectItem>
                        </SelectContent>
                    </Select>
                    <Select v-model="courseTypeFilter">
                        <SelectTrigger class="w-[140px]">
                            <SelectValue placeholder="类型" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">全部类型</SelectItem>
                            <SelectItem value="spring_autumn">
                                春秋课程
                            </SelectItem>
                            <SelectItem value="winter_summer">
                                寒暑课程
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
                                    >课程</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >状态</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >年级</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >课次 / 时长</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >单价</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >班级数</TableHead
                                >
                                <TableHead class="w-[70px]"></TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="courses.data.length === 0">
                                <TableCell colspan="7" class="h-32 text-center">
                                    <p class="text-muted-foreground">
                                        暂无课程，点击右上角新增
                                    </p>
                                </TableCell>
                            </TableRow>
                            <TableRow
                                v-for="course in courses.data"
                                :key="course.id"
                            >
                                <TableCell>
                                    <Link
                                        :href="`/admin/courses/${course.id}`"
                                        class="font-medium hover:underline"
                                    >
                                        {{ course.name }}
                                    </Link>
                                    <div class="text-xs text-muted-foreground">
                                        {{ course.courseTypeLabel }}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <span
                                        :class="[
                                            'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
                                            statusBadgeClass(course),
                                        ]"
                                    >
                                        {{ statusLabel(course) }}
                                    </span>
                                </TableCell>
                                <TableCell>
                                    {{
                                        course.gradeType === 'general'
                                            ? '通用'
                                            : course.grade || '-'
                                    }}
                                </TableCell>
                                <TableCell>
                                    {{ course.totalLessons }} 次 ·
                                    {{ course.lessonDuration }} 分钟
                                </TableCell>
                                <TableCell>
                                    ¥{{ course.lessonPrice }}
                                </TableCell>
                                <TableCell>
                                    {{ course.classesCount }}
                                </TableCell>
                                <TableCell>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                title="更多操作"
                                                :aria-label="`操作 ${course.name}`"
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
                                                        `/admin/courses/${course.id}`,
                                                    )
                                                "
                                            >
                                                <BookOpen
                                                    class="mr-2 h-4 w-4"
                                                />
                                                详情
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @click="openEdit(course)"
                                            >
                                                <Pencil class="mr-2 h-4 w-4" />
                                                编辑
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                class="cursor-pointer text-destructive"
                                                @click="
                                                    deleting = course;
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
                <div v-if="courses.last_page > 1" class="border-t p-4">
                    <Pagination
                        :current-page="courses.current_page"
                        :last-page="courses.last_page"
                        :from="courses.from"
                        :to="courses.to"
                        :total="courses.total"
                        :links="courses.links"
                    />
                </div>
            </CardContent>
        </Card>

        <Dialog v-model:open="showDialog">
            <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {{ editing ? '编辑课程' : '新增课程' }}
                    </DialogTitle>
                </DialogHeader>
                <form class="grid gap-4 py-4" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label for="name">课程名称</Label>
                        <Input
                            id="name"
                            v-model="form.name"
                            placeholder="如：数学思维启蒙"
                            required
                        />
                        <p
                            v-if="form.errors.name"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="grid gap-2">
                            <Label>课程类型</Label>
                            <Select v-model="form.course_type">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="spring_autumn">
                                        春秋课程
                                    </SelectItem>
                                    <SelectItem value="winter_summer">
                                        寒暑课程
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="grid gap-2">
                            <Label>年级类型</Label>
                            <Select v-model="form.grade_type">
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="general">
                                        通用课程
                                    </SelectItem>
                                    <SelectItem value="specific">
                                        绑定年级
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div
                        v-if="form.grade_type === 'specific'"
                        class="grid gap-2"
                    >
                        <Label>绑定年级</Label>
                        <Select v-model="form.grade">
                            <SelectTrigger>
                                <SelectValue placeholder="选择年级" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="g in gradeOptions"
                                    :key="g"
                                    :value="g"
                                >
                                    {{ g }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="form.errors.grade"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.grade }}
                        </p>
                    </div>

                    <div class="grid grid-cols-3 gap-4">
                        <div class="grid gap-2">
                            <Label for="total_lessons">总课次</Label>
                            <Input
                                id="total_lessons"
                                v-model.number="form.total_lessons"
                                type="number"
                                min="1"
                                required
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="lesson_duration">单节时长(分)</Label>
                            <Input
                                id="lesson_duration"
                                v-model.number="form.lesson_duration"
                                type="number"
                                min="30"
                                step="10"
                                required
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="lesson_price">单节费用(¥)</Label>
                            <Input
                                id="lesson_price"
                                v-model.number="form.lesson_price"
                                type="number"
                                min="0"
                                step="0.01"
                                required
                            />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="total_price">
                            课程总价(¥)
                            <span
                                class="text-xs font-normal text-muted-foreground"
                            >
                                留空按 {{ computedTotal }} 计算
                            </span>
                        </Label>
                        <Input
                            id="total_price"
                            v-model.number="form.total_price"
                            type="number"
                            min="0"
                            step="0.01"
                            placeholder="默认 课次 × 单价"
                        />
                    </div>

                    <div
                        class="flex items-center justify-between rounded-lg border p-4"
                    >
                        <div>
                            <div class="text-sm font-medium">开放报名</div>
                            <div class="text-xs text-muted-foreground">
                                关闭后建班下拉不再显示，已有班级照常上课
                            </div>
                        </div>
                        <Switch v-model="form.is_enrollable" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="description">课程简介</Label>
                        <Textarea
                            id="description"
                            v-model="form.description"
                            placeholder="课程内容简介"
                            rows="3"
                        />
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

                    <DialogFooter>
                        <Button variant="outline" @click="showDialog = false">
                            取消
                        </Button>
                        <Button :disabled="form.processing" @click="submit">
                            {{ editing ? '保存修改' : '创建课程' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            v-model:open="showDeleteDialog"
            title="确认删除课程"
            description="课程下已有班级时无法删除；已结课课程只能查看历史。"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="confirmDelete"
        />
    </div>
</template>
