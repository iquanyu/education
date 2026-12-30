<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Access\Services\DtoRedactor;
use App\Domain\Attendance\Query\GapQuery;
use App\Domain\Attendance\Query\StatisticsQuery;
use App\Models\User;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * 考勤导出（openspout 流式 xlsx；老仓 maatwebsite/excel 不支持 Laravel 13）。
 */
class AttendanceExportService
{
    public function __construct(
        protected GapQuery $gaps,
        protected StatisticsQuery $statistics,
        protected DtoRedactor $redactor,
    ) {}

    /**
     * 漏点名/请假导出（手机号按查看者脱敏）。
     *
     * @return string 下载内容（xlsx 二进制）
     */
    public function exportGaps(string $tab, string $from, string $to, User $viewer): string
    {
        $report = $this->gaps->report($from, $to, $viewer);

        $rows = $tab === 'leave' ? $report['leaves'] : $report['unmarked'];

        // 中央脱敏（#[Sensitive] parent_phone）
        $rows = $this->redactor->redactAll($rows, $viewer);

        $table = [];

        if ($tab === 'leave') {
            $table[] = ['日期', '课程', '班级', '学员', '家长', '家长手机', '备注'];

            foreach ($rows as $r) {
                $table[] = [$r->date, $r->courseName, $r->className, $r->studentName, $r->parentName ?? '', $r->parentPhone ?? '', $r->remark ?? ''];
            }
        } else {
            $table[] = ['日期', '课程', '班级', '学员', '家长', '家长手机'];

            foreach ($rows as $r) {
                $table[] = [$r->date, $r->courseName, $r->className, $r->studentName, $r->parentName ?? '', $r->parentPhone ?? ''];
            }
        }

        return $this->buildXlsx($table);
    }

    /**
     * 班级考勤统计导出。
     *
     * @param  array{class_id: int, date_from?: string|null, date_to?: string|null}  $filters
     */
    public function exportStatistics(array $filters): string
    {
        $data = $this->statistics->forClass($filters);

        $table = [['学员', '应到课次', '出勤', '请假', '补课', '出勤率(%)']];

        foreach ($data['rows'] as $r) {
            $table[] = [
                (string) $r['studentName'],
                (int) $r['expected'],
                (int) $r['attended'],
                (int) $r['leave'],
                (int) $r['makeup'],
                (float) $r['rate'],
            ];
        }

        return $this->buildXlsx($table);
    }

    /**
     * @param  list<list<string|int|float>>  $table  首行为表头
     */
    protected function buildXlsx(array $table): string
    {
        $writer = new Writer;

        $tmp = tempnam(sys_get_temp_dir(), 'edu-export-').'.xlsx';
        $writer->openToFile($tmp);

        $headerStyle = (new Style)->setFontBold();

        foreach ($table as $i => $row) {
            $writer->addRow(Row::fromValues($row, $i === 0 ? $headerStyle : null));
        }

        $writer->close();

        $content = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $content;
    }
}
