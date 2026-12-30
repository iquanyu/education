<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;

/**
 * 生产镜像数据装载（database/seeders/production/ 数据文件 → 库表）。
 *
 * 数据自线上库导出（2026-12-30），脱敏：学员姓名虚构、手机号换演示号；
 * 金额/日期/课次/状态全部保真。保留原表主键（FK 关系完整），
 * 只可在空库上运行（migrate:fresh --seed）。
 */
trait LoadsProductionData
{
    /**
     * @return list<array<string, mixed>>
     */
    protected function production(string $name): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = require database_path("seeders/production/{$name}.php");

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $skip  丢弃的列（新仓已删除的老仓字段）
     */
    protected function insertRows(string $table, array $rows, array $skip = []): void
    {
        foreach ($rows as $row) {
            foreach ($skip as $column) {
                unset($row[$column]);
            }

            // NULL 值剔除，交由库默认值兜底（老仓可空列 → 新仓常有默认值）
            $row = array_filter($row, fn ($value) => $value !== null);

            DB::table($table)->insert($row);
        }
    }

    /**
     * 已有数据时跳过（镜像数据只允许在空库上灌一次）。
     */
    protected function alreadySeeded(string $table): bool
    {
        return DB::table($table)->exists();
    }
}
