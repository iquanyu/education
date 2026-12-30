<?php

namespace App\Domain\Directory\Query;

use App\Domain\Directory\Models\Community;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * 小区列表读侧。
 */
class CommunityQuery
{
    /**
     * @return LengthAwarePaginator<int, CommunityListDto>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $query = Community::query()->withCount('students');

        if ($search = trim((string) $request->input('search'))) {
            $query->where('name', 'like', "%{$search}%");
        }

        return $query
            ->orderBy('name')
            ->paginate((int) $request->input('per_page', 15))
            ->through(fn (Community $community) => CommunityListDto::from($community));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forSelect(): array
    {
        return Community::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Community $community) => [
                'value' => $community->id,
                'label' => $community->name,
            ])
            ->values()
            ->all();
    }
}

/**
 * 小区列表行 DTO。
 */
class CommunityListDto
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $address,
        public ?string $remark,
        public int $studentsCount,
    ) {}

    public static function from(Community $community): self
    {
        return new self(
            id: $community->id,
            name: $community->name,
            address: $community->address,
            remark: $community->remark,
            studentsCount: $community->students_count ?? 0,
        );
    }
}
