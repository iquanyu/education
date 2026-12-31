<?php

namespace App\Services\LegacyMigration;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 老仓 → 新库一次性 ETL（重构方案 §2.6；Phase 8 交付，切换后用完即删）。
 *
 * 纪律：
 * - 保留原主键（保 FK 链路），不重排 ID；
 * - 老库 NULL 交新库默认值（列默认在插入时由数据库补齐，不显式传 NULL 覆盖默认列）；
 * - 资金/课次敏感表（payments/installments/refunds/credits/ledgers）逐行直拷不换算，
 *   正确性靠 etl:verify-invariants 三不变量对账兜底；
 * - 老仓 remarks 真名扫描在 dry-run 报告中输出命中行。
 */
class LegacyMigrationService
{
    /**
     * @var array<int, array{student_id: int, name: string}> 真名扫描命中
     */
    protected array $realNameHits = [];

    /**
     * 表映射注册表（顺序即迁移顺序：先基础表后业务表，保 FK）。
     *
     * @return list<array{source: string, target: string, label: string, transform: callable(array<string, mixed>): array<string, mixed>}>
     */
    public function mappers(): array
    {
        return [
            [
                'source' => 'users',
                'target' => 'users',
                'label' => '登录账号',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'name', 'email', 'email_verified_at', 'password', 'remember_token',
                    'role', 'phone', 'two_factor_secret', 'two_factor_recovery_codes',
                    'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'schools',
                'target' => 'schools',
                'label' => '学校',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'name', 'district', 'address', 'type', 'remark', 'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'communities',
                'target' => 'communities',
                'label' => '小区',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'name', 'address', 'remark', 'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'students',
                'target' => 'students',
                'label' => '学员',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'name', 'gender', 'birth_date', 'school_id', 'grade', 'class_name',
                    'community_id', 'address', 'parent_name', 'parent_phone', 'parent_relation',
                    'source', 'referred_by_student_id', 'remark', 'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'teachers',
                'target' => 'teachers',
                'label' => '教师',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'user_id', 'name', 'phone', 'email', 'title', 'hourly_rate', 'bio',
                    'status', 'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'classrooms',
                'target' => 'classrooms',
                'label' => '教室',
                // 老仓 status enum(available/in_use/maintenance)；新仓 status string(16) 同值直拷
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'name', 'building', 'capacity', 'status', 'remark', 'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'courses',
                'target' => 'courses',
                'label' => '课程',
                // 老仓 status active/inactive → 新仓 active + is_enrollable（矩阵 #16）
                'transform' => function (array $row): array {
                    $out = $this->pick($row, [
                        'id', 'name', 'course_type', 'grade_type', 'grade', 'lesson_price',
                        'total_lessons', 'total_price', 'remark',
                        'finished_at', 'finished_by', 'created_at', 'updated_at', 'deleted_at',
                    ]);
                    $out['status'] = 'finished';
                    $out['is_enrollable'] = ($row['status'] ?? 'active') !== 'inactive';

                    return $out;
                },
            ],
            [
                'source' => 'course_classes',
                'target' => 'course_classes',
                'label' => '班级',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'course_id', 'teacher_id', 'classroom_id', 'name', 'start_time', 'end_time',
                    'max_students', 'class_dates', 'status', 'remark',
                    'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'course_class_student',
                'target' => 'enrollments',
                'label' => '报名（course_class_student → enrollments）',
                'transform' => function (array $row): array {
                    $classId = (int) $row['course_class_id'];
                    $courseId = (int) DB::connection('legacy')->table('course_classes')
                        ->where('id', $classId)->value('course_id');

                    $out = [
                        'id' => $row['id'],
                        'course_class_id' => $classId,
                        'course_id' => $courseId,
                        'student_id' => (int) $row['student_id'],
                        // dropped → dropped + dropped_at（新仓留痕字段；老库无日期，取 updated_at）
                        'status' => $row['status'] ?? 'active',
                        'payment_status' => $row['payment_status'] ?? 'pending_payment',
                        'trial_at' => $row['trial_at'] ?? null,
                        'trial_source' => $row['trial_source'] ?? null,
                        'enrolled_at' => $row['enrolled_at'] ?? null,
                        'confirmed_at' => $row['confirmed_at'] ?? null,
                        'due_date' => $row['due_date'] ?? null,
                        'remark' => $row['remark'] ?? null,
                        'created_at' => $row['created_at'],
                        'updated_at' => $row['updated_at'],
                    ];

                    // dropped 留痕：老库无退班日期，取 updated_at
                    if ($out['status'] === 'dropped') {
                        $out['dropped_at'] = $row['updated_at'] !== null
                            ? Carbon::parse($row['updated_at'])->toDateString()
                            : null;
                        $out['drop_reason'] = null;
                    }

                    return $out;
                },
            ],
            [
                'source' => 'payments',
                'target' => 'payments',
                'label' => '缴费单（资金敏感，直拷）',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'student_id', 'course_class_id', 'course_id', 'original_amount',
                    'discount_type', 'discount_value', 'discount_rule_id', 'discount_amount',
                    'final_amount', 'payment_method', 'payment_date', 'status', 'transaction_no',
                    'refunded_amount', 'billing_mode', 'package_lessons', 'lessons_purchased',
                    'lesson_unit_price', 'due_date', 'remark', 'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'payment_installments',
                'target' => 'payment_installments',
                'label' => '月缴期次（canceled_at → cancelled_at）',
                'transform' => function (array $row): array {
                    $out = $this->pick($row, [
                        'id', 'student_id', 'course_class_id', 'course_id', 'payment_id',
                        'installment_no', 'installment_count', 'package_lessons', 'lessons_credited',
                        'unit_price', 'amount', 'total_amount', 'due_date', 'status', 'paid_at',
                        'plan_opened_at', 'note', 'created_at', 'updated_at',
                    ]);
                    // 老仓拼写 canceled_at → 新仓 cancelled_at
                    $out['cancelled_at'] = $row['canceled_at'] ?? null;

                    return $out;
                },
            ],
            [
                'source' => 'payment_refunds',
                'target' => 'payment_refunds',
                'label' => '退款凭证（资金敏感，直拷）',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'payment_id', 'student_id', 'amount', 'method', 'reason',
                    'refunded_at', 'course_finish_source', 'processed_by', 'remark',
                    'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'student_course_credits',
                'target' => 'student_course_credits',
                'label' => '课次余额（课次敏感，直拷）',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'student_id', 'course_id', 'lesson_credit', 'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'student_credit_ledgers',
                'target' => 'student_credit_ledgers',
                'label' => '课次流水（课次敏感，直拷）',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'student_id', 'course_id', 'source_type', 'source_id', 'payment_id',
                    'lessons_delta', 'lesson_credit_after', 'expires_at', 'note',
                    'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'student_discounts',
                'target' => 'student_discounts',
                'label' => '学员优惠',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'student_id', 'discount_rule_id', 'start_date', 'end_date',
                    'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'discount_rules',
                'target' => 'discount_rules',
                'label' => '优惠规则',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'name', 'type', 'value', 'min_amount', 'max_uses', 'used_count',
                    'tax_base', 'is_active', 'effective_from', 'effective_to',
                    'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'attendance_records',
                'target' => 'attendance_records',
                'label' => '考勤记录',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'course_class_id', 'student_id', 'class_date', 'status', 'remark',
                    'makeup_class_id', 'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'makeup_classes',
                'target' => 'makeup_classes',
                'label' => '补课安排',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'student_id', 'original_class_id', 'makeup_class_id', 'makeup_date',
                    'status', 'remark', 'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'attendance_record_histories',
                'target' => 'attendance_record_histories',
                'label' => '考勤修正历史',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'attendance_record_id', 'old_status', 'new_status', 'changed_by',
                    'reason', 'created_at',
                ]),
            ],
        ];
    }

    /**
     * 前置校验：老库「active 且无未来课次」班级存量（有存量说明单班先结真实
     * 发生过，按原样迁移 + 警告报告，FinishClass 已建成可事后处理）。
     *
     * @return list<array{id: int, name: string, last_class_date: string|null}>
     */
    public function precheckActiveClassesWithoutFutureDates(): array
    {
        $today = Carbon::today()->toDateString();

        $rows = DB::connection('legacy')->table('course_classes')
            ->where('status', 'active')
            ->get(['id', 'name', 'class_dates']);

        $hits = [];
        foreach ($rows as $row) {
            $dates = json_decode((string) $row->class_dates, true);
            $dates = is_array($dates) ? $dates : [];
            $future = array_filter($dates, fn ($date) => is_string($date) && $date >= $today);

            if ($future === []) {
                $hits[] = [
                    'id' => (int) $row->id,
                    'name' => (string) $row->name,
                    'last_class_date' => $dates === [] ? null : (string) max($dates),
                ];
            }
        }

        return $hits;
    }

    /**
     * 3 例 students.status=finished 补写系统结课快照（老仓无快照表，新仓离校声明
     * 落在快照存在性——矩阵 #15）。快照 JSON 按新仓 StudentFinishReport 结构拼装。
     *
     * @return int 写入行数
     */
    public function backfillStudentFinishReports(): int
    {
        $finished = DB::connection('legacy')->table('students')
            ->where('status', 'finished')
            ->get();

        $written = 0;
        foreach ($finished as $student) {
            $exists = DB::table('student_finish_reports')
                ->where('student_id', $student->id)
                ->exists();

            if ($exists) {
                continue;
            }

            $enrollments = DB::table('enrollments')
                ->where('student_id', $student->id)
                ->get(['course_id', 'status', 'payment_status']);

            DB::table('student_finish_reports')->insert([
                'student_id' => $student->id,
                'finished_at' => $student->updated_at ?? now(),
                'enrollments_snapshot' => json_encode($enrollments->map(fn ($row): array => [
                    'course_id' => (int) $row->course_id,
                    'status' => (string) $row->status,
                    'payment_status' => (string) $row->payment_status,
                ])->all(), JSON_UNESCAPED_UNICODE),
                'balances_snapshot' => json_encode(
                    DB::table('student_course_credits')
                        ->where('student_id', $student->id)
                        ->get(['course_id', 'lesson_credit'])
                        ->map(fn ($row): array => [
                            'course_id' => (int) $row->course_id,
                            'lesson_credit' => (int) $row->lesson_credit,
                        ])->all(),
                    JSON_UNESCAPED_UNICODE
                ),
                'warnings_confirmed' => true,
                'finished_by' => null,
                'remark' => 'ETL 迁移补写（老仓 students.status=finished）',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $written++;
        }

        return $written;
    }

    /**
     * 老仓 remarks 真名扫描（学员/教师/缴费备注中出现其他学员姓名即命中）。
     *
     * @return list<array{student_id: int, name: string}>
     */
    public function scanRealNames(): array
    {
        if ($this->realNameHits !== []) {
            return array_values($this->realNameHits);
        }

        $names = DB::connection('legacy')->table('students')
            ->pluck('name', 'id');

        $remarkTables = ['students' => 'remark', 'payments' => 'remark', 'course_class_student' => 'remark'];

        foreach ($remarkTables as $table => $column) {
            $rows = DB::connection('legacy')->table($table)
                ->whereNotNull($column)
                ->where($column, '!=', '')
                ->get(['id', $column]);

            foreach ($rows as $row) {
                $remark = (string) $row->{$column};
                foreach ($names as $studentId => $name) {
                    if ($name !== '' && mb_strpos($remark, (string) $name) !== false) {
                        $this->realNameHits[] = [
                            'student_id' => (int) $studentId,
                            'name' => (string) $name,
                        ];

                        break;
                    }
                }
            }
        }

        return $this->realNameHits;
    }

    /**
     * @return array<string, int> 表 => 行数
     */
    public function dryRun(): array
    {
        $report = [];
        foreach ($this->mappers() as $mapper) {
            $report[$mapper['label']] = DB::connection('legacy')
                ->table($mapper['source'])
                ->count();
        }

        return $report;
    }

    /**
     * 全量执行（事务按表包裹；外层不包单事务——19 表全量单事务对生产库过大）。
     *
     * @return array<string, int> 表 => 写入行数
     */
    public function run(): array
    {
        $written = [];
        foreach ($this->mappers() as $mapper) {
            $written[$mapper['label']] = $this->runMapper($mapper);
        }

        return $written;
    }

    /**
     * @param  array{source: string, target: string, label: string, transform: callable}  $mapper
     */
    protected function runMapper(array $mapper): int
    {
        $rows = DB::connection('legacy')->table($mapper['source'])->get()->all();
        $count = 0;

        DB::transaction(function () use ($mapper, $rows, &$count): void {
            $payload = [];
            foreach ($rows as $row) {
                $payload[] = ($mapper['transform'])((array) $row);
            }

            foreach (array_chunk($payload, 200) as $chunk) {
                DB::table($mapper['target'])->insert($chunk);
                $count += count($chunk);
            }
        });

        return $count;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    protected function pick(array $row, array $columns): array
    {
        $out = [];
        foreach ($columns as $column) {
            if (array_key_exists($column, $row)) {
                $out[$column] = $row[$column];
            }
        }

        return $out;
    }
}
