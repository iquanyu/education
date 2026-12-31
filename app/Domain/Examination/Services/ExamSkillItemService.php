<?php

namespace App\Domain\Examination\Services;

use App\Domain\Examination\Models\ExamSkillCategory;
use App\Domain\Examination\Models\ExamSkillItem;
use App\Domain\Student\Data\SchoolStage;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 考试知识点服务（老仓 ExamSkillItemController 统计逻辑抽出：条目/分类/年级三向统计，
 * 年级亲和使用 exam_exam_skill_item pivot 的 grade，目录关联 exam_skill_item_grades 独立）。
 */
class ExamSkillItemService
{
    /**
     * 知识点列表页载荷（条目 + 分类 + 年级选项 + 三向统计）。
     *
     * @return array<string, mixed>
     */
    public function getIndexData(Request $request): array
    {
        $categoryId = $request->input('category');
        $categoryFilterId = is_numeric($categoryId) ? (int) $categoryId : null;

        /** @var Collection<int, ExamSkillCategory> $categories */
        $categories = ExamSkillCategory::query()
            ->withCount('skillItems')
            ->orderBy('sort')
            ->orderBy('name')
            ->get(['id', 'name', 'sort']);

        $gradeAffinityByItem = $this->gradeAffinityBySkillItem();

        $items = ExamSkillItem::query()
            ->with(['category:id,name', 'gradeLinks'])
            ->withCount('exams')
            ->when(
                $categoryFilterId !== null,
                fn ($query) => $query->where('exam_skill_category_id', $categoryFilterId),
            )
            ->orderBy('exam_skill_category_id')
            ->orderBy('sort')
            ->orderBy('name')
            ->get()
            ->map(fn (ExamSkillItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'exam_skill_category_id' => $item->exam_skill_category_id,
                'category_name' => $item->category->name,
                'sort' => $item->sort,
                'exams_count' => $item->exams_count,
                'grades' => $item->associatedGrades(),
                'grade_affinity' => $gradeAffinityByItem[$item->id] ?? [],
            ])
            ->pipe(fn ($rows): array => array_values($rows->all()));

        return [
            'items' => $items,
            'categories' => $categories
                ->map(fn (ExamSkillCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'sort' => $category->sort,
                    'items_count' => $category->skill_items_count,
                ])
                ->pipe(fn ($rows): array => array_values($rows->all())),
            'gradeOptions' => array_merge(
                ...array_map(fn (SchoolStage $stage): array => $stage->grades(), SchoolStage::cases()),
            ),
            'filters' => [
                'category' => $categoryFilterId !== null ? (string) $categoryFilterId : 'all',
            ],
            'stats' => $this->buildStats($gradeAffinityByItem),
        ];
    }

    /**
     * @param  array<int, list<array{grade: string, exams_count: int}>>  $gradeAffinityByItem
     * @return array<string, mixed>
     */
    protected function buildStats(array $gradeAffinityByItem): array
    {
        /** @var Collection<int, ExamSkillCategory> $categories */
        $categories = ExamSkillCategory::query()
            ->withCount('skillItems')
            ->orderBy('sort')
            ->orderBy('name')
            ->get();

        $attachmentsByCategory = DB::table('exam_exam_skill_item')
            ->join('exam_skill_items', 'exam_skill_items.id', '=', 'exam_exam_skill_item.exam_skill_item_id')
            ->select('exam_skill_items.exam_skill_category_id as category_id', DB::raw('COUNT(*) as attachments_count'))
            ->groupBy('exam_skill_items.exam_skill_category_id')
            ->pluck('attachments_count', 'category_id');

        $byCategory = $categories
            ->map(fn (ExamSkillCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'items_count' => $category->skill_items_count,
                'attachments_count' => (int) ($attachmentsByCategory[$category->id] ?? 0),
            ])
            ->pipe(fn ($rows): array => array_values($rows->all()));

        /** @var Collection<int, ExamSkillItem> $itemsById */
        $itemsById = ExamSkillItem::query()
            ->get(['id', 'name', 'exam_skill_category_id'])
            ->keyBy('id');

        $categoriesById = [];
        $categorySortById = [];
        foreach ($categories as $category) {
            $categoriesById[$category->id] = $category;
            $categorySortById[$category->id] = $category->sort;
        }

        /** @var array<string, array<int, array{items: array<int, array{id: int, name: string, exams_count: int}>}>> $byGradeBuckets */
        $byGradeBuckets = [];
        /** @var array<string, array<int, true>> $catalogItemIdsByGrade */
        $catalogItemIdsByGrade = [];

        $catalogRows = DB::table('exam_skill_item_grades')
            ->join('exam_skill_items', 'exam_skill_items.id', '=', 'exam_skill_item_grades.exam_skill_item_id')
            ->whereNotNull('exam_skill_item_grades.grade')
            ->where('exam_skill_item_grades.grade', '!=', '')
            ->get([
                'exam_skill_item_grades.grade',
                'exam_skill_item_grades.exam_skill_item_id',
                'exam_skill_items.exam_skill_category_id',
                'exam_skill_items.name',
            ]);

        foreach ($catalogRows as $row) {
            $grade = (string) $row->grade;
            $itemId = (int) $row->exam_skill_item_id;
            $categoryId = (int) $row->exam_skill_category_id;
            $catalogItemIdsByGrade[$grade][$itemId] = true;
            $byGradeBuckets[$grade][$categoryId]['items'][$itemId] = [
                'id' => $itemId,
                'name' => (string) $row->name,
                'exams_count' => 0,
            ];
        }

        foreach ($gradeAffinityByItem as $itemId => $rows) {
            $item = $itemsById->get($itemId);
            if ($item === null) {
                continue;
            }

            $categoryId = (int) $item->exam_skill_category_id;

            foreach ($rows as $row) {
                $grade = $row['grade'];
                $byGradeBuckets[$grade][$categoryId]['items'][$itemId] = [
                    'id' => $item->id,
                    'name' => $item->name,
                    'exams_count' => $row['exams_count'],
                ];
            }
        }

        $categoryExamCounts = $this->gradeAffinityByCategory();
        $gradeTotals = $this->gradeAttachmentTotals();

        $byGrade = collect($byGradeBuckets)
            ->map(function (array $categoryBuckets, string $grade) use ($categoriesById, $categorySortById, $categoryExamCounts, $catalogItemIdsByGrade, $gradeTotals): array {
                $categoriesForGrade = [];

                foreach ($categoryBuckets as $categoryId => $bucket) {
                    $category = $categoriesById[$categoryId] ?? null;
                    if ($category === null) {
                        continue;
                    }

                    $items = array_values($bucket['items']);
                    usort($items, function (array $a, array $b): int {
                        if ($a['exams_count'] === $b['exams_count']) {
                            return strcmp($a['name'], $b['name']);
                        }

                        return $b['exams_count'] <=> $a['exams_count'];
                    });

                    $categoriesForGrade[] = [
                        'id' => $category->id,
                        'name' => $category->name,
                        'exams_count' => (int) ($categoryExamCounts[$grade][$categoryId] ?? 0),
                        'items' => array_slice($items, 0, 8),
                    ];
                }

                usort($categoriesForGrade, function (array $a, array $b) use ($categorySortById): int {
                    if ($a['exams_count'] === $b['exams_count']) {
                        $sortA = $categorySortById[$a['id']] ?? 999;
                        $sortB = $categorySortById[$b['id']] ?? 999;

                        if ($sortA === $sortB) {
                            return strcmp($a['name'], $b['name']);
                        }

                        return $sortA <=> $sortB;
                    }

                    return $b['exams_count'] <=> $a['exams_count'];
                });

                return [
                    'grade' => $grade,
                    'catalog_items_count' => count($catalogItemIdsByGrade[$grade] ?? []),
                    'attachments_count' => (int) ($gradeTotals[$grade]['attachments_count'] ?? 0),
                    'exams_count' => (int) ($gradeTotals[$grade]['exams_count'] ?? 0),
                    'categories' => $categoriesForGrade,
                ];
            })
            ->sortBy(fn (array $row): int => ExamService::gradeOrder($row['grade']))
            ->pipe(fn ($rows): array => array_values($rows->all()));

        return [
            'items_total' => ExamSkillItem::query()->count(),
            'categories_total' => $categories->count(),
            'attachments_total' => (int) DB::table('exam_exam_skill_item')->count(),
            'by_category' => $byCategory,
            'by_grade' => $byGrade,
        ];
    }

    /**
     * @return array<string, array{attachments_count: int, exams_count: int}>
     */
    protected function gradeAttachmentTotals(): array
    {
        $rows = DB::table('exam_exam_skill_item as pivot')
            ->whereNotNull('pivot.grade')
            ->where('pivot.grade', '!=', '')
            ->groupBy('pivot.grade')
            ->selectRaw('pivot.grade as grade, COUNT(*) as attachments_count, COUNT(DISTINCT pivot.exam_id) as exams_count')
            ->get();

        $merged = [];
        foreach ($rows as $row) {
            $merged[(string) $row->grade] = [
                'attachments_count' => (int) $row->attachments_count,
                'exams_count' => (int) $row->exams_count,
            ];
        }

        return $merged;
    }

    /**
     * 年级 × 分类维度的去重考试数（pivot grade 关联口径）。
     *
     * @return array<string, array<int, int>>
     */
    protected function gradeAffinityByCategory(): array
    {
        $rows = DB::table('exam_exam_skill_item as pivot')
            ->join('exam_skill_items', 'exam_skill_items.id', '=', 'pivot.exam_skill_item_id')
            ->whereNotNull('pivot.grade')
            ->where('pivot.grade', '!=', '')
            ->groupBy('pivot.grade', 'exam_skill_items.exam_skill_category_id')
            ->selectRaw('pivot.grade as grade, exam_skill_items.exam_skill_category_id as category_id, COUNT(DISTINCT pivot.exam_id) as exams_count')
            ->get();

        $merged = [];
        foreach ($rows as $row) {
            $grade = (string) $row->grade;
            $categoryId = (int) $row->category_id;
            $merged[$grade][$categoryId] = (int) $row->exams_count;
        }

        return $merged;
    }

    /**
     * 条目 × 年级的去重考试数（显式考试挂载）。
     *
     * @return array<int, list<array{grade: string, exams_count: int}>>
     */
    protected function gradeAffinityBySkillItem(): array
    {
        $rows = DB::table('exam_exam_skill_item as pivot')
            ->whereNotNull('pivot.grade')
            ->where('pivot.grade', '!=', '')
            ->groupBy('pivot.exam_skill_item_id', 'pivot.grade')
            ->selectRaw('pivot.exam_skill_item_id as skill_item_id, pivot.grade as grade, COUNT(DISTINCT pivot.exam_id) as exams_count')
            ->get();

        $merged = [];
        foreach ($rows as $row) {
            $itemId = (int) $row->skill_item_id;
            $grade = (string) $row->grade;
            $merged[$itemId][$grade] = (int) $row->exams_count;
        }

        $result = [];
        foreach ($merged as $itemId => $grades) {
            $gradeRows = [];
            foreach ($grades as $grade => $count) {
                $gradeRows[] = [
                    'grade' => $grade,
                    'exams_count' => $count,
                ];
            }

            usort($gradeRows, function (array $a, array $b): int {
                if ($a['exams_count'] === $b['exams_count']) {
                    return ExamService::gradeOrder($a['grade']) <=> ExamService::gradeOrder($b['grade']);
                }

                return $b['exams_count'] <=> $a['exams_count'];
            });

            $result[$itemId] = $gradeRows;
        }

        return $result;
    }
}
