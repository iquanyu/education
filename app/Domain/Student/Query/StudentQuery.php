<?php

namespace App\Domain\Student\Query;

use App\Domain\Access\Data\Sensitive;
use App\Domain\Student\Data\StudentTag;
use App\Domain\Student\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * 学员列表读侧（四标签 + PII DTO）。
 */
class StudentQuery
{
    public function __construct(
        protected StudentTagResolver $tagResolver,
    ) {}

    /**
     * @return LengthAwarePaginator<int, StudentListDto>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $query = Student::query()
            ->with(['school:id,name', 'community:id,name'])
            // 课次余额（Σ所有课程，跨域子查询）：列表催续费判断依据，负数=欠费
            ->selectRaw('students.*, (select coalesce(sum(lesson_credit), 0) from student_course_credits where student_course_credits.student_id = students.id) as lesson_balance');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('parent_name', 'like', "%{$search}%")
                ->orWhere('parent_phone', 'like', "%{$search}%")
                ->orWhere('class_name', 'like', "%{$search}%"));
        }

        if ($schoolId = $request->input('school_id')) {
            $query->where('school_id', $schoolId);
        }

        if ($grade = $request->input('grade')) {
            $query->where('grade', $grade);
        }

        if ($communityId = $request->input('community_id')) {
            $query->where('community_id', $communityId);
        }

        if ($source = $request->input('source')) {
            $query->where('source', $source);
        }

        // 标签筛选（推导口径与 StudentTagResolver 一致：在读/离校/已结课未离校/未成单）
        if ($tag = $request->input('tag')) {
            $query->where(function ($q) use ($tag) {
                $active = fn ($sub) => $sub->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.student_id', 'students.id')
                    ->where('enrollments.status', 'active');
                $any = fn ($sub) => $sub->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.student_id', 'students.id');
                $snapshot = fn ($sub) => $sub->selectRaw('1')
                    ->from('student_finish_reports')
                    ->whereColumn('student_finish_reports.student_id', 'students.id');

                match ($tag) {
                    'enrolled' => $q->whereExists($active),
                    'left' => $q->whereNotExists($active)->whereExists($snapshot),
                    'finished_not_left' => $q->whereNotExists($active)
                        ->whereExists($any)
                        ->whereNotExists($snapshot),
                    'no_enrollment' => $q->whereNotExists($any),
                    default => null,
                };
            });
        }

        $paginator = $query
            ->orderByDesc('id')
            ->paginate((int) $request->input('per_page', 15));

        $tags = $this->tagResolver->resolveMany($paginator->getCollection());

        return $paginator->through(
            fn (Student $student) => StudentListDto::from($student, $tags[$student->id] ?? null),
        );
    }
}

/**
 * 学员列表行 DTO（parent_phone 声明 PII，序列化时中央脱敏）。
 */
class StudentListDto
{
    public function __construct(
        public int $id,
        public string $name,
        public string $gender,
        public ?string $age,
        public ?int $schoolId,
        public ?string $schoolName,
        public ?string $grade,
        public ?string $className,
        public ?int $communityId,
        public ?string $communityName,
        public ?string $parentName,
        public string $parentRelation,
        public string $parentRelationValue,
        #[Sensitive]
        public ?string $parentPhone,
        public string $source,
        public ?string $remark,
        public ?string $birthDate,
        #[Sensitive]
        public ?string $address,
        public string $tag,
        public string $tagLabel,
        public int $lessonBalance,
        /** @var list<array{id: int, name: string}> */
        public array $customTags = [],
    ) {}

    /**
     * 列表行附自定义标签（控制器批量注入）。
     *
     * @param  list<array{id: int, name: string}>  $tags
     */
    public function withCustomTags(array $tags): self
    {
        $this->customTags = $tags;

        return $this;
    }

    public static function from(Student $student, ?StudentTag $tag): self
    {
        $tag ??= StudentTag::NoEnrollment;

        return new self(
            id: $student->id,
            name: $student->name,
            gender: $student->gender->value,
            age: $student->age !== null ? "{$student->age} 岁" : null,
            schoolId: $student->school_id,
            schoolName: $student->school?->name,
            grade: $student->grade,
            className: $student->class_name,
            communityId: $student->community_id,
            communityName: $student->community?->name,
            parentName: $student->parent_name,
            parentRelation: $student->parent_relation->label(),
            parentRelationValue: $student->parent_relation->value,
            parentPhone: $student->parent_phone,
            source: $student->source->value,
            remark: $student->remark,
            birthDate: $student->birth_date?->toDateString(),
            address: $student->address,
            tag: $tag->value,
            tagLabel: $tag->label(),
            lessonBalance: (int) ($student->lesson_balance ?? 0),
        );
    }
}

/**
 * 学员详情 DTO（#[Sensitive] PII：手机号打码 / 其余敏感项置 null）。
 * 与列表行 DTO 同口径，Controller show() 出参统一过 DtoRedactor。
 */
