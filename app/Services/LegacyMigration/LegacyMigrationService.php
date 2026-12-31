<?php

namespace App\Services\LegacyMigration;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
                // 真实数据有 email 为空的老账号（如仅手机号建的老师）：
                // 合成 email 兜底（users.email NOT NULL 唯一）；email_verified_at 空
                // 则回填创建时间——新仓 admin 路由全走 verified 中间件，空值登录即 403。
                'transform' => fn (array $row): array => [
                    ...$this->pick($row, [
                        'id', 'name', 'email', 'email_verified_at', 'password', 'remember_token',
                        'role', 'phone', 'two_factor_secret', 'two_factor_recovery_codes',
                        'created_at', 'updated_at',
                    ]),
                    'email' => $row['email'] !== null && $row['email'] !== ''
                        ? $row['email']
                        : 'user'.$row['id'].'@legacy.local',
                    'email_verified_at' => $row['email_verified_at']
                        ?? $row['created_at'] ?? now(),
                ],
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
                    'id', 'name', 'building', 'floor', 'capacity', 'facilities', 'status', 'remark',
                    'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'courses',
                'target' => 'courses',
                'label' => '课程',
                // 老仓 status active/inactive → 新仓 active + is_enrollable（矩阵 #16）；
                // 老仓 finished → 新仓 finished（Phase 7 已有课程结课，老仓同款）
                'transform' => function (array $row): array {
                    $out = $this->pick($row, [
                        'id', 'name', 'course_type', 'grade_type', 'grade', 'lesson_price',
                        'total_lessons', 'total_price', 'remark',
                        'finished_at', 'finished_by', 'created_at', 'updated_at', 'deleted_at',
                    ]);
                    $out['status'] = ($row['status'] ?? 'active') === 'finished' ? 'finished' : 'active';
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
                    $courseId = $this->courseIdByClass($classId);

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
                'source' => 'student_discounts',
                'target' => 'student_discounts',
                'label' => '学员优惠',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'student_id', 'course_class_id', 'discount_type', 'discount_value',
                    'discount_note', 'start_date', 'end_date', 'is_active',
                    'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'discount_rules',
                'target' => 'discount_rules',
                'label' => '优惠规则',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'name', 'discount_type', 'discount_value', 'tax_base', 'scope',
                    'scope_id', 'max_usage', 'used_count', 'start_date', 'end_date', 'is_active',
                    'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'payments',
                'target' => 'payments',
                'label' => '缴费单（资金敏感，直拷 + 补 course_id）',
                'transform' => function (array $row): array {
                    $out = $this->pick($row, [
                        'id', 'student_id', 'course_class_id', 'package_lessons', 'lessons_purchased',
                        'lessons_credited', 'unit_price', 'original_amount', 'discount_rule_id',
                        'discount_type', 'discount_value', 'discount_amount', 'final_amount',
                        'refunded_amount', 'payment_method', 'transaction_no', 'payment_date',
                        'due_date', 'status', 'billing_mode', 'remark', 'created_by', 'updated_by',
                        'remark', 'created_at', 'updated_at',
                    ]);
                    $out['course_id'] = $this->courseIdByClass((int) $row['course_class_id']);

                    return $out;
                },
            ],
            [
                'source' => 'payment_installments',
                'target' => 'payment_installments',
                'label' => '月缴期次（canceled_at → cancelled_at）',
                'transform' => function (array $row): array {
                    $out = $this->pick($row, [
                        'id', 'student_id', 'course_class_id', 'payment_id',
                        'installment_no', 'installment_count', 'package_lessons', 'lessons_credited',
                        'unit_price', 'amount', 'total_amount', 'due_date', 'status', 'paid_at',
                        'plan_opened_at', 'note', 'created_at', 'updated_at',
                    ]);
                    // 老仓拼写 canceled_at → 新仓 cancelled_at；补 course_id
                    $out['cancelled_at'] = $row['canceled_at'] ?? null;
                    $out['course_id'] = $this->courseIdByClass((int) $row['course_class_id']);

                    return $out;
                },
            ],
            [
                'source' => 'payment_refunds',
                'target' => 'payment_refunds',
                'label' => '退款凭证（资金敏感，直拷）',
                'transform' => function (array $row): array {
                    $out = $this->pick($row, [
                        'id', 'voucher_no', 'payment_id', 'source_type', 'course_finish_balance_id',
                        'student_id', 'course_class_id', 'amount', 'refundable_lessons',
                        'consumed_lessons', 'refund_method', 'refund_date', 'remove_from_class',
                        'remark', 'created_by', 'created_at', 'updated_at',
                    ]);
                    $out['course_id'] = $row['course_class_id'] !== null
                        ? $this->courseIdByClass((int) $row['course_class_id'])
                        : $this->paymentCourseId((int) $row['payment_id']);

                    return $out;
                },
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
                'source' => 'attendance_records',
                'target' => 'attendance_records',
                'label' => '考勤记录',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'course_class_id', 'student_id', 'class_date', 'status', 'check_in_time',
                    'remark', 'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'student_credit_ledgers',
                'target' => 'student_credit_ledgers',
                'label' => '课次流水（课次敏感，直拷）',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'student_id', 'course_id', 'course_class_id', 'payment_id', 'attendance_id',
                    'type', 'lessons_delta', 'remark', 'expires_at', 'source_ledger_id', 'created_by',
                    'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'makeup_classes',
                'target' => 'makeup_classes',
                'label' => '补课安排',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'student_id', 'original_class_id', 'original_date', 'makeup_class_id',
                    'makeup_date', 'status', 'remark', 'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'attendance_record_histories',
                'target' => 'attendance_record_histories',
                'label' => '考勤修正历史',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'attendance_record_id', 'student_id', 'course_class_id', 'class_date',
                    'from_status', 'to_status', 'remark', 'changed_by', 'created_at',
                ]),
            ],
            [
                'source' => 'exams',
                'target' => 'exams',
                'label' => '考试',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'name', 'exam_date', 'exam_type', 'created_at', 'updated_at', 'deleted_at',
                ]),
            ],
            [
                'source' => 'exam_results',
                'target' => 'exam_results',
                'label' => '考试成绩',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'exam_id', 'student_id', 'course_class_id', 'score', 'total_score',
                    'remark', 'trend', 'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'exam_essay_topics',
                'target' => 'exam_essay_topics',
                'label' => '考试作文题',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'exam_id', 'school_id', 'grade', 'topic', 'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'exam_skill_categories',
                'target' => 'exam_skill_categories',
                'label' => '考试知识点分类',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'name', 'sort', 'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'exam_skill_items',
                'target' => 'exam_skill_items',
                'label' => '考试知识点',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'exam_skill_category_id', 'name', 'sort', 'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'exam_skill_item_grade',
                'target' => 'exam_skill_item_grades',
                'label' => '知识点年级关联（表名单复数归一）',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'exam_skill_item_id', 'grade', 'created_at', 'updated_at',
                ]),
            ],
            [
                'source' => 'exam_exam_skill_item',
                'target' => 'exam_exam_skill_item',
                'label' => '考试知识点挂载',
                'transform' => fn (array $row): array => $this->pick($row, [
                    'id', 'exam_id', 'exam_skill_item_id', 'grade', 'created_at', 'updated_at',
                ]),
            ],
        ];
    }

    /**
     * class → course 反查（全库一次加载缓存）。
     *
     * @var array<int, int>|null
     */
    protected ?array $courseIdByClassCache = null;

    protected function courseIdByClass(int $classId): int
    {
        if ($this->courseIdByClassCache === null) {
            $this->courseIdByClassCache = [];
            foreach (DB::connection('legacy')->table('course_classes')->get(['id', 'course_id']) as $row) {
                $this->courseIdByClassCache[(int) $row->id] = (int) $row->course_id;
            }
        }

        return $this->courseIdByClassCache[$classId] ?? 1;
    }

    protected function paymentCourseId(int $paymentId): ?int
    {
        $classId = DB::connection('legacy')->table('payments')
            ->where('id', $paymentId)
            ->value('course_class_id');

        if ($classId === null) {
            return null;
        }

        return $this->courseIdByClass((int) $classId);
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
                'warnings_confirmed' => json_encode([], JSON_UNESCAPED_UNICODE),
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

            if ($payload === []) {
                return;
            }

            // 行间键集归一（transform 按状态补列时行可能缺键，批插需一致）
            /** @var list<string> $columns */
            $columns = array_values(array_intersect(
                array_map('strval', array_unique(array_merge(...array_map('array_keys', $payload)))),
                $this->targetColumns($mapper['target']),
            ));
            $payload = array_map(function (array $row) use ($columns): array {
                foreach ($columns as $column) {
                    $row[$column] ??= null;
                }

                return $row;
            }, $payload);

            // NOT NULL 且有默认值的列：全为 NULL 时剔除整列交库默认（方案 §2.6「NULL 剔除交库默认」）
            $columns = array_values(array_filter(
                $columns,
                function (string $column) use ($payload, $mapper): bool {
                    $allNull = collect($payload)->every(fn (array $row): bool => $row[$column] === null);
                    if (! $allNull) {
                        return true;
                    }

                    return $this->targetColumnNullable($mapper['target'], $column);
                },
            ));

            // 真实数据的部分行 NULL：NOT NULL 无默认的列按列类型填底值
            // （如 payments.discount_value 在 discount_type=none 行上是 NULL）
            $fillers = $this->notNullFillers($mapper['target'], $columns);
            if ($fillers !== []) {
                $payload = array_map(function (array $row) use ($fillers): array {
                    foreach ($fillers as $column => $value) {
                        if ($row[$column] === null) {
                            $row[$column] = $value;
                        }
                    }

                    return $row;
                }, $payload);
            }

            $payload = array_map(fn (array $row): array => collect($row)->only($columns)->all(), $payload);

            foreach (array_chunk($payload, 200) as $chunk) {
                DB::table($mapper['target'])->insert($chunk);
                $count += count($chunk);
            }
        });

        return $count;
    }

    /**
     * 目标表列清单（transform 白名单与目标 schema 的交集判定用）。
     *
     * @return list<string>
     */
    protected function targetColumns(string $table): array
    {
        static $cache = [];

        if (! array_key_exists($table, $cache)) {
            $cache[$table] = array_column(Schema::getColumns($table), 'name');
        }

        return $cache[$table];
    }

    /**
     * 目标列是否可空（NULL 可落库）——不可空且全 NULL 的列交库默认前先要知道这个。
     */
    /**
     * 目标表中 NOT NULL 且无默认值的列 → 按类型取底值（数字 0 / 字符串 ''）。
     * 只对出现在迁移列集里的列生效；有默认值的列交库默认处理不在此列。
     *
     * @param  list<string>  $columns
     * @return array<string, int|string>
     */
    protected function notNullFillers(string $table, array $columns): array
    {
        $fillers = [];

        foreach (Schema::getColumns($table) as $definition) {
            $name = (string) $definition['name'];

            if (! in_array($name, $columns, true)) {
                continue;
            }

            if ($definition['nullable']) {
                continue;
            }

            // 有默认值用默认；无默认按类型取底值（部分行 NULL 时
            // 批插带列名无法落库默认——MySQL 显式 NULL 即违约）
            $default = $definition['default'];
            if ($default !== null && $default !== '') {
                $fillers[$name] = $default;

                continue;
            }

            $type = strtolower((string) $definition['type']);

            if (str_contains($type, 'int') || str_contains($type, 'decimal')
                || str_contains($type, 'numeric') || str_contains($type, 'float')
                || str_contains($type, 'double')) {
                $fillers[$name] = 0;
            } elseif (str_contains($type, 'char') || str_contains($type, 'text')
                || str_contains($type, 'enum')) {
                $fillers[$name] = '';
            }
            // 时间/其它类型不填——交上游 transform 或让它报错暴露
        }

        return $fillers;
    }

    protected function targetColumnNullable(string $table, string $column): bool
    {
        static $cache = [];

        $key = $table.'.'.$column;
        if (! array_key_exists($key, $cache)) {
            $info = collect(Schema::getColumns($table))
                ->firstWhere('name', $column);
            $cache[$key] = $info === null ? true : (bool) $info['nullable'];
        }

        return $cache[$key];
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
