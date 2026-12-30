<?php

namespace App\Domain\Faculty\Query;

use App\Domain\Access\Data\Sensitive;
use App\Domain\Faculty\Models\Teacher;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * 教师列表读侧。
 */
class TeacherQuery
{
    /**
     * @return LengthAwarePaginator<int, TeacherListDto>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $query = Teacher::query()->with('user:id,name,phone');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%"));
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        return $query
            ->orderBy('name')
            ->paginate((int) $request->input('per_page', 15))
            ->through(fn (Teacher $teacher) => TeacherListDto::from($teacher));
    }
}

/**
 * 教师列表行 DTO（手机号 PII 声明）。
 */
class TeacherListDto
{
    public function __construct(
        public int $id,
        public string $name,
        #[Sensitive]
        public ?string $phone,
        public ?string $email,
        public ?string $title,
        public ?string $bio,
        public string $status,
        public bool $hasLogin,
        public ?string $loginName,
    ) {}

    public static function from(Teacher $teacher): self
    {
        return new self(
            id: $teacher->id,
            name: $teacher->name,
            phone: $teacher->phone,
            email: $teacher->email,
            title: $teacher->title,
            bio: $teacher->bio,
            status: $teacher->status->value,
            hasLogin: $teacher->user_id !== null,
            loginName: $teacher->user?->name,
        );
    }
}
