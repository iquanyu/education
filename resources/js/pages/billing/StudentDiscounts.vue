<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    BadgePercent,
    MoreHorizontal,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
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
            { title: '学员优惠', href: '/admin/student-discounts' },
        ] satisfies BreadcrumbItem[],
    },
});

interface DiscountRow {
    id: number;
    student_id: number;
    student_name: string;
    course_class_id: number | null;
    class_name: string | null;
    discount_type: 'none' | 'fixed' | 'percent';
    discount_type_label: string;
    discount_value: number;
    discount_note: string | null;
    start_date: string | null;
    end_date: string | null;
    is_active: boolean;
}

interface Option {
    id: number;
    name: string;
}

const props = defineProps<{
    discounts: DiscountRow[];
    students: Option[];
    classes: Option[];
}>();

const typeOptions: Record<string, string> = {
    fixed: '固定减免（元）',
    percent: '折扣（85 = 八五折，收 85%）',
};

const showDialog = ref(false);
const editing = ref<DiscountRow | null>(null);
const showDeleteDialog = ref(false);
const deleting = ref<DiscountRow | null>(null);

const form = useForm({
    student_id: 0,
    course_class_id: null as number | null,
    discount_type: 'fixed',
    discount_value: 0,
    discount_note: '',
    start_date: '' as string,
    end_date: '' as string,
    is_active: true,
});

const openCreate = () => {
    editing.value = null;
    form.reset();
    form.student_id = props.students[0]?.id ?? 0;
    form.course_class_id = null;
    form.discount_type = 'fixed';
    form.discount_value = 0;
    form.is_active = true;
    showDialog.value = true;
};

const openEdit = (discount: DiscountRow) => {
    editing.value = discount;
    form.student_id = discount.student_id;
    form.course_class_id = discount.course_class_id;
    form.discount_type = discount.discount_type;
    form.discount_value = discount.discount_value;
    form.discount_note = discount.discount_note ?? '';
    form.start_date = discount.start_date ?? '';
    form.end_date = discount.end_date ?? '';
    form.is_active = discount.is_active;
    showDialog.value = true;
};

const submit = () => {
    if (editing.value) {
        form.put(`/admin/student-discounts/${editing.value.id}`, {
            onSuccess: () => {
                showDialog.value = false;
            },
        });
    } else {
        form.post('/admin/student-discounts', {
            onSuccess: () => {
                showDialog.value = false;
            },
        });
    }
};

const confirmDelete = (discount: DiscountRow) => {
    deleting.value = discount;
    showDeleteDialog.value = true;
};

const destroy = () => {
    if (!deleting.value) return;
    router.delete(`/admin/student-discounts/${deleting.value.id}`, {
        onSuccess: () => {
            showDeleteDialog.value = false;
            deleting.value = null;
        },
    });
};

const valueLabel = (discount: DiscountRow): string =>
    discount.discount_type === 'none'
        ? '—'
        : discount.discount_type === 'percent'
          ? `${discount.discount_value} 折（收 ${discount.discount_value}%）`
          : `减 ¥${discount.discount_value}`;

const periodLabel = (discount: DiscountRow): string => {
    if (!discount.start_date && !discount.end_date) return '长期';
    const start = discount.start_date ?? '…';
    const end = discount.end_date ?? '…';

    return `${start} ~ ${end}`;
};
</script>

<template>
    <Head title="学员优惠" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1
                class="flex items-center gap-2 text-2xl font-semibold tracking-tight"
            >
                <BadgePercent class="size-6 text-primary" />
                学员优惠
            </h1>
            <Button @click="openCreate">
                <Plus class="mr-2 h-4 w-4" />
                新建优惠
            </Button>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base"
                    >优惠列表（{{ props.discounts.length }}）</CardTitle
                >
                <p class="text-xs text-muted-foreground">
                    学员个人优惠压倒公共规则，缴费向导自动带出；班级专属优先于学员全局。同一学员同一范围只允许一条生效中的优惠。
                </p>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow class="bg-muted/50 hover:bg-muted/50">
                            <TableHead class="font-semibold">学员</TableHead>
                            <TableHead class="font-semibold">优惠</TableHead>
                            <TableHead class="font-semibold">范围</TableHead>
                            <TableHead class="font-semibold">备注</TableHead>
                            <TableHead class="font-semibold">生效期</TableHead>
                            <TableHead class="font-semibold">状态</TableHead>
                            <TableHead class="w-[70px]"></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="props.discounts.length === 0">
                            <TableCell
                                colspan="7"
                                class="h-24 text-center text-muted-foreground"
                            >
                                暂无学员优惠
                            </TableCell>
                        </TableRow>
                        <TableRow
                            v-for="discount in props.discounts"
                            :key="discount.id"
                        >
                            <TableCell class="font-medium">{{
                                discount.student_name
                            }}</TableCell>
                            <TableCell class="tabular-nums">{{
                                valueLabel(discount)
                            }}</TableCell>
                            <TableCell>{{
                                discount.class_name ?? '学员全局'
                            }}</TableCell>
                            <TableCell class="max-w-[180px] truncate">{{
                                discount.discount_note ?? '—'
                            }}</TableCell>
                            <TableCell class="text-xs text-muted-foreground">
                                {{ periodLabel(discount) }}
                            </TableCell>
                            <TableCell>
                                <span
                                    class="rounded px-1.5 py-0.5 text-xs"
                                    :class="
                                        discount.is_active
                                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400'
                                            : 'bg-gray-200 text-gray-600 dark:bg-muted dark:text-muted-foreground'
                                    "
                                >
                                    {{
                                        discount.is_active ? '生效中' : '已停用'
                                    }}
                                </span>
                            </TableCell>
                            <TableCell>
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title="更多操作"
                                            :aria-label="`操作 ${discount.student_name} 的优惠`"
                                        >
                                            <MoreHorizontal class="h-4 w-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            @click="openEdit(discount)"
                                        >
                                            <Pencil class="mr-2 h-4 w-4" />
                                            编辑
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            class="text-destructive"
                                            @click="confirmDelete(discount)"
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
                        editing ? '编辑学员优惠' : '新建学员优惠'
                    }}</DialogTitle>
                </DialogHeader>
                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-2">
                            <Label>学员</Label>
                            <Select
                                :model-value="String(form.student_id)"
                                @update:model-value="
                                    form.student_id = Number($event)
                                "
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="选择学员" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="student in props.students"
                                        :key="student.id"
                                        :value="String(student.id)"
                                    >
                                        {{ student.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <p
                                v-if="form.errors.student_id"
                                class="text-xs text-red-600"
                            >
                                {{ form.errors.student_id }}
                            </p>
                        </div>
                        <div class="space-y-2">
                            <Label>限定班级（可空=学员全局）</Label>
                            <Select
                                :model-value="
                                    form.course_class_id === null
                                        ? 'global'
                                        : String(form.course_class_id)
                                "
                                @update:model-value="
                                    form.course_class_id =
                                        $event === 'global'
                                            ? null
                                            : Number($event)
                                "
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="global">
                                        学员全局
                                    </SelectItem>
                                    <SelectItem
                                        v-for="courseClass in props.classes"
                                        :key="courseClass.id"
                                        :value="String(courseClass.id)"
                                    >
                                        {{ courseClass.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <p
                                v-if="form.errors.course_class_id"
                                class="text-xs text-red-600"
                            >
                                {{ form.errors.course_class_id }}
                            </p>
                        </div>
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

                    <div class="space-y-2">
                        <Label>备注</Label>
                        <Input v-model="form.discount_note" maxlength="200" />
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
                        :disabled="
                            form.processing ||
                            !form.student_id ||
                            !form.discount_value
                        "
                        @click="submit"
                    >
                        保存
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            :open="showDeleteDialog"
            title="删除学员优惠"
            :description="`确定删除「${deleting?.student_name}」的这条个人优惠？`"
            @confirm="destroy"
            @update:open="showDeleteDialog = $event"
        />
    </div>
</template>
