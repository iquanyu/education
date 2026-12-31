<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Bell, CheckCheck, Plus, Trash2 } from '@lucide/vue';
import { computed, reactive } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import type { BreadcrumbItem, PickerOption } from '@/types';

interface NotificationEntry {
    id: number;
    type: string;
    title: string;
    content: string;
    is_read: boolean;
    read_at: string | null;
    link: string | null;
    created_at: string;
}

interface PaginatedNotifications {
    data: NotificationEntry[];
    current_page: number;
    last_page: number;
    total: number;
}

const props = defineProps<{
    notifications: PaginatedNotifications;
    stats: { total: number; unread: number; today: number };
    filters: { type?: string; is_read?: string; search?: string };
    types: PickerOption[];
}>();

const page = usePage();
const role = computed(
    () => (page.props.auth.user?.role as string | undefined) ?? '',
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '通知中心', href: '/admin/notifications' },
        ] satisfies BreadcrumbItem[],
    },
});

const typeLabel: Record<string, string> = {
    system: '系统通知',
    payment: '缴费提醒',
    class: '上课提醒',
    attendance: '考勤通知',
};

const typeBadgeClass: Record<string, string> = {
    system: 'bg-blue-100 text-blue-700',
    payment: 'bg-emerald-100 text-emerald-700',
    class: 'bg-violet-100 text-violet-700',
    attendance: 'bg-amber-100 text-amber-700',
};

const filterState = reactive({
    search: props.filters.search ?? '',
    type: props.filters.type ?? 'all',
    is_read: props.filters.is_read ?? 'all',
});

const applyFilter = (page = 1) => {
    router.get(
        '/admin/notifications',
        {
            search: filterState.search || undefined,
            type: filterState.type !== 'all' ? filterState.type : undefined,
            is_read:
                filterState.is_read !== 'all' ? filterState.is_read : undefined,
            page,
        },
        { preserveState: true },
    );
};

const markAllAsRead = () => {
    router.post('/admin/notifications/read-all');
};

const markAsRead = (id: number) => {
    router.post(`/admin/notifications/${id}/read`);
};

const remove = (id: number) => {
    router.delete(`/admin/notifications/${id}`);
};
</script>

<template>
    <Head title="通知中心" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">通知中心</h1>
                <p class="text-sm text-muted-foreground">
                    共 {{ stats.total }} 条 · 未读 {{ stats.unread }} · 今日
                    {{ stats.today }}
                </p>
            </div>
            <div class="flex gap-2">
                <Button
                    v-if="stats.unread > 0"
                    variant="outline"
                    size="sm"
                    @click="markAllAsRead()"
                >
                    <CheckCheck class="mr-2 h-4 w-4" />
                    全部已读
                </Button>
                <Link
                    v-if="role === 'admin' || role === 'staff'"
                    href="/admin/notifications/create"
                >
                    <Button size="sm">
                        <Plus class="mr-2 h-4 w-4" />
                        发送通知
                    </Button>
                </Link>
            </div>
        </div>

        <Card>
            <CardContent class="p-4">
                <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                    <div class="space-y-1">
                        <Label>关键字</Label>
                        <Input
                            v-model="filterState.search"
                            placeholder="标题或正文"
                            @keyup.enter="applyFilter()"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label>类型</Label>
                        <Select
                            :model-value="filterState.type"
                            @update:model-value="
                                (value) => {
                                    filterState.type = String(value ?? 'all');
                                    applyFilter();
                                }
                            "
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="全部" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">全部</SelectItem>
                                <SelectItem
                                    v-for="option in types"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-1">
                        <Label>已读状态</Label>
                        <Select
                            :model-value="filterState.is_read"
                            @update:model-value="
                                (value) => {
                                    filterState.is_read = String(
                                        value ?? 'all',
                                    );
                                    applyFilter();
                                }
                            "
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="全部" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">全部</SelectItem>
                                <SelectItem value="false">未读</SelectItem>
                                <SelectItem value="true">已读</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>标题</TableHead>
                            <TableHead>类型</TableHead>
                            <TableHead>内容</TableHead>
                            <TableHead>状态</TableHead>
                            <TableHead>时间</TableHead>
                            <TableHead class="text-right">操作</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="notifications.data.length === 0">
                            <TableCell
                                :colspan="6"
                                class="h-24 text-center text-muted-foreground"
                            >
                                <div
                                    class="flex flex-col items-center gap-2 py-4"
                                >
                                    <Bell class="h-8 w-8 opacity-30" />
                                    暂无通知
                                </div>
                            </TableCell>
                        </TableRow>
                        <TableRow
                            v-for="notification in notifications.data"
                            :key="notification.id"
                            :class="notification.is_read ? '' : 'bg-muted/40'"
                        >
                            <TableCell class="max-w-48">
                                <Link
                                    :href="`/admin/notifications/${notification.id}`"
                                    class="font-medium hover:underline"
                                >
                                    {{ notification.title }}
                                </Link>
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded px-1.5 py-0.5 text-xs"
                                    :class="typeBadgeClass[notification.type]"
                                >
                                    {{ typeLabel[notification.type] }}
                                </span>
                            </TableCell>
                            <TableCell
                                class="max-w-72 truncate text-muted-foreground"
                            >
                                {{ notification.content.split('\n')[0] }}
                            </TableCell>
                            <TableCell>
                                <span
                                    v-if="!notification.is_read"
                                    class="rounded bg-red-100 px-1.5 py-0.5 text-xs text-red-700"
                                >
                                    未读
                                </span>
                                <span
                                    v-else
                                    class="rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-500"
                                >
                                    已读
                                </span>
                            </TableCell>
                            <TableCell
                                class="text-muted-foreground tabular-nums"
                            >
                                {{ notification.created_at }}
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-1">
                                    <Button
                                        v-if="!notification.is_read"
                                        variant="ghost"
                                        size="sm"
                                        @click="markAsRead(notification.id)"
                                    >
                                        标记已读
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="h-8 w-8 text-muted-foreground hover:text-red-600"
                                        title="移除通知"
                                        @click="remove(notification.id)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <div
            v-if="notifications.last_page > 1"
            class="flex items-center justify-between text-sm text-muted-foreground"
        >
            <span>
                共 {{ notifications.total }} 条 · 第
                {{ notifications.current_page }} /
                {{ notifications.last_page }} 页
            </span>
            <div class="flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="notifications.current_page <= 1"
                    @click="applyFilter(notifications.current_page - 1)"
                >
                    上一页
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="
                        notifications.current_page >= notifications.last_page
                    "
                    @click="applyFilter(notifications.current_page + 1)"
                >
                    下一页
                </Button>
            </div>
        </div>
    </div>
</template>
