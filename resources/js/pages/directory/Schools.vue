<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Building2,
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
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface School {
    id: number;
    name: string;
    type: string;
    district: string | null;
    address: string | null;
    remark: string | null;
    studentsCount: number;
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
    schools: Paginated<School>;
    filters: { search?: string; type?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: '学校管理', href: '/admin/schools' },
];

const typeOptions: Record<string, string> = {
    kindergarten: '幼儿园',
    primary: '小学',
    middle: '初中',
    high: '高中',
};

const search = ref(props.filters.search || '');
const typeFilter = ref(props.filters.type || 'all');
const showDialog = ref(false);
const editingSchool = ref<School | null>(null);
const showDeleteDialog = ref(false);
const schoolToDelete = ref<School | null>(null);

const form = useForm({
    name: '',
    district: '',
    address: '',
    type: 'primary',
    remark: '',
});

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

watch([search, typeFilter], () => {
    if (debounceTimer) clearTimeout(debounceTimer);

    debounceTimer = setTimeout(() => {
        router.get(
            '/admin/schools',
            {
                search: search.value,
                type: typeFilter.value === 'all' ? '' : typeFilter.value,
            },
            { preserveState: true, preserveScroll: true },
        );
    }, 300);
});

const hasActiveFilters = computed(
    () => search.value !== '' || typeFilter.value !== 'all',
);

const emptyTitle = computed(() =>
    hasActiveFilters.value ? '没有符合条件的学校' : '暂无学校数据',
);

const openCreateDialog = () => {
    editingSchool.value = null;
    form.reset();
    form.type = 'primary';
    showDialog.value = true;
};

const openEditDialog = (school: School) => {
    editingSchool.value = school;
    form.name = school.name;
    form.district = school.district || '';
    form.address = school.address || '';
    form.type = school.type;
    form.remark = school.remark || '';
    showDialog.value = true;
};

const submit = () => {
    if (editingSchool.value) {
        form.put(`/admin/schools/${editingSchool.value.id}`, {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
        });
    } else {
        form.post('/admin/schools', {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
        });
    }
};

const confirmDelete = () => {
    if (schoolToDelete.value) {
        router.delete(`/admin/schools/${schoolToDelete.value.id}`);
        schoolToDelete.value = null;
    }
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="学校管理" />

        <div class="space-y-6 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        学校管理
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        共 {{ schools.total }} 所学校
                    </p>
                </div>
                <Button size="sm" @click="openCreateDialog">
                    <Plus class="mr-2 h-4 w-4" />
                    新增学校
                </Button>
            </div>

            <Card>
                <CardHeader class="pb-4">
                    <CardTitle class="text-base">筛选条件</CardTitle>
                </CardHeader>
                <CardContent>
                    <div class="flex flex-wrap gap-4">
                        <div class="relative">
                            <Search
                                class="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="search"
                                placeholder="搜索学校名称 / 区域..."
                                class="w-[220px] pl-9"
                            />
                        </div>
                        <Select v-model="typeFilter">
                            <SelectTrigger class="w-[150px]">
                                <SelectValue placeholder="学校类型" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">全部类型</SelectItem>
                                <SelectItem
                                    v-for="(label, value) in typeOptions"
                                    :key="value"
                                    :value="value"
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
                                        >学校名称</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >类型</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >区域</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >地址</TableHead
                                    >
                                    <TableHead class="text-center font-semibold"
                                        >学员数</TableHead
                                    >
                                    <TableHead class="w-[70px]"></TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-if="schools.data.length === 0">
                                    <TableCell
                                        colspan="6"
                                        class="h-32 text-center"
                                    >
                                        <div
                                            class="flex flex-col items-center gap-2"
                                        >
                                            <Building2
                                                class="h-8 w-8 text-muted-foreground/50"
                                            />
                                            <p class="text-muted-foreground">
                                                {{ emptyTitle }}
                                            </p>
                                        </div>
                                    </TableCell>
                                </TableRow>
                                <TableRow
                                    v-for="school in schools.data"
                                    :key="school.id"
                                    class="group"
                                >
                                    <TableCell class="font-medium">{{
                                        school.name
                                    }}</TableCell>
                                    <TableCell>
                                        <Badge variant="secondary">{{
                                            typeOptions[school.type] ||
                                            school.type
                                        }}</Badge>
                                    </TableCell>
                                    <TableCell>{{
                                        school.district || '-'
                                    }}</TableCell>
                                    <TableCell>{{
                                        school.address || '-'
                                    }}</TableCell>
                                    <TableCell class="text-center">{{
                                        school.studentsCount
                                    }}</TableCell>
                                    <TableCell>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    :aria-label="`操作 ${school.name}`"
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
                                                        openEditDialog(school)
                                                    "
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
                                                        schoolToDelete = school;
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
                v-if="schools.last_page > 1"
                :current-page="schools.current_page"
                :last-page="schools.last_page"
                :from="schools.from"
                :to="schools.to"
                :total="schools.total"
                :links="schools.links"
            />
        </div>

        <Dialog v-model:open="showDialog">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{
                        editingSchool ? '编辑学校' : '新增学校'
                    }}</DialogTitle>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submit">
                    <div class="space-y-2">
                        <Label for="name">学校名称</Label>
                        <Input
                            id="name"
                            v-model="form.name"
                            placeholder="请输入学校名称"
                        />
                        <p
                            v-if="form.errors.name"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.name }}
                        </p>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-2">
                            <Label>学校类型</Label>
                            <Select v-model="form.type">
                                <SelectTrigger>
                                    <SelectValue placeholder="选择类型" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="(label, value) in typeOptions"
                                        :key="value"
                                        :value="value"
                                    >
                                        {{ label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <p
                                v-if="form.errors.type"
                                class="text-xs text-destructive"
                            >
                                {{ form.errors.type }}
                            </p>
                        </div>
                        <div class="space-y-2">
                            <Label for="district">区域</Label>
                            <Input
                                id="district"
                                v-model="form.district"
                                placeholder="请输入区域"
                            />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="address">地址</Label>
                        <Input
                            id="address"
                            v-model="form.address"
                            placeholder="请输入地址"
                        />
                    </div>
                    <div class="space-y-2">
                        <Label for="remark">备注</Label>
                        <Input
                            id="remark"
                            v-model="form.remark"
                            placeholder="请输入备注"
                        />
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="outline" @click="showDialog = false">
                        取消
                    </Button>
                    <Button :disabled="form.processing" @click="submit">
                        {{ editingSchool ? '保存修改' : '创建学校' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            v-model:open="showDeleteDialog"
            title="确认删除学校"
            description="确定要删除这所学校吗？若学校下仍有学员将无法删除。"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
