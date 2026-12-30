<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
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
import { Textarea } from '@/components/ui/textarea';
import type { BreadcrumbItem, PickerOption } from '@/types';

defineProps<{
    users: { id: number; name: string }[];
    types: PickerOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '通知中心', href: '/admin/notifications' },
            { title: '发送通知', href: '/admin/notifications/create' },
        ] satisfies BreadcrumbItem[],
    },
});

const form = useForm({
    user_id: '',
    type: '',
    title: '',
    content: '',
    link: '',
});

const submit = () => {
    form.post('/admin/notifications');
};
</script>

<template>
    <Head title="发送通知" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">发送通知</h1>
                <p class="text-sm text-muted-foreground">
                    向后台账号发送站内通知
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
            <CardContent class="max-w-2xl space-y-4 p-6">
                <div class="space-y-2">
                    <Label>接收人</Label>
                    <Select
                        :model-value="form.user_id"
                        @update:model-value="
                            (value) => {
                                form.user_id = String(value ?? '');
                            }
                        "
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="选择接收人" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="user in users"
                                :key="user.id"
                                :value="String(user.id)"
                            >
                                {{ user.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p v-if="form.errors.user_id" class="text-sm text-red-600">
                        {{ form.errors.user_id }}
                    </p>
                </div>

                <div class="space-y-2">
                    <Label>通知类型</Label>
                    <Select
                        :model-value="form.type"
                        @update:model-value="
                            (value) => {
                                form.type = String(value ?? '');
                            }
                        "
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="选择类型" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in types"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p v-if="form.errors.type" class="text-sm text-red-600">
                        {{ form.errors.type }}
                    </p>
                </div>

                <div class="space-y-2">
                    <Label>标题</Label>
                    <Input
                        v-model="form.title"
                        placeholder="通知标题"
                        maxlength="100"
                    />
                    <p v-if="form.errors.title" class="text-sm text-red-600">
                        {{ form.errors.title }}
                    </p>
                </div>

                <div class="space-y-2">
                    <Label>正文</Label>
                    <Textarea
                        v-model="form.content"
                        placeholder="通知正文"
                        rows="5"
                        maxlength="2000"
                    />
                    <p v-if="form.errors.content" class="text-sm text-red-600">
                        {{ form.errors.content }}
                    </p>
                </div>

                <div class="space-y-2">
                    <Label>相关链接（可选）</Label>
                    <Input
                        v-model="form.link"
                        placeholder="/admin/classes/1"
                        maxlength="255"
                    />
                    <p v-if="form.errors.link" class="text-sm text-red-600">
                        {{ form.errors.link }}
                    </p>
                </div>

                <div class="flex justify-end gap-2">
                    <Link href="/admin/notifications">
                        <Button variant="outline" type="button">取消</Button>
                    </Link>
                    <Button :disabled="form.processing" @click="submit()">
                        发送
                    </Button>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
