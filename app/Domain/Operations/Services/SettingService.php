<?php

namespace App\Domain\Operations\Services;

use App\Domain\Operations\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

/**
 * 系统参数中心（老仓 SettingService 移植，目录按新仓 config 裁剪：
 * 去掉考试/分页项——Phase 5 跳过、新仓分页固定）。
 *
 * key 即 config 路径；库覆盖值经 applyOverrides() 即时写回 config，
 * 无需重启。
 */
class SettingService
{
    public const CACHE_KEY = 'edu.settings.overrides';

    /**
     * 可编辑业务参数目录（key 为 config 路径）。
     *
     * @return list<array{
     *     key: string,
     *     group: string,
     *     group_label: string,
     *     label: string,
     *     description: string,
     *     type: 'integer',
     *     min: int,
     *     max: int
     * }>
     */
    public function catalog(): array
    {
        return [
            [
                'key' => 'edu.health_attendance_days',
                'group' => 'health',
                'group_label' => '学员健康度',
                'label' => '健康度近多少天',
                'description' => '健康度看板统计近多少天内的到课与请假',
                'type' => 'integer',
                'min' => 1,
                'max' => 365,
            ],
            [
                'key' => 'edu.health_low_credit',
                'group' => 'health',
                'group_label' => '学员健康度',
                'label' => '低课时余额阈值',
                'description' => '课时余额低于该值列入低余额预警',
                'type' => 'integer',
                'min' => 0,
                'max' => 50,
            ],
            [
                'key' => 'edu.dashboard.upcoming_class_days',
                'group' => 'dashboard',
                'group_label' => '仪表盘窗口',
                'label' => '即将上课天数',
                'description' => '仪表盘「即将上课」向前看多少天',
                'type' => 'integer',
                'min' => 1,
                'max' => 90,
            ],
            [
                'key' => 'edu.dashboard.expiring_class_days',
                'group' => 'dashboard',
                'group_label' => '仪表盘窗口',
                'label' => '即将结课天数',
                'description' => '仪表盘「即将结课」向后看多少天',
                'type' => 'integer',
                'min' => 1,
                'max' => 180,
            ],
            [
                'key' => 'edu.dashboard.unrenewed_days',
                'group' => 'dashboard',
                'group_label' => '仪表盘窗口',
                'label' => '未续费回看天数',
                'description' => '结课后多少天内仍列入「未续费」提醒',
                'type' => 'integer',
                'min' => 1,
                'max' => 365,
            ],
            [
                'key' => 'edu.installment_month_end_grace_days',
                'group' => 'billing',
                'group_label' => '收费与考勤',
                'label' => '月缴月末宽限天数',
                'description' => '月缴结算时，月末后再宽限多少天计入当月到课',
                'type' => 'integer',
                'min' => 0,
                'max' => 15,
            ],
            [
                'key' => 'edu.credit_validity_months',
                'group' => 'billing',
                'group_label' => '收费与考勤',
                'label' => '课次有效期（月）',
                'description' => '购买/补录课次自入账日起有效月数；0 表示永不过期',
                'type' => 'integer',
                'min' => 0,
                'max' => 60,
            ],
            [
                'key' => 'attendance.backfill_days',
                'group' => 'billing',
                'group_label' => '收费与考勤',
                'label' => '考勤补记窗口（天）',
                'description' => '允许补点多少天前的课；0 表示只能点当天',
                'type' => 'integer',
                'min' => 0,
                'max' => 365,
            ],
            [
                'key' => 'edu.exam_pass_percent',
                'group' => 'exam',
                'group_label' => '考试',
                'label' => '及格线百分比',
                'description' => '得分率 ≥ 该值记及格（考试详情及格率口径；运行时钳制 1-100）',
                'type' => 'integer',
                'min' => 1,
                'max' => 100,
            ],
            [
                'key' => 'edu.exam_todo_days',
                'group' => 'exam',
                'group_label' => '考试',
                'label' => '成绩待录回看天数',
                'description' => '近多少天内的考试 0 成绩时列入待办提醒录入',
                'type' => 'integer',
                'min' => 1,
                'max' => 365,
            ],
        ];
    }

    /**
     * @return list<array{
     *     key: string,
     *     group: string,
     *     group_label: string,
     *     label: string,
     *     description: string,
     *     type: string,
     *     min: int,
     *     max: int,
     *     value: int,
     *     default: int,
     *     is_overridden: bool
     * }>
     */
    public function formFields(): array
    {
        $overrides = $this->overrides();

        return array_map(function (array $item) use ($overrides) {
            $isOverridden = array_key_exists($item['key'], $overrides);
            $value = $isOverridden
                ? (int) $overrides[$item['key']]
                : (int) Config::get($item['key']);

            return [
                ...$item,
                'value' => $value,
                'default' => (int) Config::get($item['key']),
                'is_overridden' => $isOverridden,
            ];
        }, $this->catalog());
    }

    /**
     * @param  array<string, mixed>  $values  key => value
     */
    public function updateMany(array $values, ?int $actorId = null): void
    {
        $allowed = collect($this->catalog())->keyBy('key');

        foreach ($values as $key => $value) {
            if (! $allowed->has($key)) {
                continue;
            }

            /** @var array{type: string, min: int, max: int} $meta */
            $meta = $allowed->get($key);
            $normalized = $this->normalize($value, $meta);

            Setting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => (string) $normalized,
                    'updated_by' => $actorId,
                ],
            );
        }

        $this->forgetCache();
        $this->applyOverrides();
    }

    /**
     * 把库覆盖值即时写回 config（每请求 boot 时调用）。
     */
    public function applyOverrides(): void
    {
        if (! $this->settingsTableReady()) {
            return;
        }

        foreach ($this->overrides() as $key => $value) {
            Config::set($key, (int) $value);
        }
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, string> */
    public function overrides(): array
    {
        if (! $this->settingsTableReady()) {
            return [];
        }

        return Cache::rememberForever(self::CACHE_KEY, function () {
            /** @var array<string, string> */
            return Setting::query()
                ->pluck('value', 'key')
                ->map(fn ($value) => (string) $value)
                ->all();
        });
    }

    /**
     * @param  array{type: string, min: int, max: int}  $meta
     */
    private function normalize(mixed $value, array $meta): int
    {
        $int = (int) $value;

        return max($meta['min'], min($meta['max'], $int));
    }

    private function settingsTableReady(): bool
    {
        try {
            return Schema::hasTable('settings');
        } catch (\Throwable) {
            return false;
        }
    }
}
