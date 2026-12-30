<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { BreadcrumbItem } from '@/types';

interface SettingField {
    key: string;
    group: string;
    group_label: string;
    label: string;
    description: string;
    type: string;
    min: number;
    max: number;
    value: number;
    default: number;
    is_overridden: boolean;
}

interface SettingGroup {
    group: string;
    group_label: string;
    fields: SettingField[];
}

const props = defineProps<{
    groups: SettingGroup[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '参数中心', href: '/admin/system-settings' },
        ] satisfies BreadcrumbItem[],
    },
});

const form = useForm({
    settings: Object.fromEntries(
        props.groups.flatMap((group) =>
            group.fields.map((field) => [field.key, field.value]),
        ),
    ) as Record<string, number>,
});

const allFields = computed(() => props.groups.flatMap((group) => group.fields));

const submit = () => {
    form.put('/admin/system-settings');
};
</script>

<template>
    <Head title="参数中心" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">参数中心</h1>
                <p class="text-sm text-muted-foreground">
                    业务参数即时生效，无需重启；恢复默认请清空后保存
                </p>
            </div>
            <Button size="sm" :disabled="form.processing" @click="submit()">
                保存全部
            </Button>
        </div>

        <div
            v-if="Object.keys(form.errors).length > 0"
            class="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-700"
        >
            <p v-for="(message, key) in form.errors" :key="key">
                {{ message }}
            </p>
        </div>

        <Card v-for="group in groups" :key="group.group">
            <CardHeader>
                <CardTitle class="text-base">{{ group.group_label }}</CardTitle>
            </CardHeader>
            <CardContent class="space-y-4">
                <div
                    v-for="field in group.fields"
                    :key="field.key"
                    class="grid grid-cols-1 items-start gap-3 md:grid-cols-3"
                >
                    <div class="space-y-1">
                        <Label>
                            {{ field.label }}
                            <span
                                v-if="field.is_overridden"
                                class="ml-1 rounded bg-amber-100 px-1 text-xs text-amber-700"
                            >
                                已覆盖
                            </span>
                        </Label>
                        <p class="text-xs text-muted-foreground">
                            {{ field.description }}（默认
                            {{ field.default }}，范围 {{ field.min }}–{{
                                field.max
                            }}）
                        </p>
                    </div>
                    <div class="md:col-span-2">
                        <Input
                            v-model.number="form.settings[field.key]"
                            type="number"
                            :min="field.min"
                            :max="field.max"
                            class="max-w-40"
                        />
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
