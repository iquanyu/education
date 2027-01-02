<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    LogOut,
    MoreHorizontal,
    Pencil,
    Plus,
    Search,
    Trash2,
    Users,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PhoneLink from '@/components/PhoneLink.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import ResponsiveDialog from '@/components/ResponsiveDialog.vue';
import { Card, CardContent } from '@/components/ui/card';
import {
    HoverCard,
    HoverCardContent,
    HoverCardTrigger,
} from '@/components/ui/hover-card';
import { Separator } from '@/components/ui/separator';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '学员管理', href: '/admin/students' },
        ] satisfies BreadcrumbItem[],
    },
});

interface Student {
    id: number;
    name: string;
    gender: string;
    age: string | null;
    schoolId: number | null;
    schoolName: string | null;
    grade: string | null;
    className: string | null;
    communityId: number | null;
    communityName: string | null;
    parentName: string | null;
    parentRelation: string | null;
    parentRelationValue: string | null;
    parentPhone: string | null;
    source: string;
    remark: string | null;
    birthDate: string | null;
    address: string | null;
    tag: string;
    tagLabel: string;
    lessonBalance: number;
    customTags?: { id: number; name: string }[];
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
    students: Paginated<Student>;
    allTags: { value: number; label: string }[];
    schools: { value: number; label: string }[];
    communities?: { value: number; label: string }[];
    filters: {
        search?: string;
        school_id?: string;
        grade?: string;
        community_id?: string;
        source?: string;
        tag?: string;
    };
    canFinishStudents?: boolean;
}>();

const genderOptions: Record<string, string> = {
    male: '男',
    female: '女',
};

const sourceOptions: Record<string, string> = {
    referral: '转介绍',
    promotion: '地推',
    online: '网络',
    other: '其他',
};

const tagOptions: Record<string, string> = {
    enrolled: '在读',
    finished_not_left: '已结课未离校',
    left: '离校',
    no_enrollment: '未成单',
};

const tagBadgeClass: Record<string, string> = {
    enrolled: 'bg-emerald-100 text-emerald-700',
    finished_not_left: 'bg-amber-100 text-amber-700',
    left: 'bg-muted text-muted-foreground',
    no_enrollment: 'bg-sky-100 text-sky-700',
};

const allGrades = [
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

const search = ref(props.filters.search || '');
const gradeFilter = ref(props.filters.grade || 'all');
const schoolFilter = ref(props.filters.school_id || 'all');
const tagFilter = ref(props.filters.tag || 'all');
const sourceFilter = ref(props.filters.source || 'all');
const showDialog = ref(false);
const editing = ref<Student | null>(null);
const showDeleteDialog = ref(false);
const deleting = ref<Student | null>(null);

const form = useForm({
    name: '',
    gender: 'male',
    birth_date: '',
    school_id: '',
    grade: '',
    class_name: '',
    community_id: '',
    address: '',
    parent_name: '',
    parent_phone: '',
    parent_relation: 'mother',
    source: 'other',
    remark: '',
    tag_ids: [] as number[],
});

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

watch([search, gradeFilter, schoolFilter, tagFilter, sourceFilter], () => {
    if (debounceTimer) clearTimeout(debounceTimer);

    debounceTimer = setTimeout(() => {
        router.get(
            '/admin/students',
            {
                search: search.value,
                grade: gradeFilter.value === 'all' ? '' : gradeFilter.value,
                school_id:
                    schoolFilter.value === 'all' ? '' : schoolFilter.value,
                tag: tagFilter.value === 'all' ? '' : tagFilter.value,
                source: sourceFilter.value === 'all' ? '' : sourceFilter.value,
            },
            { preserveState: true, preserveScroll: true },
        );
    }, 300);
});

const hasFilters = computed(
    () =>
        search.value ||
        gradeFilter.value !== 'all' ||
        schoolFilter.value !== 'all' ||
        tagFilter.value !== 'all' ||
        sourceFilter.value !== 'all',
);

const emptyTitle = computed(() =>
    hasFilters.value ? '没有符合条件的学员' : '暂无学员数据',
);

const openCreate = () => {
    editing.value = null;
    form.reset();
    form.gender = 'male';
    form.parent_relation = 'mother';
    form.source = 'other';
    showDialog.value = true;
};

const openEdit = (student: Student) => {
    editing.value = student;
    form.name = student.name;
    form.gender = student.gender;
    form.birth_date = student.birthDate ?? '';
    form.school_id = student.schoolId ? String(student.schoolId) : '';
    form.grade = student.grade || '';
    form.class_name = student.className || '';
    form.community_id = student.communityId ? String(student.communityId) : '';
    form.address = student.address ?? '';
    form.parent_name = student.parentName || '';
    form.parent_phone = student.parentPhone || '';
    form.parent_relation = student.parentRelationValue || 'mother';
    form.source = student.source;
    form.remark = student.remark ?? '';
    form.tag_ids = (student.customTags ?? []).map((t) => t.id);
    showDialog.value = true;
};

const toggleTag = (id: number) => {
    form.tag_ids = form.tag_ids.includes(id)
        ? form.tag_ids.filter((t) => t !== id)
        : [...form.tag_ids, id];
};

const submit = () => {
    if (editing.value) {
        form.put(`/admin/students/${editing.value.id}`, {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
        });
    } else {
        form.post('/admin/students', {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
        });
    }
};

const confirmDelete = () => {
    if (deleting.value) {
        router.delete(`/admin/students/${deleting.value.id}`);
        deleting.value = null;
    }
};
</script>

<template>
    <Head title="学员管理" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">学员管理</h1>
                <p class="text-sm text-muted-foreground">
                    共 {{ students.total }} 名学员
                </p>
            </div>
            <Button size="sm" @click="openCreate">
                <Plus class="mr-2 h-4 w-4" />
                新增学员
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
                            placeholder="搜索姓名 / 家长 / 手机号 / 班级..."
                            class="w-[240px] pl-9"
                        />
                    </div>
                    <Select v-model="schoolFilter">
                        <SelectTrigger class="w-[150px]">
                            <SelectValue placeholder="学校" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">全部学校</SelectItem>
                            <SelectItem
                                v-for="school in schools"
                                :key="school.value"
                                :value="String(school.value)"
                            >
                                {{ school.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <Select v-model="gradeFilter">
                        <SelectTrigger class="w-[140px]">
                            <SelectValue placeholder="年级" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">全部年级</SelectItem>
                            <SelectItem
                                v-for="grade in allGrades"
                                :key="grade"
                                :value="grade"
                            >
                                {{ grade }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <Select v-model="tagFilter">
                        <SelectTrigger class="w-[150px]">
                            <SelectValue placeholder="标签" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">全部标签</SelectItem>
                            <SelectItem
                                v-for="(label, tag) in tagOptions"
                                :key="tag"
                                :value="tag"
                            >
                                {{ label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <Select v-model="sourceFilter">
                        <SelectTrigger class="w-[130px]">
                            <SelectValue placeholder="来源" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">全部来源</SelectItem>
                            <SelectItem
                                v-for="(label, source) in sourceOptions"
                                :key="source"
                                :value="source"
                            >
                                {{ label }}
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
                                    >学员</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >标签</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >就读学校</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >家长联系</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >课次余额</TableHead
                                >
                                <TableHead class="font-semibold"
                                    >来源</TableHead
                                >
                                <TableHead class="w-[70px]"></TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="students.data.length === 0">
                                <TableCell colspan="7" class="h-32 text-center">
                                    <div
                                        class="flex flex-col items-center gap-2"
                                    >
                                        <Users
                                            class="h-8 w-8 text-muted-foreground/50"
                                        />
                                        <p class="text-muted-foreground">
                                            {{ emptyTitle }}
                                        </p>
                                    </div>
                                </TableCell>
                            </TableRow>
                            <TableRow
                                v-for="student in students.data"
                                :key="student.id"
                            >
                                <TableCell>
                                    <div class="font-medium">
                                        <HoverCard
                                            :open-delay="300"
                                            :close-delay="150"
                                        >
                                            <HoverCardTrigger as-child>
                                                <Link
                                                    :href="`/admin/students/${student.id}`"
                                                    class="hover:underline"
                                                >
                                                    {{ student.name }}
                                                </Link>
                                            </HoverCardTrigger>
                                            <HoverCardContent
                                                class="w-72"
                                                align="start"
                                            >
                                                <div
                                                    class="flex justify-between gap-3"
                                                >
                                                    <div class="min-w-0">
                                                        <p
                                                            class="truncate text-sm font-semibold"
                                                        >
                                                            {{ student.name }}
                                                        </p>
                                                        <p
                                                            class="truncate text-xs text-muted-foreground"
                                                        >
                                                            {{
                                                                student.schoolName ||
                                                                '学校未填'
                                                            }}
                                                            <template
                                                                v-if="
                                                                    student.grade
                                                                "
                                                            >
                                                                ·
                                                                {{
                                                                    student.grade
                                                                }}
                                                                <template
                                                                    v-if="
                                                                        student.className
                                                                    "
                                                                >
                                                                    {{
                                                                        student.className
                                                                    }}班
                                                                </template>
                                                            </template>
                                                        </p>
                                                    </div>
                                                    <Badge
                                                        variant="secondary"
                                                        class="shrink-0"
                                                    >
                                                        {{ student.tagLabel }}
                                                    </Badge>
                                                </div>
                                                <Separator class="my-2.5" />
                                                <!-- 只显示列表没有的信息：
                                                     家长关系/所在小区/备注 -->
                                                <div
                                                    class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5 text-xs"
                                                >
                                                    <span
                                                        class="text-muted-foreground"
                                                        >家长</span
                                                    >
                                                    <span class="font-medium">
                                                        {{
                                                            student.parentName ||
                                                            '—'
                                                        }}<template
                                                            v-if="
                                                                student.parentRelation
                                                            "
                                                        >
                                                            （{{
                                                                student.parentRelation
                                                            }}）</template
                                                        >
                                                    </span>
                                                    <span
                                                        class="text-muted-foreground"
                                                        >所在小区</span
                                                    >
                                                    <span class="font-medium">
                                                        {{
                                                            student.communityName ||
                                                            '—'
                                                        }}
                                                    </span>
                                                    <span
                                                        class="text-muted-foreground"
                                                        >备注</span
                                                    >
                                                    <span class="font-medium">
                                                        {{
                                                            student.remark
                                                                ? student.remark
                                                                      .length >
                                                                  20
                                                                    ? student.remark.slice(
                                                                          0,
                                                                          20,
                                                                      ) + '…'
                                                                    : student.remark
                                                                : '—'
                                                        }}
                                                    </span>
                                                </div>
                                                <p
                                                    class="mt-2 text-xs text-muted-foreground"
                                                >
                                                    点击姓名进入学员详情，查看完整档案
                                                </p>
                                            </HoverCardContent>
                                        </HoverCard>
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{
                                            genderOptions[student.gender] ||
                                            student.gender
                                        }}
                                        <span v-if="student.age">
                                            · {{ student.age }}</span
                                        >
                                        <span v-if="student.grade">
                                            · {{ student.grade }}</span
                                        >
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <span
                                        :class="[
                                            'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
                                            tagBadgeClass[student.tag],
                                        ]"
                                    >
                                        {{ student.tagLabel }}
                                    </span>
                                    <div
                                        v-if="student.customTags?.length"
                                        class="mt-1 flex flex-wrap gap-1"
                                    >
                                        <span
                                            v-for="ctag in student.customTags"
                                            :key="ctag.id"
                                            class="rounded-full bg-primary/10 px-1.5 py-0.5 text-xs text-primary"
                                        >
                                            {{ ctag.name }}
                                        </span>
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <div>
                                        {{ student.schoolName || '-' }}
                                    </div>
                                    <div
                                        v-if="
                                            student.grade || student.className
                                        "
                                        class="text-xs text-muted-foreground"
                                    >
                                        <template v-if="student.grade">{{
                                            student.grade
                                        }}</template>
                                        <template v-if="student.className"
                                            >{{
                                                (student.grade ? ' ' : '') +
                                                student.className
                                            }}班</template
                                        >
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <div>
                                        {{ student.parentName || '-' }}
                                    </div>
                                    <div
                                        v-if="student.parentPhone"
                                        class="text-xs text-muted-foreground"
                                    >
                                        {{ student.parentPhone }}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <span
                                        class="font-medium tabular-nums"
                                        :class="
                                            student.lessonBalance < 0
                                                ? 'text-red-600 dark:text-red-400'
                                                : ''
                                        "
                                        >{{ student.lessonBalance }}</span
                                    >
                                </TableCell>
                                <TableCell>
                                    {{
                                        sourceOptions[student.source] ||
                                        student.source
                                    }}
                                </TableCell>
                                <TableCell>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                title="更多操作"
                                                :aria-label="`操作 ${student.name}`"
                                            >
                                                <MoreHorizontal
                                                    class="h-4 w-4"
                                                />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @click="openEdit(student)"
                                            >
                                                <Pencil class="mr-2 h-4 w-4" />
                                                编辑
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                v-if="
                                                    canFinishStudents &&
                                                    student.tag === 'enrolled'
                                                "
                                                class="cursor-pointer"
                                                @click="
                                                    router.visit(
                                                        `/admin/students/${student.id}/finish`,
                                                    )
                                                "
                                            >
                                                <LogOut class="mr-2 h-4 w-4" />
                                                结课离校
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                class="cursor-pointer text-destructive"
                                                @click="
                                                    deleting = student;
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
            </CardContent>
        </Card>

        <Pagination
            v-if="students.last_page > 1"
            :current-page="students.current_page"
            :last-page="students.last_page"
            :from="students.from"
            :to="students.to"
            :total="students.total"
            :links="students.links"
        />
    </div>

    <ResponsiveDialog
        v-model:open="showDialog"
        :title="editing ? '编辑学员' : '新增学员'"
        content-class="sm:max-w-2xl"
    >
        <form class="space-y-4" @submit.prevent="submit">
            <div class="grid grid-cols-2 gap-4">
                <Field>
                    <FieldLabel for="name">学员姓名</FieldLabel>
                    <Input
                        id="name"
                        v-model="form.name"
                        placeholder="请输入姓名"
                    />
                    <FieldError v-if="form.errors.name">{{
                        form.errors.name
                    }}</FieldError>
                </Field>
                <Field>
                    <FieldLabel>性别</FieldLabel>
                    <Select v-model="form.gender">
                        <SelectTrigger>
                            <SelectValue placeholder="选择性别" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="male">男</SelectItem>
                            <SelectItem value="female">女</SelectItem>
                        </SelectContent>
                    </Select>
                </Field>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <Field>
                    <FieldLabel for="birth_date">出生日期</FieldLabel>
                    <Input
                        id="birth_date"
                        v-model="form.birth_date"
                        type="date"
                    />
                </Field>
                <Field>
                    <FieldLabel>年级</FieldLabel>
                    <Select v-model="form.grade">
                        <SelectTrigger>
                            <SelectValue placeholder="选择年级" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="grade in allGrades"
                                :key="grade"
                                :value="grade"
                            >
                                {{ grade }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </Field>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <Field>
                    <FieldLabel>就读学校</FieldLabel>
                    <Select v-model="form.school_id">
                        <SelectTrigger>
                            <SelectValue placeholder="选择学校" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="school in props.schools"
                                :key="school.value"
                                :value="String(school.value)"
                            >
                                {{ school.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </Field>
                <Field>
                    <FieldLabel>所在小区</FieldLabel>
                    <Select v-model="form.community_id">
                        <SelectTrigger>
                            <SelectValue placeholder="选择小区" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="community in props.communities ?? []"
                                :key="community.value"
                                :value="String(community.value)"
                            >
                                {{ community.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </Field>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <Field>
                    <FieldLabel>来源</FieldLabel>
                    <Select v-model="form.source">
                        <SelectTrigger>
                            <SelectValue placeholder="选择来源" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="(label, value) in sourceOptions"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </Field>
                <Field>
                    <FieldLabel for="class_name">就读班级</FieldLabel>
                    <Input
                        id="class_name"
                        v-model="form.class_name"
                        placeholder="如：3 班"
                    />
                </Field>
            </div>
            <Field v-if="props.allTags.length > 0">
                <FieldLabel>学员标签</FieldLabel>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-for="tag in props.allTags"
                        :key="tag.value"
                        type="button"
                        size="sm"
                        :variant="
                            form.tag_ids.includes(tag.value)
                                ? 'default'
                                : 'outline'
                        "
                        @click="toggleTag(tag.value)"
                    >
                        {{ tag.label }}
                    </Button>
                </div>
            </Field>
            <div class="grid grid-cols-2 gap-4">
                <Field>
                    <FieldLabel for="parent_name">家长姓名</FieldLabel>
                    <Input
                        id="parent_name"
                        v-model="form.parent_name"
                        placeholder="请输入家长姓名"
                    />
                </Field>
                <Field>
                    <FieldLabel for="parent_phone">家长手机号</FieldLabel>
                    <Input
                        id="parent_phone"
                        v-model="form.parent_phone"
                        type="tel"
                        placeholder="用于联系与登录"
                    />
                    <FieldError v-if="form.errors.parent_phone">{{
                        form.errors.parent_phone
                    }}</FieldError>
                </Field>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <Field>
                    <FieldLabel>家长关系</FieldLabel>
                    <Select v-model="form.parent_relation">
                        <SelectTrigger>
                            <SelectValue placeholder="选择关系" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="father">爸爸</SelectItem>
                            <SelectItem value="mother">妈妈</SelectItem>
                            <SelectItem value="other">其他</SelectItem>
                        </SelectContent>
                    </Select>
                </Field>
            </div>
            <Field>
                <FieldLabel for="address">家庭住址</FieldLabel>
                <Input
                    id="address"
                    v-model="form.address"
                    placeholder="请输入家庭住址"
                />
            </Field>
            <Field>
                <FieldLabel for="remark">备注</FieldLabel>
                <Input
                    id="remark"
                    v-model="form.remark"
                    placeholder="请输入备注"
                />
            </Field>
        </form>
        <template #footer>
            <Button variant="outline" @click="showDialog = false">
                取消
            </Button>
            <Button :disabled="form.processing" @click="submit">
                {{ editing ? '保存修改' : '创建学员' }}
            </Button>
        </template>
    </ResponsiveDialog>

    <ConfirmDialog
        v-model:open="showDeleteDialog"
        title="确认删除学员"
        description="确定要删除这名学员吗？有缴费记录的学员将无法删除。"
        confirm-text="删除"
        variant="destructive"
        :icon="Trash2"
        @confirm="confirmDelete"
    />
</template>
