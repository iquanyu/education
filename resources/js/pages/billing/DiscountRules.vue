<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { MoreHorizontal, Pencil, Percent, Plus, Trash2 } from '@lucide/vue';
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
import type { BreadcrumbItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '优惠规则', href: '/admin/discount-rules' },
        ] satisfies BreadcrumbItem[],
    },
});

interface RuleRow {
    id: number;
    name: string;
    discount_type: 'fixed' | 'percent';
    discount_type_label: string;
    discount_value: number;
    tax_base: string;
    tax_base_label: string;
    scope: 'global' | 'course' | 'class';
    scope_id: number | null;
    scope_label: string;
    max_usage: number;
    used_count: number;
    start_date: string | null;
    end_date: string | null;
    is_active: boolean;
}

const props = defineProps<{
    rules: RuleRow[];
    courses: { id: number; name: string }[];
    classes: { id: number; name: string }[];
}>();

const typeOptions: Record<string, string> = {
    fixed: '固定减免（元）',
    percent: '折扣（85 = 八五折，收 85%）',
};
const taxBaseOptions: Record<string, string> = {
    receivable: '按本次应收',
    list_price: '按课程标价',
};
const scopeOptions: Record<string, string> = {
    global: '全场通用',
    course: '指定课程',
    class: '指定班级',
};

const showDialog = ref(false);
const editing = ref<RuleRow | null>(null);
const showDeleteDialog = ref(false);
const deleting = ref<RuleRow | null>(null);

const form = useForm({
    name: '',
    discount_type: 'fixed',
    discount_value: 0,
    tax_base: 'receivable',
    scope: 'global',
    scope_id: 0,
    max_usage: 0,
    start_date: '' as string,
    end_date: '' as string,
    is_active: true,
});

const openCreate = () => {
    editing.value = null;
    form.reset();
    form.discount_type = 'fixed';
    form.tax_base = 'receivable';
    form.scope = 'global';
    form.scope_id = 0;
    form.max_usage = 0;
    form.is_active = true;
    showDialog.value = true;
};

const openEdit = (rule: RuleRow) => {
    editing.value = rule;
    form.name = rule.name;
    form.discount_type = rule.discount_type;
    form.discount_value = rule.discount_value;
    form.tax_base = rule.tax_base;
    form.scope = rule.scope;
    form.scope_id = rule.scope_id ?? 0;
    form.max_usage = rule.max_usage;
    form.start_date = rule.start_date ?? '';
    form.end_date = rule.end_date ?? '';
    form.is_active = rule.is_active;
    showDialog.value = true;
};

const submit = () => {
    if (editing.value) {
        form.put(`/admin/discount-rules/${editing.value.id}`, {
            onSuccess: () => {
                showDialog.value = false;
            },
        });
    } else {
        form.post('/admin/discount-rules', {
            onSuccess: () => {
                showDialog.value = false;
            },
        });
    }
};

const confirmDelete = (rule: RuleRow) => {
    deleting.value = rule;
    showDeleteDialog.value = true;
};

const destroy = () => {
    if (!deleting.value) return;
    router.delete(`/admin/discount-rules/${deleting.value.id}`, {
        onSuccess: () => {
            showDeleteDialog.value = false;
            deleting.value = null;
        },
    });
};

const valueLabel = (rule: RuleRow): string =>
    rule.discount_type === 'percent'
        ? `${rule.discount_value} 折（收 ${rule.discount_value}%）`
        : `减 ¥${rule.discount_value}`;

const periodLabel = (rule: RuleRow): string => {
    if (!rule.start_date && !rule.end_date) return '长期';
    const start = rule.start_date ?? '…';
    const end = rule.end_date ?? '…';

    return `${start} ~ ${end}`;
};

const usageLabel = (rule: RuleRow): string =>
    rule.max_usage === 0
        ? `已用 ${rule.used_count} 笔 · 不限`
        : `已用 ${rule.used_count}/${rule.max_usage} 笔`;
</script>

<template>
    <Head title="优惠规则" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1
                class="flex items-center gap-2 text-2xl font-semibold tracking-tight"
            >
                <Percent class="size-6 text-primary" />
                优惠规则
            </h1>
            <Button @click="openCreate">
                <Plus class="mr-2 h-4 w-4" />
                新建规则
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base"
                    >规则列表（{{ props.rules.length }}）</CardTitle
                >
                <p class="text-xs text-muted-foreground">
                    缴费向导的优惠下拉数据源；学员个人优惠会压倒公共规则。已被缴费使用的规则只能停用，不能删除。
                </p>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow class="bg-muted/50 hover:bg-muted/50">
                            <TableHead class="font-semibold">名称</TableHead>
                            <TableHead class="font-semibold">优惠</TableHead>
                            <TableHead class="font-semibold"
                                >计税基数</TableHead
                            >
                            <TableHead class="font-semibold"
                                >适用范围</TableHead
                            >
                            <TableHead class="font-semibold"
                                >生效期/用量</TableHead
                            >
                            <TableHead class="font-semibold">状态</TableHead>
                            <TableHead class="w-[70px]"></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="props.rules.length === 0">
                            <TableCell
                                colspan="7"
                                class="h-24 text-center text-muted-foreground"
                            >
                                暂无优惠规则
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="rule in props.rules" :key="rule.id">
                            <TableCell class="font-medium">{{
                                rule.name
                            }}</TableCell>
                            <TableCell class="tabular-nums">{{
                                valueLabel(rule)
                            }}</TableCell>
                            <TableCell>{{ rule.tax_base_label }}</TableCell>
                            <TableCell>{{ rule.scope_label }}</TableCell>
                            <TableCell class="text-xs text-muted-foreground">
                                {{ periodLabel(rule) }}<br />
                                {{ usageLabel(rule) }}
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded px-1.5 py-0.5 text-xs"
                                    :class="
                                        rule.is_active
                                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400'
                                            : 'bg-gray-200 text-gray-600 dark:bg-muted dark:text-muted-foreground'
                                    "
                                >
                                    {{ rule.is_active ? '生效中' : '已停用' }}
                                </span>
                            </TableCell>
                            <TableCell>
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title="更多操作"
                                            :aria-label="`操作 ${rule.name}`"
                                        >
                                            <MoreHorizontal class="h-4 w-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            @click="openEdit(rule)"
                                        >
                                            <Pencil class="mr-2 h-4 w-4" />
                                            编辑
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            class="text-destructive"
                                            @click="confirmDelete(rule)"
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
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? '编辑优惠规则' : '新建优惠规则'
                    }}</DialogTitle>
                </DialogHeader>
                <div class="space-y-4">
                    <div class="space-y-2">
                        <Label>规则名称</Label>
                        <Input v-model="form.name" maxlength="100" />
                        <p v-if="form.errors.name" class="text-xs text-red-600">
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-2">
                            <Label>优惠类型</Label>
                            <Select
                                :model-value="form.discount_type"
                                @update:model-value="
                                    form.discount_type = String($event)
                                "
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="(label, key) in typeOptions"
                                        :key="key"
                                        :value="key"
                                    >
                                        {{ label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-2">
                            <Label>{{
                                form.discount_type === 'percent'
                                    ? '折扣值（1-99）'
                                    : '减免金额（元）'
                            }}</Label>
                            <Input
                                v-model.number="form.discount_value"
                                type="number"
                                min="0"
                                step="0.01"
                            />
                            <p
                                v-if="form.errors.discount_value"
                                class="text-xs text-red-600"
                            >
                                {{ form.errors.discount_value }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-2">
                            <Label>计税基数</Label>
                            <Select
                                :model-value="form.tax_base"
                                @update:model-value="
                                    form.tax_base = String($event)
                                "
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="(label, key) in taxBaseOptions"
                                        :key="key"
                                        :value="key"
                                    >
                                        {{ label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-2">
                            <Label>用量上限（0=不限）</Label>
                            <Input
                                v-model.number="form.max_usage"
                                type="number"
                                min="0"
                            />
                            <p
                                v-if="form.errors.max_usage"
                                class="text-xs text-red-600"
                            >
                                {{ form.errors.max_usage }}
                            </p>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <Label>适用范围</Label>
                        <Select
                            :model-value="form.scope"
                            @update:model-value="form.scope = String($event)"
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(label, key) in scopeOptions"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div v-if="form.scope !== 'global'" class="space-y-2">
                        <Label>{{
                            form.scope === 'course' ? '指向课程' : '指向班级'
                        }}</Label>
                        <Select
                            :model-value="String(form.scope_id)"
                            @update:model-value="form.scope_id = Number($event)"
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="请选择" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in form.scope === 'course'
                                        ? props.courses
                                        : props.classes"
                                    :key="option.id"
                                    :value="String(option.id)"
                                >
                                    {{ option.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="form.errors.scope_id"
                            class="text-xs text-red-600"
                        >
                            {{ form.errors.scope_id }}
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-2">
                            <Label>开始日期（可空）</Label>
                            <Input v-model="form.start_date" type="date" />
                        </div>
                        <div class="space-y-2">
                            <Label>结束日期（可空）</Label>
                            <Input v-model="form.end_date" type="date" />
                            <p
                                v-if="form.errors.end_date"
                                class="text-xs text-red-600"
                            >
                                {{ form.errors.end_date }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-between">
                        <Label>生效中</Label>
                        <Switch v-model:checked="form.is_active" />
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
            title="删除优惠规则"
            :description="`确定删除「${deleting?.name}」？已被缴费使用的规则不能删除。`"
            @confirm="destroy"
            @update:open="showDeleteDialog = $event"
        />
    </div>
</template>
