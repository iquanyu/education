<?php

use App\Domain\Access\Data\PhoneMask;
use App\Domain\Access\Data\Sensitive;
use App\Domain\Access\Data\UserRole;
use App\Domain\Access\Services\DtoRedactor;
use App\Models\User;

class SampleContactDto
{
    public function __construct(
        public string $name,
        #[Sensitive]
        public ?string $phone,
        #[Sensitive]
        public ?string $id_number,
        public string $city,
    ) {}
}

/**
 * DTO 中央脱敏（engineering.md §3：teacher 手机号一律脱敏，废除散点接线）。
 */
test('admin/staff 可见 PII 全量', function () {
    $redactor = app(DtoRedactor::class);

    foreach ([UserRole::Admin, UserRole::Staff] as $role) {
        $viewer = User::factory()->role($role)->create();
        $dto = new SampleContactDto('小王', '13146148179', '110101199001010011', '北京');

        $redactor->redact($dto, $viewer);

        expect($dto->phone)->toBe('13146148179')
            ->and($dto->id_number)->toBe('110101199001010011');
    }
});

test('teacher 手机号打码、其它敏感字段置空', function () {
    $redactor = app(DtoRedactor::class);
    $viewer = User::factory()->role(UserRole::Teacher)->create();

    $dto = new SampleContactDto('小王', '13146148179', '110101199001010011', '北京');

    $redactor->redact($dto, $viewer);

    expect($dto->phone)->toBe('131****8179')
        ->and($dto->id_number)->toBeNull()
        ->and($dto->name)->toBe('小王')
        ->and($dto->city)->toBe('北京');
});

test('DTO 集合批量脱敏', function () {
    $redactor = app(DtoRedactor::class);
    $viewer = User::factory()->role(UserRole::Teacher)->create();

    $dtos = collect([
        new SampleContactDto('小王', '13146148179', null, '北京'),
        new SampleContactDto('小李', '13900000000', null, '上海'),
    ]);

    $dtos = $redactor->redactAll($dtos, $viewer);

    expect($dtos[0]->phone)->toBe('131****8179')
        ->and($dtos[1]->phone)->toBe('139****0000');
});

test('PhoneMask 边界：空值原样返回', function () {
    expect(PhoneMask::mask(null))->toBeNull()
        ->and(PhoneMask::mask(''))->toBe('');
});
