<?php

namespace App\Domain\Scheduling\Services;

use Carbon\Carbon;
use InvalidArgumentException;

/**
 * 排课日期生成（老仓 ClassScheduleService 移植 + 收敛）。
 *
 * 老仓双轨（date_range+pattern 生成 / specific_dates 手选）读侧展开复杂，
 * 新仓统一落 class_dates 具体日期；本服务只负责「生成」这一步，
 * 生成结果与手工加选日期合并 normalize 后一次性落库。
 */
class ScheduleService
{
    /**
     * 按星期几生成上课日期（老仓 generateByWeekdays 移植）。
     *
     * @param  list<int>  $weekdays  0=周日 … 6=周六
     * @param  list<string>  $extraDates
     * @param  list<string>  $cancelDates
     * @return list<string>
     */
    public function generateByWeekdays(
        string $from,
        array $weekdays,
        ?int $weeks = null,
        ?int $targetLessons = null,
        array $extraDates = [],
        array $cancelDates = [],
    ): array {
        $weekdays = array_values(array_unique(array_map('intval', $weekdays)));

        if ($weekdays === [] && ($weeks !== null || $targetLessons !== null)) {
            throw new InvalidArgumentException('请至少选择一个上课星期');
        }

        if ($weekdays === [] || ($weeks === null && $targetLessons === null)) {
            return $this->normalizeDates($extraDates, $cancelDates);
        }

        $dates = [];
        $cursor = Carbon::parse($from)->startOfDay();
        $until = $weeks !== null ? $cursor->copy()->addWeeks($weeks)->subDay() : null;
        $safety = 0;

        while ($safety < 3700) {
            $safety++;

            if ($targetLessons !== null && count($dates) >= $targetLessons) {
                break;
            }

            if ($until !== null && $cursor->gt($until)) {
                break;
            }

            if (in_array($cursor->dayOfWeek, $weekdays, true)) {
                $dates[] = $cursor->format('Y-m-d');
            }

            $cursor->addDay();
        }

        return $this->normalizeDates([...$dates, ...$extraDates], $cancelDates);
    }

    /**
     * 日期规范化：去空、去重、排序、剔除取消日（老仓 normalizeDates 移植）。
     *
     * @param  list<string|null>  $dates  表单提交可能含空值
     * @param  list<string>  $cancelDates
     * @return list<string>
     */
    public function normalizeDates(array $dates, array $cancelDates = []): array
    {
        $cancel = array_flip($cancelDates);
        $normalized = [];

        foreach ($dates as $date) {
            if ($date === null || $date === '') {
                continue;
            }

            $dateStr = Carbon::parse((string) $date)->format('Y-m-d');

            if (isset($cancel[$dateStr])) {
                continue;
            }

            $normalized[$dateStr] = $dateStr;
        }

        $values = array_values($normalized);
        sort($values);

        return $values;
    }

    /**
     * 日期窗口边界（生成后回写 start_date/end_date 展示用）。
     *
     * @param  list<string>  $dates
     * @return array{start_date: string|null, end_date: string|null}
     */
    public function bounds(array $dates): array
    {
        $sorted = $this->normalizeDates($dates);

        if ($sorted === []) {
            return ['start_date' => null, 'end_date' => null];
        }

        return [
            'start_date' => $sorted[0],
            'end_date' => $sorted[array_key_last($sorted)],
        ];
    }
}
