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
     * @return list<list<string>>
     */
    public function readRows(string $path): array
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
