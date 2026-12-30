<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    MapPin,
    MoreHorizontal,
    Pencil,
    Plus,
    Search,
    Trash2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Pagination from '@/components/Pagination.vue';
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
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface Community {
    id: number;
    name: string;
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
    communities: Paginated<Community>;
    filters: { search?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: '小区管理', href: '/admin/communities' },
];

const search = ref(props.filters.search || '');
const showDialog = ref(false);
const editing = ref<Community | null>(null);
const showDeleteDialog = ref(false);
const deleting = ref<Community | null>(null);

const form = useForm({
    name: '',
    address: '',
    remark: '',
});

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

watch(search, () => {
    if (debounceTimer) clearTimeout(debounceTimer);

    debounceTimer = setTimeout(() => {
        router.get(
            '/admin/communities',
            { search: search.value },
            { preserveState: true, preserveScroll: true },
        );
    }, 300);
});

const emptyTitle = computed(() =>
    search.value ? '没有符合条件的社区' : '暂无社区数据',
);

const openCreate = () => {
    editing.value = null;
    form.reset();
    showDialog.value = true;
};

const openEdit = (community: Community) => {
    editing.value = community;
    form.name = community.name;
    form.address = community.address || '';
    form.remark = community.remark || '';
    showDialog.value = true;
};

const submit = () => {
    if (editing.value) {
        form.put(`/admin/communities/${editing.value.id}`, {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
        });
    } else {
        form.post('/admin/communities', {
            onSuccess: () => {
                showDialog.value = false;
                form.reset();
            },
        });
    }
};

const confirmDelete = () => {
    if (deleting.value) {
        router.delete(`/admin/communities/${deleting.value.id}`);
        deleting.value = null;
    }
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="小区管理" />

        <div class="space-y-6 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        小区管理
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        共 {{ communities.total }} 个小区
                    </p>
                </div>
                <Button size="sm" @click="openCreate">
                    <Plus class="mr-2 h-4 w-4" />
                    新增小区
                </Button>
            </div>

            <Card>
                <CardContent class="pt-6">
                    <div class="relative max-w-sm">
                        <MapPin
                            class="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            placeholder="搜索小区名称..."
                            class="pl-9"
                        />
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
                                        >小区名称</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >地址</TableHead
                                    >
                                    <TableHead class="font-semibold"
                                        >备注</TableHead
                                    >
                                    <TableHead class="text-center font-semibold"
                                        >学员数</TableHead
                                    >
                                    <TableHead class="w-[70px]"></TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-if="communities.data.length === 0">
                                    <TableCell
                                        colspan="5"
                                        class="h-32 text-center"
                                    >
                                        <div
                                            class="flex flex-col items-center gap-2"
                                        >
                                            <MapPin
                                                class="h-8 w-8 text-muted-foreground/50"
                                            />
                                            <p class="text-muted-foreground">
                                                {{ emptyTitle }}
                                            </p>
                                        </div>
                                    </TableCell>
                                </TableRow>
                                <TableRow
                                    v-for="community in communities.data"
                                    :key="community.id"
                                >
                                    <TableCell class="font-medium">{{
                                        community.name
                                    }}</TableCell>
                                    <TableCell>{{
                                        community.address || '-'
                                    }}</TableCell>
                                    <TableCell>{{
                                        community.remark || '-'
                                    }}</TableCell>
                                    <TableCell class="text-center">{{
                                        community.studentsCount
                                    }}</TableCell>
                                    <TableCell>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    :aria-label="`操作 ${community.name}`"
                                                >
                                                    <MoreHorizontal
                                                        class="h-4 w-4"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    class="cursor-pointer"
                                                    @click="openEdit(community)"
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
                                                        deleting = community;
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
                v-if="communities.last_page > 1"
                :current-page="communities.current_page"
                :last-page="communities.last_page"
                :from="communities.from"
                :to="communities.to"
                :total="communities.total"
                :links="communities.links"
            />
        </div>

        <Dialog v-model:open="showDialog">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? '编辑小区' : '新增小区'
                    }}</DialogTitle>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submit">
                    <div class="space-y-2">
                        <Label for="name">小区名称</Label>
                        <Input
                            id="name"
                            v-model="form.name"
                            placeholder="请输入小区名称"
                        />
                        <p
                            v-if="form.errors.name"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.name }}
                        </p>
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
                        {{ editing ? '保存修改' : '创建小区' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            v-model:open="showDeleteDialog"
            title="确认删除小区"
            description="确定要删除这个小区吗？若小区下仍有学员将无法删除。"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
