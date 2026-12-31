<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Domain\Access\Data\UserRole;
use App\Domain\Catalog\Data\CourseStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Directory\Models\School;
use App\Domain\Scheduling\Models\CourseClass;
use App\Domain\Student\Models\Student;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 全局搜索（⌘K 命令面板的实体检索端点）：
 * 学员/班级按名称 LIKE、课程按名称 LIKE，各 top 4；
 * teacher 视角只返回本班学员（与 Dashboard/班级列表同口径：teacher_id 归属）。
 */
class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Student::class);

        // LIKE 关键字转义（% / _ / \），防全表扫描式通配
        $query = addcslashes(trim((string) $request->string('q')), '%_\\');

        if (mb_strlen($query) === 0) {
            return response()->json(['results' => []]);
        }

        $user = $request->user();
        $isTeacher = $user->roleEnum() === UserRole::Teacher;
        // teacher 无教师档案：fail-closed 空结果，而非退化为全量
        $teacherId = $isTeacher ? $user->teacher?->id : null;
        $noTeacherScope = $isTeacher && $teacherId === null;

        $results = [
            ...$this->searchStudents($query, $isTeacher, $teacherId, $noTeacherScope),
            ...$this->searchClasses($query, $isTeacher, $teacherId, $noTeacherScope),
            ...$this->searchCourses($query),
        ];

        return response()->json(['results' => $results]);
    }

    /**
     * @return array<int, array{type: string, id: int, title: string, subtitle: string, href: string}>
     */
    private function searchStudents(string $query, bool $isTeacher, ?int $teacherId, bool $noTeacherScope): array
    {
        $students = Student::query()
            ->when(
                $noTeacherScope,
                fn ($q) => $q->whereRaw('1 = 0'),
            )
            ->when(
                $isTeacher && $teacherId !== null,
                fn ($q) => $q->whereExists(
                    fn ($sub) => $sub->from('enrollments')
                        ->whereColumn('enrollments.student_id', 'students.id')
                        ->where('enrollments.status', 'active')
                        ->whereIn('enrollments.course_class_id', function ($class) use ($teacherId) {
                            $class->select('id')
                                ->from('course_classes')
                                ->where('teacher_id', $teacherId);
                        }),
                ),
            )
            ->where('name', 'like', "%{$query}%")
            ->orderByDesc('id')
            ->limit(4)
            ->get(['id', 'name', 'grade', 'school_id']);

        $schoolNames = School::query()
            ->whereIn('id', $students->pluck('school_id')->filter())
            ->pluck('name', 'id');

        return $students
            ->map(fn (Student $student): array => [
                'type' => 'student',
                'id' => $student->id,
                'title' => $student->name,
                'subtitle' => trim(sprintf(
                    '%s %s',
                    $student->grade ?? '',
                    $schoolNames->get($student->school_id) ?? '',
                )),
                'href' => "/admin/students/{$student->id}",
            ])
            ->all();
    }

    /**
     * @return array<int, array{type: string, id: int, title: string, subtitle: string, href: string}>
     */
    private function searchClasses(string $query, bool $isTeacher, ?int $teacherId, bool $noTeacherScope): array
    {
        return CourseClass::query()
            ->when(
                $noTeacherScope,
                fn ($q) => $q->whereRaw('1 = 0'),
            )
            ->when(
                $isTeacher && $teacherId !== null,
                fn ($q) => $q->where('teacher_id', $teacherId),
            )
            ->where('name', 'like', "%{$query}%")
            ->with('course:id,name')
            ->orderByDesc('id')
            ->limit(4)
            ->get()
            ->map(fn (CourseClass $class): array => [
                'type' => 'class',
                'id' => $class->id,
                'title' => $class->name,
                'subtitle' => $class->course->name,
                'href' => "/admin/classes/{$class->id}",
            ])
            ->all();
    }

    /**
     * @return array<int, array{type: string, id: int, title: string, subtitle: string, href: string}>
     */
    private function searchCourses(string $query): array
    {
        return Course::query()
            ->where('name', 'like', "%{$query}%")
            ->orderByDesc('id')
            ->limit(4)
            ->get(['id', 'name', 'status'])
            ->map(fn ($course): array => [
                'type' => 'course',
                'id' => $course->id,
                'title' => $course->name,
                'subtitle' => $course->status === CourseStatus::Active ? '开课中' : '已结课',
                'href' => "/admin/courses/{$course->id}",
            ])
            ->all();
    }
}
