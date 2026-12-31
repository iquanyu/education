<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { BookMarked, Folders, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import type { BreadcrumbItem } from '@/types';

interface GradeAffinity {
    grade: string;
    exams_count: number;
}

interface SkillItem {
    id: number;
    name: string;
    exam_skill_category_id: number;
    category_name: string;
    sort: number;
    exams_count: number;
    grades: string[];
    grade_affinity: GradeAffinity[];
}

interface CategoryOption {
    id: number;
    name: string;
    sort: number;
    items_count: number;
}

const props = defineProps<{
    items: SkillItem[];
    categories: CategoryOption[];
    gradeOptions: string[];
    filters: {
        category: string;
    };
    stats: {
        items_total: number;
        categories_total: number;
        attachments_total: number;
        by_category: {
            id: number;
            name: string;
            items_count: number;
            attachments_count: number;
        }[];
        by_grade: {
            grade: string;
            catalog_items_count: number;
            attachments_count: number;
            exams_count: number;
            categories: {
                id: number;
                name: string;
                exams_count: number;
                items: { id: number; name: string; exams_count: number }[];
            }[];
        }[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '考试管理', href: '/admin/exams' },
            { title: '知识点', href: '/admin/exam-skill-items' },
        ] satisfies BreadcrumbItem[],
    },
});

const categoryFilter = ref(props.filters.category || 'all');

watch(categoryFilter, () => {
    router.get(
        '/admin/exam-skill-items',
        {
            category:
                categoryFilter.value === 'all'
                    ? undefined
                    : categoryFilter.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
});

const shortGrade = (grade: string) => grade.replace(/年级$/, '');

const groupedItems = computed(() => {
    const groups = new Map<string, SkillItem[]>();

    for (const item of props.items) {
        const list = groups.get(item.category_name) ?? [];
        list.push(item);
        groups.set(item.category_name, list);
    }

    return Array.from(groups.entries()).map(([label, rows]) => ({
        label,
        rows,
    }));
});

/** 每年级展平常考点，按考过次数排序，最多 6 个 */
const gradeHighlights = computed(() =>
    props.stats.by_grade.map((row) => {
        const items = row.categories
            .flatMap((category) => category.items)
            .filter((item) => item.exams_count > 0)
            .sort((a, b) => {
                if (a.exams_count === b.exams_count) {
                    return a.name.localeCompare(b.name, 'zh-CN');
                }

                return b.exams_count - a.exams_count;
            })
            .slice(0, 6);

        return { grade: row.grade, exams_count: row.exams_count, items };
    }),
);

const defaultCategoryId = computed(() => props.categories[0]?.id ?? null);

const showItemDialog = ref(false);
const editingItem = ref<SkillItem | null>(null);

const itemForm = useForm({
    name: '',
    exam_skill_category_id: '' as string,
    sort: 0,
    grades: [] as string[],
});

const toggleItemGrade = (grade: string, checked: boolean | 'indeterminate') => {
    const on = checked === true;

    if (on && !itemForm.grades.includes(grade)) {
        itemForm.grades = [...itemForm.grades, grade];

        return;
    }

    if (!on) {
        itemForm.grades = itemForm.grades.filter((value) => value !== grade);
    }
};

const openCreateItem = () => {
    editingItem.value = null;
    itemForm.reset();
    itemForm.exam_skill_category_id =
        categoryFilter.value !== 'all'
            ? categoryFilter.value
            : String(defaultCategoryId.value ?? '');
    itemForm.sort = 0;
    itemForm.grades = [];
    showItemDialog.value = true;
};

const openEditItem = (item: SkillItem) => {
    editingItem.value = item;
    itemForm.name = item.name;
    itemForm.exam_skill_category_id = String(item.exam_skill_category_id);
    itemForm.sort = item.sort;
    itemForm.grades = [...(item.grades ?? [])];
    showItemDialog.value = true;
};

const submitItem = () => {
    const options = {
        onSuccess: () => {
            showItemDialog.value = false;
            itemForm.reset();
        },
    };

    if (editingItem.value) {
        itemForm
            .transform((data) => ({
                ...data,
                exam_skill_category_id: Number(data.exam_skill_category_id),
            }))
            .put(`/admin/exam-skill-items/${editingItem.value.id}`, options);
    } else {
        itemForm
            .transform((data) => ({
                ...data,
                exam_skill_category_id: Number(data.exam_skill_category_id),
            }))
            .post('/admin/exam-skill-items', options);
    }
};

const showDeleteItemDialog = ref(false);
const itemToDelete = ref<SkillItem | null>(null);

const confirmDeleteItem = () => {
    if (!itemToDelete.value) {
        return;
    }

    router.delete(`/admin/exam-skill-items/${itemToDelete.value.id}`);
    itemToDelete.value = null;
};

const showCategoryDialog = ref(false);
const editingCategory = ref<CategoryOption | null>(null);
const categoryForm = useForm({
    name: '',
    sort: 0,
});

const openCreateCategory = () => {
    editingCategory.value = null;
    categoryForm.reset();
    categoryForm.sort = 0;
};

const openEditCategory = (category: CategoryOption) => {
    editingCategory.value = category;
    categoryForm.name = category.name;
    categoryForm.sort = category.sort;
};

const submitCategory = () => {
    if (editingCategory.value) {
        categoryForm.put(
            `/admin/exam-skill-categories/${editingCategory.value.id}`,
            {
                onSuccess: () => {
                    editingCategory.value = null;
                    categoryForm.reset();
                },
            },
        );
    } else {
        categoryForm.post('/admin/exam-skill-categories', {
            onSuccess: () => {
                categoryForm.reset();
            },
        });
    }
};

const showDeleteCategoryDialog = ref(false);
const categoryToDelete = ref<CategoryOption | null>(null);

const confirmDeleteCategory = () => {
    if (!categoryToDelete.value) {
        return;
    }

    router.delete(`/admin/exam-skill-categories/${categoryToDelete.value.id}`);
    categoryToDelete.value = null;
};
</script>

<template>
    <Head title="知识点" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">知识点</h1>
                <p class="text-sm text-muted-foreground">
                    {{ stats.items_total }} 个
                </p>
            </div>
            <div class="flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    @click="showCategoryDialog = true"
                >
                    <Folders class="mr-2 h-4 w-4" />
                    分类
                </Button>
                <Button size="sm" @click="openCreateItem">
                    <Plus class="mr-2 h-4 w-4" />
                    新增
                </Button>
            </div>
        </div>

        <Card v-if="gradeHighlights.length">
            <CardContent class="space-y-4 p-4">
                <p class="text-sm font-medium">各年级常考</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div
                        v-for="row in gradeHighlights"
                        :key="row.grade"
                        class="space-y-2"
                    >
                        <div class="flex items-baseline justify-between gap-2">
                            <p class="font-medium">{{ row.grade }}</p>
                            <p
                                class="text-sm text-muted-foreground tabular-nums"
                            >
                                考过 {{ row.exams_count }} 场
                            </p>
                        </div>
                        <div
                            v-if="row.items.length"
                            class="flex flex-wrap gap-1.5"
                        >
                            <span
                                v-for="item in row.items"
                                :key="`${row.grade}-${item.id}`"
                                class="rounded-md bg-muted px-1.5 py-0.5 text-xs text-muted-foreground tabular-nums"
                            >
                                {{ item.name }}
                                {{ item.exams_count }}
                            </span>
                        </div>
                        <p v-else class="text-sm text-muted-foreground">
                            还没考过
                        </p>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="flex items-center gap-3 p-4">
                <div class="w-48">
                    <NativeSelect v-model="categoryFilter">
                        <NativeSelectOption
                            value="all"
                            :selected="categoryFilter === 'all'"
                        >
                            全部分类
                        </NativeSelectOption>
                        <NativeSelectOption
                            v-for="category in categories"
                            :key="category.id"
                            :value="String(category.id)"
                            :selected="categoryFilter === String(category.id)"
                        >
                            {{ category.name }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>
            </CardContent>
        </Card>

        <Card v-if="items.length === 0">
            <CardContent
                class="flex flex-col items-center gap-3 p-10 text-center"
            >
                <BookMarked class="h-10 w-10 text-muted-foreground/50" />
                <p class="text-sm text-muted-foreground">还没有知识点</p>
                <Button size="sm" @click="openCreateItem">
                    <Plus class="mr-2 h-4 w-4" />
                    新增
                </Button>
            </CardContent>
        </Card>

        <div v-else class="space-y-4">
            <Card v-for="group in groupedItems" :key="group.label">
                <CardContent class="space-y-3 p-4">
                    <p class="text-sm font-medium">{{ group.label }}</p>
                    <div class="flex flex-wrap gap-2">
                        <div
                            v-for="item in group.rows"
                            :key="item.id"
                            class="inline-flex items-center gap-1 rounded-lg border bg-background py-1 pr-1 pl-2.5"
                        >
                            <span class="text-sm font-medium">{{
                                item.name
                            }}</span>
                            <span
                                v-if="item.grades.length"
                                class="text-xs text-muted-foreground"
                            >
                                {{ item.grades.map(shortGrade).join('·') }}
                            </span>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                title="编辑知识点"
                                @click="openEditItem(item)"
                            >
                                <Pencil class="h-3.5 w-3.5" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-7 text-muted-foreground hover:text-destructive"
                                title="删除知识点"
                                @click="
                                    itemToDelete = item;
                                    showDeleteItemDialog = true;
                                "
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Dialog v-model:open="showItemDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        editingItem ? '编辑知识点' : '新增知识点'
                    }}</DialogTitle>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitItem">
                    <div class="space-y-2">
                        <Label>名称</Label>
                        <Input v-model="itemForm.name" placeholder="如：缩句" />
                        <p
                            v-if="itemForm.errors.name"
                            class="text-sm text-destructive"
                        >
                            {{ itemForm.errors.name }}
                        </p>
                    </div>
                    <div class="space-y-2">
                        <Label>分类</Label>
                        <NativeSelect v-model="itemForm.exam_skill_category_id">
                            <NativeSelectOption
                                v-for="category in categories"
                                :key="category.id"
                                :value="String(category.id)"
                                :selected="
                                    itemForm.exam_skill_category_id ===
                                    String(category.id)
                                "
                            >
                                {{ category.name }}
                            </NativeSelectOption>
                        </NativeSelect>
                        <p
                            v-if="itemForm.errors.exam_skill_category_id"
                            class="text-sm text-destructive"
                        >
                            {{ itemForm.errors.exam_skill_category_id }}
                        </p>
                    </div>
                    <div class="space-y-2">
                        <Label>适用年级</Label>
                        <div class="flex flex-wrap gap-x-3 gap-y-2">
                            <label
                                v-for="grade in gradeOptions"
                                :key="grade"
                                class="flex cursor-pointer items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    :model-value="
                                        itemForm.grades.includes(grade)
                                    "
                                    @update:model-value="
                                        (value: boolean | 'indeterminate') =>
                                            toggleItemGrade(grade, value)
                                    "
                                />
                                <span>{{ grade }}</span>
                            </label>
                        </div>
                        <p
                            v-if="itemForm.errors.grades"
                            class="text-sm text-destructive"
                        >
                            {{ itemForm.errors.grades }}
                        </p>
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="showItemDialog = false"
                        >
                            取消
                        </Button>
                        <Button type="submit" :disabled="itemForm.processing"
                            >保存</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="showCategoryDialog">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>分类</DialogTitle>
                </DialogHeader>
                <div class="space-y-4">
                    <div class="space-y-2">
                        <div
                            v-for="category in categories"
                            :key="category.id"
                            class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium">
                                    {{ category.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ category.items_count }} 个
                                </p>
                            </div>
                            <div class="flex shrink-0 gap-1">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    title="编辑分类"
                                    @click="openEditCategory(category)"
                                >
                                    <Pencil class="h-4 w-4" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    title="删除分类"
                                    :disabled="category.items_count > 0"
                                    @click="
                                        categoryToDelete = category;
                                        showDeleteCategoryDialog = true;
                                    "
                                >
                                    <Trash2 class="h-4 w-4" />
                                </Button>
                            </div>
                        </div>
                    </div>

                    <form
                        class="space-y-3 border-t pt-4"
                        @submit.prevent="submitCategory"
                    >
                        <p class="text-sm font-medium">
                            {{ editingCategory ? '编辑分类' : '新增分类' }}
                        </p>
                        <div class="space-y-2">
                            <Input
                                v-model="categoryForm.name"
                                placeholder="分类名称"
                            />
                            <p
                                v-if="categoryForm.errors.name"
                                class="text-sm text-destructive"
                            >
                                {{ categoryForm.errors.name }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="categoryForm.processing"
                            >
                                保存
                            </Button>
                            <Button
                                v-if="editingCategory"
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="openCreateCategory"
                            >
                                取消
                            </Button>
                        </div>
                    </form>
                </div>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            v-model:open="showDeleteItemDialog"
            title="删除知识点"
            :description="`确定删除「${itemToDelete?.name ?? ''}」？`"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="confirmDeleteItem"
        />
        <ConfirmDialog
            v-model:open="showDeleteCategoryDialog"
            title="删除分类"
            :description="`确定删除「${categoryToDelete?.name ?? ''}」？`"
            confirm-text="删除"
            variant="destructive"
            :icon="Trash2"
            @confirm="confirmDeleteCategory"
        />
    </div>
</template>
