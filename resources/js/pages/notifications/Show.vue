<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ExternalLink } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import type { BreadcrumbItem } from '@/types';

interface NotificationDetail {
    id: number;
    type: string;
    title: string;
    content: string;
    is_read: boolean;
    read_at: string | null;
    link: string | null;
    created_at: string;
}

defineProps<{
    notification: NotificationDetail;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '通知中心', href: '/admin/notifications' },
            { title: '通知详情', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const typeLabel: Record<string, string> = {
    system: '系统通知',
    payment: '缴费提醒',
    class: '上课提醒',
    attendance: '考勤通知',
};
</script>

<template>
    <Head :title="notification.title" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ notification.title }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ typeLabel[notification.type] ?? notification.type }} ·
                    {{ notification.created_at }}
                    <span v-if="notification.is_read && notification.read_at">
                        · 已读于 {{ notification.read_at }}
                    </span>
                </p>
            </div>
            <Link href="/admin/notifications">
                <Button variant="outline" size="sm">
                    <ArrowLeft class="mr-2 h-4 w-4" />
                    返回通知中心
                </Button>
            </Link>
        </div>

        <Card>
            <CardContent class="p-6">
                <p class="leading-relaxed whitespace-pre-line">
                    {{ notification.content }}
                </p>
                <div v-if="notification.link" class="mt-6 border-t pt-4">
                    <Link :href="notification.link">
                        <Button variant="outline" size="sm">
                            <ExternalLink class="mr-2 h-4 w-4" />
                            打开相关页面
                        </Button>
                    </Link>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
