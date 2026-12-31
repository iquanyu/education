<?php

namespace App\Console\Commands;

use App\Services\LegacyMigration\LegacyMigrationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 老仓 → 新库一次性迁移命令（Phase 8 交付；切换完成后本目录用完即删）。
 *
 * 用法：
 *   php artisan migrate:legacy --dry-run   # 预检 + 各表行数报告，不写库
 *   php artisan migrate:legacy             # 全量迁移（前置校验有警告需 --force 才继续）
 *   php artisan migrate:legacy --fresh     # 先清空新库目标表再迁（演练用）
 */
class MigrateLegacy extends Command
{
    protected $signature = 'migrate:legacy
        {--dry-run : 仅预览各表行数与前置校验报告，不写库}
        {--fresh : 迁移前清空新库目标表（演练用；生产切换勿用）}
        {--force : 前置校验存在警告时仍然继续}';

    protected $description = 'Migrate legacy production database into this app (one-shot, Phase 8)';

    public function handle(LegacyMigrationService $migration): int
    {
        $dryRun = (bool) $this->option('dry-run');

        // 前置校验：active 且无未来课次的班级存量（警告而非阻断，按原样迁移）
        $staleClasses = $migration->precheckActiveClassesWithoutFutureDates();
        if ($staleClasses !== []) {
            $this->warn('老库存在 active 且无未来课次的班级（将按原样迁移，可事后用班级结课收口）：');
            $this->table(['班级ID', '名称', '最后一课'], array_map(fn (array $row): array => [
                $row['id'], $row['name'], $row['last_class_date'] ?? '—',
            ], $staleClasses));

            if (! $dryRun && ! $this->option('force')) {
                $this->error('加 --force 确认按原样迁移，或先在老库处理后再跑');

                return self::FAILURE;
            }
        }

        if ($dryRun) {
            $this->info('—— 各表行数预览 ——');
            $report = $migration->dryRun();
            $this->table(['表', '行数'], array_map(
                fn (string $label, int $count): array => [$label, (string) $count],
                array_keys($report),
                $report,
            ));

            $names = $migration->scanRealNames();
            $this->info('—— 真名扫描：'.count($names).' 处命中 ——');

            return self::SUCCESS;
        }

        if ($this->option('fresh')) {
            $this->warn('清空新库目标表（--fresh 演练模式）');
            // FK 依赖表须先清（MySQL 1701：被引用表不可先 truncate）；按驱动关外键检查
            $sqlite = DB::connection()->getDriverName() === 'sqlite';
            if (! $sqlite) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            }
            try {
                if ($sqlite) {
                    DB::statement('PRAGMA foreign_keys = OFF');
                }
                foreach (array_reverse($migration->mappers()) as $mapper) {
                    DB::table($mapper['target'])->truncate();
                }
                DB::table('student_finish_reports')->truncate();
            } finally {
                DB::statement($sqlite ? 'PRAGMA foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 1');
            }
        }

        $this->info('—— 开始迁移 ——');
        $written = $migration->run();

        foreach ($written as $label => $count) {
            $this->line("  {$label}: {$count} 行");
        }

        $snapshots = $migration->backfillStudentFinishReports();
        $this->info("补写系统结课快照：{$snapshots} 条");

        $names = $migration->scanRealNames();
        if ($names !== []) {
            $this->warn('真名扫描命中 '.count($names).' 处（remarks 中出现学员姓名，切换前人工核查）：');
            foreach (array_slice($names, 0, 20) as $hit) {
                $this->line("  学员#{$hit['student_id']} {$hit['name']}");
            }
        }

        $this->info('迁移完成。跑 php artisan etl:verify-invariants 对账，差异非零不得切换。');

        return self::SUCCESS;
    }
}
