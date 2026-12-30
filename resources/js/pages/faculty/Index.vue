<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    MoreHorizontal,
    Pencil,
    Plus,
    Search,
    Trash2,
    UserCheck,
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
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface Teacher {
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
    teachers: Paginated<Teacher>;
    filters: { search?: string; status?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: '教师管理', href: '/admin/teachers' },
];

const search = ref(props.filters.search || '');
const statusFilter = ref(props.filters.status || 'all');
const showDialog = ref(false);
const editing = ref<Teacher | null>(null);
const showDeleteDialog = ref(false);
const deleting = ref<Teacher | null>(null);

const form = useForm({
    name: '',
    phone: '',
    email: '',
    title: '',
    hourly_rate: '',
    bio: '',
    status: 'active',
    create_login: false,
    login_password: '',
    login_password_confirmation: '',
});

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

watch([search, statusFilter], () => {
    if (debounceTimer) clearTimeout(debounceTimer);

    debounceTimer = setTimeout(() => {
        router.get(
            '/admin/teachers',
            {
                search: search.value,
                status: statusFilter.value === 'all' ? '' : statusFilter.value,
            },
            { preserveState: true, preserveScroll: true },
        );
    }, 300);
});

const emptyTitle = computed(() =>
    search.value || statusFilter.value !== 'all'
        ? '没有符合条件的教师'
        : '暂无教师数据',
);

const openCreate = () => {
    editing.value = null;
    form.reset();
    form.status = 'active';
    showDialog.value = true;
};

const openEdit = (teacher: Teacher) => {
    editing.value = teacher;
    form.name = teacher.name;
    form.phone = teacher.phone || '';
    form.email = teacher.email || '';
    form.title = teacher.title || '';
    form.bio = teacher.bio || '';
    form.status = teacher.status;
    form.create_login = false;
    form.login_password = '';
    form.login_password_confirmation = '';
    showDialog.value = true;
};

const submit = () => {
    const payload = {
        ...form,
        hourly_rate: form.hourly_rate === '' ? null : Number(form.hourly_rate),
    };

    if (editing.value) {
        form.transform(() => payload).put(
            `/admin/teachers/${editing.value!.id}`,
            {
                onSuccess: () => {
                    showDialog.value = false;
                    form.reset();
                },
            },
        );
    } else {
        form.transform(() => payload).post('/admin/teachers', {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
        });
    }
};

const confirmDelete = () => {
    if (deleting.value) {
        router.delete(`/admin/teachers/${deleting.value.id}`);
        deleting.value = null;
    }
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="教师管理" />

        <div class="space-y-6 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        教师管理
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        共 {{ teachers.total }} 名教师
                    </p>
                </div>
                <Button size="sm" @click="openCreate">
                    <Plus class="mr-2 h-4 w-4" />
                    新增教师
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
                                placeholder="搜索姓名 / 手机号..."
                                class="w-[220px] pl-9"
                            />
                        </div>
                        <Select v-model="statusFilter">
                            <SelectTrigger class="w-[130px]">
                                <SelectValue placeholder="状态" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">全部状态</SelectItem>
                                <SelectItem value="active">在职</SelectItem>
                                <SelectItem value="inactive">离职</SelectItem>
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
                                        >姓名</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >手机号</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >职称</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >状态</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >登录账号</TableHead
                                    >
                                    <TableHead class="w-[70px]"></TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-if="teachers.data.length === 0">
                                    <TableCell
                                        colspan="6"
                                        class="h-32 text-center"
                                    >
                                        <div
                                            class="flex flex-col items-center gap-2"
                                        >
                                            <UserCheck
                                                class="h-8 w-8 text-muted-foreground/50"
                                            />
                                            <p class="text-muted-foreground">
                                                {{ emptyTitle }}
                                            </p>
                                        </div>
                                    </TableCell>
                                </TableRow>
                                <TableRow
                                    v-for="teacher in teachers.data"
                                    :key="teacher.id"
                                >
                                    <TableCell class="font-medium">{{
                                        teacher.name
                                    }}</TableCell>
                                    <TableCell>{{
                                        teacher.phone || '-'
                                    }}</TableCell>
                                    <TableCell>{{
                                        teacher.title || '-'
                                    }}</TableCell>
                                    <TableCell>
                                        <Badge
                                            :variant="
                                                teacher.status === 'active'
                                                    ? 'default'
                                                    : 'secondary'
                                            "
                                        >
                                            {{
                                                teacher.status === 'active'
                                                    ? '在职'
                                                    : '离职'
                                            }}
                                        </Badge>
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            v-if="teacher.hasLogin"
                                            variant="outline"
                                        >
                                            已开通
                                        </Badge>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                            >未开通</span
                                        >
                                    </TableCell>
                                    <TableCell>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    :aria-label="`操作 ${teacher.name}`"
                                                >
                                                    <MoreHorizontal
                                                        class="h-4 w-4"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    class="cursor-pointer"
                                                    @click="openEdit(teacher)"
                                                >
                                                    <Pencil
                                                        class="mr-2 h-4 w-4"
                                                    />
                                                    编辑
                                                </DropdownMenuItem>
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem
                                                    class="cursor-pointer text-destructive"
                                                    @click="
                                                        deleting = teacher;
                                                        showDeleteDialog = true;
                                                    "
                                                >
                                                    <Trash2
                                                        class="mr-2 h-4 w-4"
                                                    />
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
                v-if="teachers.last_page > 1"
                :current-page="teachers.current_page"
                :last-page="teachers.last_page"
                :from="teachers.from"
                :to="teachers.to"
                :total="teachers.total"
                :links="teachers.links"
            />
        </div>

        <Dialog v-model:open="showDialog">
            <DialogContent class="max-h-[85vh] sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? '编辑教师' : '新增教师'
                    }}</DialogTitle>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submit">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-2">
                            <Label for="name">姓名</Label>
                            <Input
                                id="name"
                                v-model="form.name"
                                placeholder="请输入姓名"
                            />
                            <p
                                v-if="form.errors.name"
                                class="text-xs text-destructive"
                            >
                                {{ form.errors.name }}
                            </p>
                        </div>
                        <div class="space-y-2">
                            <Label>状态</Label>
                            <Select v-model="form.status">
                                <SelectTrigger>
                                    <SelectValue placeholder="选择状态" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="active">在职</SelectItem>
                                    <SelectItem value="inactive"
                                        >离职</SelectItem
                                    >
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-2">
                            <Label for="phone">手机号</Label>
                            <Input
                                id="phone"
                                v-model="form.phone"
                                type="tel"
                                placeholder="请输入手机号"
                            />
                            <p
                                v-if="form.errors.phone"
                                class="text-xs text-destructive"
                            >
                                {{ form.errors.phone }}
                            </p>
                        </div>
                        <div class="space-y-2">
                            <Label for="title">职称</Label>
                            <Input
                                id="title"
                                v-model="form.title"
                                placeholder="如：钢琴教师"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-2">
                            <Label for="email">邮箱</Label>
                            <Input
                                id="email"
                                v-model="form.email"
                                type="email"
                                placeholder="可选"
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="hourly_rate">课时费（元）</Label>
                            <Input
                                id="hourly_rate"
                                v-model="form.hourly_rate"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="如：200"
                            />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="bio">简介</Label>
                        <Input
                            id="bio"
                            v-model="form.bio"
                            placeholder="教学经历、擅长方向等"
                        />
                    </div>

                    <div
                        v-if="!editing?.hasLogin"
                        class="space-y-4 rounded-lg border p-4"
                    >
                        <div class="flex items-center justify-between">
                            <div>
                                <div class="text-sm font-medium">
                                    开通登录账号
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    教师可用手机号登录系统查看课表
                                </div>
                            </div>
                            <Switch v-model="form.create_login" />
                        </div>
                        <div v-if="form.create_login" class="space-y-2">
                            <Label for="login_password">初始密码</Label>
                            <Input
                                id="login_password"
                                v-model="form.login_password"
                                type="password"
                                placeholder="默认 password"
                            />
                            <p
                                v-if="form.errors.login_password"
                                class="text-xs text-destructive"
                            >
                                {{ form.errors.login_password }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="editing?.hasLogin"
                        class="space-y-2 rounded-lg border p-4"
                    >
                        <div class="text-sm font-medium">重置登录密码</div>
                        <Input
                            v-model="form.login_password"
                            type="password"
                            placeholder="留空则不修改"
                        />
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="outline" @click="showDialog = false">
                        取消
                    </Button>
                    <Button :disabled="form.processing" @click="submit">
                        {{ editing ? '保存修改' : '创建教师' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            v-model:open="showDeleteDialog"
            title="确认删除教师"
            description="确定要删除这名教师吗？名下有班级的教师将无法删除。"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
