<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Download, Upload } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    defaults: { date_from: string; date_to: string };
    template_headers: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '财务对账', href: '/admin/billing/reconciliations' },
            {
                title: '导入流水',
                href: '/admin/billing/reconciliations/create',
            },
        ] satisfies BreadcrumbItem[],
    },
});

const form = useForm({
    name: '',
    date_from: props.defaults.date_from,
    date_to: props.defaults.date_to,
    file: null as File | null,
});

const onFileChange = (event: Event) => {
    const input = event.target as HTMLInputElement;
    form.file = input.files?.[0] ?? null;
};

const submit = () => {
    form.post('/admin/billing/reconciliations', {
        forceFormData: true,
    });
};
</script>

<template>
    <Head title="导入银行流水" />

    <div class="mx-auto max-w-2xl space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-lg font-semibold">导入银行流水</h1>
                <p class="text-sm text-muted-foreground">
                    支持 csv / xlsx；按流水号优先匹配，其次金额+日期
                </p>
            </div>
            <Button variant="outline" as-child>
                <a href="/admin/billing/reconciliations/template">
                    <Download class="size-4" /> 下载模板
                </a>
            </Button>
        </div>

        <Card>
            <CardContent class="space-y-4 p-4">
                <div class="space-y-1">
                    <Label>批次名称（可选）</Label>
                    <Input
                        v-model="form.name"
                        placeholder="例如：10 月微信对账"
                    />
                    <p v-if="form.errors.name" class="text-xs text-destructive">
                        {{ form.errors.name }}
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1">
                        <Label>对账起始日</Label>
                        <Input type="date" v-model="form.date_from" />
                        <p
                            v-if="form.errors.date_from"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.date_from }}
                        </p>
                    </div>
                    <div class="space-y-1">
                        <Label>对账结束日</Label>
                        <Input type="date" v-model="form.date_to" />
                        <p
                            v-if="form.errors.date_to"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.date_to }}
                        </p>
                    </div>
                </div>

                <div class="space-y-1">
                    <Label>流水文件</Label>
                    <Input
                        type="file"
                        accept=".csv,.txt,.xlsx"
                        @change="onFileChange"
                    />
                    <p class="text-xs text-muted-foreground">
                        表头建议：{{ template_headers.join(' / ') }}
                    </p>
                    <p v-if="form.errors.file" class="text-xs text-destructive">
                        {{ form.errors.file }}
                    </p>
                </div>

                <div class="flex gap-2">
                    <Button
                        :disabled="form.processing || !form.file"
                        @click="submit"
                    >
                        <Upload class="size-4" />
                        导入并自动核对
                    </Button>
                    <Button variant="outline" as-child>
                        <Link href="/admin/billing/reconciliations">取消</Link>
                    </Button>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
