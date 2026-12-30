<?php

namespace App\Domain\Directory\Query;

use App\Domain\Directory\Data\ClassroomStatus;
use App\Domain\Directory\Models\Classroom;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * 教室列表读侧。
 */
class ClassroomQuery
{
    /**
     * @return LengthAwarePaginator<int, ClassroomListDto>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $query = Classroom::query();

        if ($search = trim((string) $request->input('search'))) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        return $query
            ->orderBy('name')
            ->paginate((int) $request->input('per_page', 15))
            ->through(fn (Classroom $classroom) => ClassroomListDto::from($classroom));
    }

    /**
     * 可选教室（排课用，Phase 2 接线）。
     *
     * @return array<int, array{value: int, label: string}>
     */
    public function availableForSelect(): array
    {
        return Classroom::query()
            ->where('status', '!=', ClassroomStatus::Maintenance->value)
            ->orderBy('name')
            ->get()
            ->map(fn (Classroom $classroom) => [
                'value' => $classroom->id,
                'label' => $classroom->name,
            ])
            ->values()
            ->all();
    }
}

/**
 * 教室列表行 DTO。
 */
class ClassroomListDto
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $building,
        public ?int $floor,
        public int $capacity,
        /** @var list<string>|null */
        public ?array $facilities,
        public ?string $remark,
        public string $status,
    ) {}

    public static function from(Classroom $classroom): self
    {
        return new self(
            id: $classroom->id,
            name: $classroom->name,
            building: $classroom->building,
            floor: $classroom->floor,
            capacity: $classroom->capacity,
            facilities: $classroom->facilities,
            remark: $classroom->remark,
            status: $classroom->status->value,
        );
    }
}
