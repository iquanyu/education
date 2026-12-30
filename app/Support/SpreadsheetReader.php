<?php

namespace App\Support;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * 表格读取（对账导入；openspout reader 版——maatwebsite/excel 不支持 Laravel 13）。
 *
 * 安全说明：openspout 存在两条 reader 侧内存 DoS 安全通告（构造恶意的
 * 多 sheet/超大文件可耗尽内存）；本应用读取的是内部财务人员提供的对账文件，
 * 非公网任意上传，风险可接受。若未来开放外部上传需加文件校验/行数上限。
 */
class SpreadsheetReader
{
    /**
     * 读取首行表头 + 数据行（二维字符串数组；列值统一转 string）。
     *
     * 支持 xlsx（银行导出常见）与 csv（模板下载即 csv）；扩展名决定解析方式。
     *
     * @return list<list<string>>
     */
    public function readRows(string $path, ?string $extension = null): array
    {
        $ext = mb_strtolower($extension ?? pathinfo($path, PATHINFO_EXTENSION));

        if ($ext === 'csv' || $ext === 'txt') {
            return $this->readCsv($path);
        }

        return $this->readXlsx($path);
    }

    /**
     * @return list<list<string>>
     */
    protected function readCsv(string $path): array
    {
        $rows = [];

        $handle = fopen($path, 'r');
        if ($handle === false) {
            return $rows;
        }

        // 跳过 BOM（UTF-8 导出常见）
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $rows[] = array_map(fn ($cell) => (string) $cell, $row);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    protected function readXlsx(string $path): array
    {
        $rows = [];

        $reader = new XlsxReader;
        $reader->open($path);

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                /** @var Row $row */
                $cells = [];

                foreach ($row->getCells() as $cell) {
                    $value = $cell->getValue();
                    $cells[] = is_scalar($value) || $value === null ? (string) $value : '';
                }

                $rows[] = $cells;
            }

            break; // 只读第一个 sheet
        }

        $reader->close();

        return $rows;
    }
}
