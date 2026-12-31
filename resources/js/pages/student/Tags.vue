<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { MoreHorizontal, Pencil, Plus, Tags, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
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
import type { BreadcrumbItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '学员标签', href: '/admin/student-tags' },
        ] satisfies BreadcrumbItem[],
    },
});

interface TagRow {
    id: number;
    name: string;
    students_count: number;
}

const props = defineProps<{
    tags: TagRow[];
}>();

const showDialog = ref(false);
const editing = ref<TagRow | null>(null);
const showDeleteDialog = ref(false);
const deleting = ref<TagRow | null>(null);

const form = useForm({
    name: '',
});

const openCreate = () => {
    editing.value = null;
    form.reset();
    showDialog.value = true;
};

const openEdit = (tag: TagRow) => {
    editing.value = tag;
    form.name = tag.name;
    showDialog.value = true;
};

const submit = () => {
    if (editing.value) {
        form.put(`/admin/student-tags/${editing.value.id}`, {
            onSuccess: () => {
                showDialog.value = false;
            },
        });
    } else {
        form.post('/admin/student-tags', {
            onSuccess: () => {
                showDialog.value = false;
            },
        });
    }
};

const confirmDelete = (tag: TagRow) => {
    deleting.value = tag;
    showDeleteDialog.value = true;
};

const destroy = () => {
    if (!deleting.value) return;
    router.delete(`/admin/student-tags/${deleting.value.id}`, {
        onSuccess: () => {
            showDeleteDialog.value = false;
            deleting.value = null;
        },
    });
};
</script>

<template>
    <Head title="学员标签" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1
                class="flex items-center gap-2 text-2xl font-semibold tracking-tight"
            >
                <Tags class="size-6 text-primary" />
                学员标签
            </h1>
            <Button @click="openCreate">
                <Plus class="mr-2 h-4 w-4" />
                新增标签
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base"
                    >标签列表（{{ props.tags.length }}）</CardTitle
                >
                <p class="text-xs text-muted-foreground">
                    学员档案上的运营分组标签（与在读/离校等系统状态标签并存），在学员编辑中勾选打标。
                </p>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow class="bg-muted/50 hover:bg-muted/50">
                            <TableHead class="font-semibold"
                                >标签名称</TableHead
                            >
                            <TableHead class="font-semibold">学员数</TableHead>
                            <TableHead class="w-[70px]"></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="props.tags.length === 0">
                            <TableCell
                                colspan="3"
                                class="h-24 text-center text-muted-foreground"
                            >
                                暂无标签
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="tag in props.tags" :key="tag.id">
                            <TableCell class="font-medium">{{
                                tag.name
                            }}</TableCell>
                            <TableCell class="tabular-nums">{{
                                tag.students_count
                            }}</TableCell>
                            <TableCell>
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title="更多操作"
                                            :aria-label="`操作 ${tag.name}`"
                                        >
                                            <MoreHorizontal class="h-4 w-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            @click="openEdit(tag)"
                                        >
                                            <Pencil class="mr-2 h-4 w-4" />
                                            编辑
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            class="text-destructive"
                                            @click="confirmDelete(tag)"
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
            </CardContent>
        </Card>

        <Dialog :open="showDialog" @update:open="showDialog = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? '编辑标签' : '新增标签'
                    }}</DialogTitle>
                </DialogHeader>
                <div class="space-y-4">
                    <div class="space-y-2">
                        <Label>标签名称</Label>
                        <Input
                            v-model="form.name"
                            placeholder="如：VIP学员"
                            maxlength="32"
                        />
                        <p v-if="form.errors.name" class="text-xs text-red-600">
                            {{ form.errors.name }}
                        </p>
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="showDialog = false">
                        取消
                    </Button>
                    <Button
                        :disabled="form.processing || !form.name.trim()"
                        @click="submit"
                    >
                        保存
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            :open="showDeleteDialog"
            title="删除标签"
            :description="`确定删除「${deleting?.name}」？已打标学员的该标签将一并移除。`"
            @confirm="destroy"
            @update:open="showDeleteDialog = $event"
        />
    </div>
</template>
