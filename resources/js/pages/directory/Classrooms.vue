<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    DoorOpen,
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

interface Classroom {
    id: number;
    name: string;
    building: string | null;
    floor: number | null;
    capacity: number;
    facilities: string[] | null;
    remark: string | null;
    status: string;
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
    classrooms: Paginated<Classroom>;
    filters: { search?: string; status?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: '教室管理', href: '/admin/classrooms' },
];

const statusOptions: Record<string, string> = {
    available: '空闲',
    in_use: '使用中',
    maintenance: '维护中',
};

const statusVariant: Record<string, 'default' | 'secondary' | 'destructive'> = {
    available: 'default',
    in_use: 'secondary',
    maintenance: 'destructive',
};

const search = ref(props.filters.search || '');
const statusFilter = ref(props.filters.status || 'all');
const showDialog = ref(false);
const editing = ref<Classroom | null>(null);
const showDeleteDialog = ref(false);
const deleting = ref<Classroom | null>(null);

const form = useForm({
    name: '',
    building: '',
    floor: '',
    capacity: '',
    facilities: [] as string[],
    remark: '',
    status: 'available',
});

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

watch([search, statusFilter], () => {
    if (debounceTimer) clearTimeout(debounceTimer);

    debounceTimer = setTimeout(() => {
        router.get(
            '/admin/classrooms',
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
        ? '没有符合条件的教室'
        : '暂无教室数据',
);

const openCreate = () => {
    editing.value = null;
    form.reset();
    form.status = 'available';
    showDialog.value = true;
};

const openEdit = (classroom: Classroom) => {
    editing.value = classroom;
    form.name = classroom.name;
    form.building = classroom.building || '';
    form.floor = classroom.floor ? String(classroom.floor) : '';
    form.capacity = String(classroom.capacity ?? 0);
    form.facilities = classroom.facilities || [];
    form.remark = classroom.remark || '';
    form.status = classroom.status;
    showDialog.value = true;
};

const submit = () => {
    const payload = {
        ...form,
        floor: form.floor === '' ? null : Number(form.floor),
        capacity: form.capacity === '' ? 0 : Number(form.capacity),
    };

    if (editing.value) {
        form.transform(() => payload).put(
            `/admin/classrooms/${editing.value!.id}`,
            {
                onSuccess: () => {
                    showDialog.value = false;
                    form.reset();
                },
            },
        );
    } else {
        form.transform(() => payload).post('/admin/classrooms', {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
        });
    }
};

const confirmDelete = () => {
    if (deleting.value) {
        router.delete(`/admin/classrooms/${deleting.value.id}`);
        deleting.value = null;
    }
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="教室管理" />

        <div class="space-y-6 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        教室管理
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        共 {{ classrooms.total }} 间教室
                    </p>
                </div>
                <Button size="sm" @click="openCreate">
                    <Plus class="mr-2 h-4 w-4" />
                    新增教室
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
                                placeholder="搜索教室名称..."
                                class="w-[220px] pl-9"
                            />
                        </div>
                        <Select v-model="statusFilter">
                            <SelectTrigger class="w-[140px]">
                                <SelectValue placeholder="教室状态" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">全部状态</SelectItem>
                                <SelectItem
                                    v-for="(label, value) in statusOptions"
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
                                        >教室名称</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >楼栋 / 楼层</TableHead
                                    >
                                    <TableHead class="text-center font-semibold"
                                        >容纳人数</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >设施</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >状态</TableHead
                                    >
                                    <TableHead class="w-[70px]"></TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-if="classrooms.data.length === 0">
                                    <TableCell
                                        colspan="6"
                                        class="h-32 text-center"
                                    >
                                        <div
                                            class="flex flex-col items-center gap-2"
                                        >
                                            <DoorOpen
                                                class="h-8 w-8 text-muted-foreground/50"
                                            />
                                            <p class="text-muted-foreground">
                                                {{ emptyTitle }}
                                            </p>
                                        </div>
                                    </TableCell>
                                </TableRow>
                                <TableRow
                                    v-for="classroom in classrooms.data"
                                    :key="classroom.id"
                                >
                                    <TableCell class="font-medium">{{
                                        classroom.name
                                    }}</TableCell>
                                    <TableCell>
                                        {{
                                            classroom.building
                                                ? `${classroom.building}${classroom.floor ? ' / ' + classroom.floor + '层' : ''}`
                                                : '-'
                                        }}
                                    </TableCell>
                                    <TableCell class="text-center">{{
                                        classroom.capacity
                                    }}</TableCell>
                                    <TableCell>
                                        <div
                                            v-if="classroom.facilities?.length"
                                            class="flex flex-wrap gap-1"
                                        >
                                            <Badge
                                                v-for="facility in classroom.facilities"
                                                :key="facility"
                                                variant="outline"
                                                class="font-normal"
                                            >
                                                {{ facility }}
                                            </Badge>
                                        </div>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                            >-</span
                                        >
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            :variant="
                                                statusVariant[
                                                    classroom.status
                                                ] ?? 'secondary'
                                            "
                                        >
                                            {{
                                                statusOptions[
                                                    classroom.status
                                                ] || classroom.status
                                            }}
                                        </Badge>
                                    </TableCell>
                                    <TableCell>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    :aria-label="`操作 ${classroom.name}`"
                                                >
                                                    <MoreHorizontal
                                                        class="h-4 w-4"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    class="cursor-pointer"
                                                    @click="openEdit(classroom)"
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
                                                        deleting = classroom;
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
                v-if="classrooms.last_page > 1"
                :current-page="classrooms.current_page"
                :last-page="classrooms.last_page"
                :from="classrooms.from"
                :to="classrooms.to"
                :total="classrooms.total"
                :links="classrooms.links"
            />
        </div>

        <Dialog v-model:open="showDialog">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? '编辑教室' : '新增教室'
                    }}</DialogTitle>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submit">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-2">
                            <Label for="name">教室名称</Label>
                            <Input
                                id="name"
                                v-model="form.name"
                                placeholder="如：201 教室"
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
                                    <SelectItem
                                        v-for="(label, value) in statusOptions"
                                        :key="value"
                                        :value="value"
                                    >
                                        {{ label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div class="space-y-2">
                            <Label for="building">楼栋</Label>
                            <Input
                                id="building"
                                v-model="form.building"
                                placeholder="如：A 栋"
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="floor">楼层</Label>
                            <Input
                                id="floor"
                                v-model="form.floor"
                                type="number"
                                min="1"
                                placeholder="如：2"
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="capacity">容纳人数</Label>
                            <Input
                                id="capacity"
                                v-model="form.capacity"
                                type="number"
                                min="0"
                                placeholder="如：20"
                            />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label>设施设备</Label>
                        <div class="flex flex-wrap gap-3">
                            <label
                                v-for="facility in [
                                    '投影',
                                    '白板',
                                    '空调',
                                    '钢琴',
                                    '镜面',
                                    '音响',
                                ]"
                                :key="facility"
                                class="flex cursor-pointer items-center gap-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    :value="facility"
                                    v-model="form.facilities"
                                    class="rounded border-border"
                                />
                                {{ facility }}
                            </label>
                        </div>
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
                        {{ editing ? '保存修改' : '创建教室' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            v-model:open="showDeleteDialog"
            title="确认删除教室"
            description="确定要删除这间教室吗？若教室下仍有班级将无法删除。"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
