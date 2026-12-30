<?php

namespace App\Domain\Directory\Query;

use App\Domain\Directory\Models\School;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * 学校列表读侧（DTO 投影，Controller 不收 Model）。
 */
class SchoolQuery
{
    /**
     * @return LengthAwarePaginator<int, SchoolListDto>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $query = School::query()->withCount('students');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('district', 'like', "%{$search}%"));
        }

        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        return $query
            ->orderBy('name')
            ->paginate((int) $request->input('per_page', 15))
            ->through(fn (School $school) => SchoolListDto::from($school));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forSelect(): array
    {
        return School::query()
            ->orderBy('name')
            ->get()
            ->map(fn (School $school) => [
                'value' => $school->id,
                'label' => $school->name,
                'type' => $school->type->value,
            ])
            ->values()
            ->all();
    }
}

/**
 * 学校列表行 DTO。
 */
class SchoolListDto
{
    public function __construct(
        public int $id,
        public string $name,
        public string $type,
        public ?string $district,
        public ?string $address,
        public ?string $remark,
        public int $studentsCount,
    ) {}

    public static function from(School $school): self
    {
        return new self(
            id: $school->id,
            name: $school->name,
            type: $school->type->value,
            district: $school->district,
            address: $school->address,
            remark: $school->remark,
            studentsCount: $school->students_count ?? 0,
        );
    }
}
