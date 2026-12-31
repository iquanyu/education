<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * 建 sqlite 老库 fixture（老仓 schema 边界样例）。
 */
function etlBuildLegacyFixture(string $path): void
{
    File::ensureDirectoryExists(dirname($path));
    if (File::exists($path)) {
        File::delete($path);
    }
    touch($path);

    config(['database.connections.legacy.driver' => 'sqlite', 'database.connections.legacy.database' => $path]);
    DB::purge('legacy');
    $schema = DB::connection('legacy');

    $schema->statement('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, phone TEXT, email TEXT UNIQUE, email_verified_at TEXT, password TEXT, role TEXT, two_factor_secret TEXT, two_factor_recovery_codes TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE schools (id INTEGER PRIMARY KEY, name TEXT, type TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE communities (id INTEGER PRIMARY KEY, name TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE students (id INTEGER PRIMARY KEY, name TEXT, gender TEXT, birth_date TEXT, school_id INTEGER, grade TEXT, class_name TEXT, community_id INTEGER, address TEXT, parent_name TEXT, parent_phone TEXT, parent_relation TEXT, source TEXT, referred_by_student_id INTEGER, remark TEXT, status TEXT DEFAULT \'active\', lesson_credit INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE teachers (id INTEGER PRIMARY KEY, user_id INTEGER, name TEXT, email TEXT, status TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE classrooms (id INTEGER PRIMARY KEY, name TEXT, building TEXT, floor TEXT, capacity INTEGER, facilities TEXT, status TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE courses (id INTEGER PRIMARY KEY, name TEXT, course_type TEXT, grade_type TEXT, grade TEXT, total_lessons INTEGER, lesson_duration INTEGER, lesson_price REAL, total_price REAL, status TEXT, description TEXT, remark TEXT, finished_at TEXT, finished_by INTEGER, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE course_classes (id INTEGER PRIMARY KEY, course_id INTEGER, teacher_id INTEGER, classroom_id INTEGER, name TEXT, start_time TEXT, end_time TEXT, max_students INTEGER, class_dates TEXT, excluded_dates TEXT, status TEXT, remark TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE course_class_student (id INTEGER PRIMARY KEY, course_class_id INTEGER, student_id INTEGER, enrolled_at TEXT, status TEXT DEFAULT \'active\', payment_status TEXT DEFAULT \'trial\', due_date TEXT, confirmed_at TEXT, trial_at TEXT, trial_source TEXT, remark TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE payments (id INTEGER PRIMARY KEY, student_id INTEGER, course_class_id INTEGER, package_lessons INTEGER, lessons_purchased INTEGER, lessons_credited INTEGER, unit_price REAL, original_amount REAL, discount_rule_id INTEGER, discount_type TEXT, discount_value REAL, discount_amount REAL, final_amount REAL, refunded_amount REAL, payment_method TEXT, transaction_no TEXT, payment_date TEXT, due_date TEXT, status TEXT, billing_mode TEXT, remark TEXT, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE payment_installments (id INTEGER PRIMARY KEY, student_id INTEGER, course_class_id INTEGER, payment_id INTEGER, installment_no INTEGER, installment_count INTEGER, package_lessons INTEGER, lessons_credited INTEGER, unit_price REAL, amount REAL, total_amount REAL, due_date TEXT, status TEXT, paid_at TEXT, plan_opened_at TEXT, canceled_at TEXT, note TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE payment_refunds (id INTEGER PRIMARY KEY, voucher_no TEXT, payment_id INTEGER, source_type TEXT, course_finish_balance_id INTEGER, student_id INTEGER, course_class_id INTEGER, amount REAL, refundable_lessons INTEGER, consumed_lessons INTEGER, refund_method TEXT, refund_date TEXT, remove_from_class TEXT, remark TEXT, created_by INTEGER, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE student_course_credits (id INTEGER PRIMARY KEY, student_id INTEGER, course_id INTEGER, lesson_credit INTEGER, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE student_credit_ledgers (id INTEGER PRIMARY KEY, student_id INTEGER, type TEXT, lessons_delta INTEGER, course_class_id INTEGER, course_id INTEGER, payment_id INTEGER, attendance_id INTEGER, remark TEXT, expires_at TEXT, source_ledger_id INTEGER, created_by INTEGER, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE student_discounts (id INTEGER PRIMARY KEY, student_id INTEGER, course_class_id INTEGER, discount_type TEXT, discount_value REAL, tax_base TEXT, discount_note TEXT, start_date TEXT, end_date TEXT, is_active INTEGER, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE discount_rules (id INTEGER PRIMARY KEY, name TEXT, discount_type TEXT, discount_value REAL, tax_base TEXT, description TEXT, scope TEXT, scope_id INTEGER, max_usage INTEGER, used_count INTEGER, start_date TEXT, end_date TEXT, is_active INTEGER, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE attendance_records (id INTEGER PRIMARY KEY, student_id INTEGER, course_class_id INTEGER, class_date TEXT, status TEXT, check_in_time TEXT, remark TEXT, makeup_class_id INTEGER, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE makeup_classes (id INTEGER PRIMARY KEY, student_id INTEGER, original_class_id INTEGER, original_date TEXT, makeup_class_id INTEGER, makeup_date TEXT, status TEXT, remark TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE attendance_record_histories (id INTEGER PRIMARY KEY, attendance_record_id INTEGER, student_id INTEGER, course_class_id INTEGER, class_date TEXT, from_status TEXT, to_status TEXT, remark TEXT, changed_by INTEGER, created_at TEXT)');

    $now = '2026-12-01 10:00:00';

    $schema->table('users')->insert([
        ['id' => 1, 'name' => '管理员', 'phone' => '13100000001', 'email' => 'admin@legacy.test', 'email_verified_at' => $now, 'password' => 'x', 'role' => 'admin', 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'name' => '教师', 'phone' => '13100000002', 'email' => 'teacher@legacy.test', 'email_verified_at' => $now, 'password' => 'x', 'role' => 'teacher', 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('schools')->insert(['id' => 1, 'name' => '老仓一小', 'type' => 'primary', 'created_at' => $now, 'updated_at' => $now]);
    $schema->table('communities')->insert(['id' => 1, 'name' => '老仓小区', 'created_at' => $now, 'updated_at' => $now]);
    // 边界：status=finished（补系统快照）/ active / suspended（0 使用已删字段）
    $schema->table('students')->insert([
        ['id' => 1, 'name' => '在读学员', 'gender' => 'male', 'birth_date' => null, 'school_id' => 1, 'grade' => '五年级', 'class_name' => null, 'community_id' => 1, 'address' => null, 'parent_name' => '家长甲', 'parent_phone' => '13800000001', 'parent_relation' => 'father', 'source' => 'referral', 'referred_by_student_id' => null, 'remark' => null, 'status' => 'active', 'lesson_credit' => 8, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'name' => '离校学员', 'gender' => 'female', 'birth_date' => null, 'school_id' => 1, 'grade' => '五年级', 'class_name' => null, 'community_id' => null, 'address' => null, 'parent_name' => '家长乙', 'parent_phone' => '13800000002', 'parent_relation' => 'mother', 'source' => 'other', 'referred_by_student_id' => null, 'remark' => null, 'status' => 'finished', 'lesson_credit' => 0, 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('teachers')->insert(['id' => 1, 'user_id' => 2, 'name' => '老仓教师', 'email' => 'teacher@legacy.test', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    $schema->table('classrooms')->insert(['id' => 1, 'name' => '老仓教室', 'building' => '1', 'floor' => '2', 'capacity' => 20, 'facilities' => '[]', 'status' => 'in_use', 'created_at' => $now, 'updated_at' => $now]);
    // 边界：inactive → is_enrollable=false / active 直拷
    $schema->table('courses')->insert([
        ['id' => 1, 'name' => '在招课程', 'course_type' => 'spring_autumn', 'grade_type' => 'general', 'total_lessons' => 35, 'lesson_duration' => 90, 'lesson_price' => 40, 'total_price' => 1400, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'name' => '停招课程', 'course_type' => 'winter_summer', 'grade_type' => 'specific', 'total_lessons' => 20, 'lesson_duration' => 90, 'lesson_price' => 50, 'total_price' => 1000, 'status' => 'inactive', 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('course_classes')->insert([
        ['id' => 1, 'course_id' => 1, 'teacher_id' => 1, 'classroom_id' => 1, 'name' => '老仓班', 'start_time' => '09:00', 'end_time' => '10:30', 'max_students' => 20, 'class_dates' => '["2026-11-01","2026-11-08"]', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
    ]);
    // 边界：dropped 留痕 / trial 试听 / finished
    $schema->table('course_class_student')->insert([
        ['id' => 1, 'course_class_id' => 1, 'student_id' => 1, 'enrolled_at' => '2026-10-01', 'status' => 'active', 'payment_status' => 'paid', 'due_date' => null, 'confirmed_at' => '2026-10-01', 'trial_at' => null, 'trial_source' => null, 'remark' => null, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'course_class_id' => 1, 'student_id' => 2, 'enrolled_at' => '2026-09-01', 'status' => 'dropped', 'payment_status' => 'overdue', 'due_date' => '2026-10-31', 'confirmed_at' => null, 'trial_at' => null, 'trial_source' => null, 'remark' => '老仓退班备注', 'created_at' => $now, 'updated_at' => '2026-10-20 08:00:00'],
    ]);
    // 边界：paid + pending 各一
    $schema->table('payments')->insert([
        ['id' => 1, 'student_id' => 1, 'course_class_id' => 1, 'package_lessons' => 35, 'lessons_purchased' => 35, 'lessons_credited' => 0, 'unit_price' => 40, 'original_amount' => 1400, 'discount_rule_id' => null, 'discount_type' => 'none', 'discount_value' => 0, 'discount_amount' => 0, 'final_amount' => 1400, 'refunded_amount' => 0, 'payment_method' => 'cash', 'transaction_no' => null, 'payment_date' => '2026-10-01', 'due_date' => null, 'status' => 'paid', 'billing_mode' => 'full', 'remark' => null, 'created_by' => null, 'updated_by' => null, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'student_id' => 2, 'course_class_id' => 1, 'package_lessons' => 0, 'lessons_purchased' => 0, 'lessons_credited' => 0, 'unit_price' => 40, 'original_amount' => 320, 'discount_rule_id' => null, 'discount_type' => 'none', 'discount_value' => 0, 'discount_amount' => 0, 'final_amount' => 320, 'refunded_amount' => 0, 'payment_method' => 'wechat', 'transaction_no' => null, 'payment_date' => '2026-10-05', 'due_date' => '2026-10-31', 'status' => 'pending', 'billing_mode' => 'installment', 'remark' => null, 'created_by' => null, 'updated_by' => null, 'created_at' => $now, 'updated_at' => $now],
    ]);
    // 边界：canceled_at 拼写
    $schema->table('payment_installments')->insert([
        ['id' => 1, 'student_id' => 2, 'course_class_id' => 1, 'payment_id' => null, 'installment_no' => 1, 'installment_count' => 4, 'package_lessons' => 0, 'lessons_credited' => 6, 'unit_price' => 40, 'amount' => 240, 'total_amount' => 960, 'due_date' => '2026-10-31', 'status' => 'pending', 'paid_at' => null, 'plan_opened_at' => '2026-10-01 09:00:00', 'canceled_at' => null, 'note' => '第 1/4 月月缴', 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'student_id' => 2, 'course_class_id' => 1, 'payment_id' => null, 'installment_no' => 2, 'installment_count' => 4, 'package_lessons' => 0, 'lessons_credited' => 0, 'unit_price' => 40, 'amount' => 240, 'total_amount' => 960, 'due_date' => '2026-11-30', 'status' => 'cancelled', 'paid_at' => null, 'plan_opened_at' => '2026-10-01 09:00:00', 'canceled_at' => '2026-11-20 09:00:00', 'note' => '第 2/4 月月缴', 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('payment_refunds')->insert([
        ['id' => 1, 'voucher_no' => 'R-001', 'payment_id' => 1, 'source_type' => 'payment', 'student_id' => 1, 'course_class_id' => 1, 'amount' => 120, 'refundable_lessons' => 3, 'consumed_lessons' => 0, 'refund_method' => 'cash', 'refund_date' => '2026-11-01', 'remove_from_class' => 0, 'remark' => '部分退费', 'created_at' => $now, 'updated_at' => $now],
    ]);
    // 边界：负余额欠课（lesson_credit 负 + 流水合计一致）
    $schema->table('student_course_credits')->insert([
        ['id' => 1, 'student_id' => 1, 'course_id' => 1, 'lesson_credit' => 8, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'student_id' => 2, 'course_id' => 1, 'lesson_credit' => -2, 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('student_credit_ledgers')->insert([
        ['id' => 1, 'student_id' => 1, 'type' => 'purchase', 'lessons_delta' => 12, 'course_class_id' => 1, 'course_id' => 1, 'payment_id' => 1, 'attendance_id' => null, 'remark' => null, 'expires_at' => null, 'source_ledger_id' => null, 'created_by' => null, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'student_id' => 1, 'type' => 'consume', 'lessons_delta' => -4, 'course_class_id' => 1, 'course_id' => 1, 'payment_id' => null, 'attendance_id' => 1, 'remark' => null, 'expires_at' => null, 'source_ledger_id' => null, 'created_by' => null, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 3, 'student_id' => 2, 'type' => 'opening', 'lessons_delta' => 0, 'course_class_id' => 1, 'course_id' => 1, 'payment_id' => null, 'attendance_id' => null, 'remark' => null, 'expires_at' => null, 'source_ledger_id' => null, 'created_by' => null, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 4, 'student_id' => 2, 'type' => 'consume', 'lessons_delta' => -2, 'course_class_id' => 1, 'course_id' => 1, 'payment_id' => null, 'attendance_id' => 3, 'remark' => null, 'expires_at' => null, 'source_ledger_id' => null, 'created_by' => null, 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('student_discounts')->insert([
        ['id' => 1, 'student_id' => 1, 'course_class_id' => null, 'discount_type' => 'fixed', 'discount_value' => 700, 'tax_base' => 'receivable', 'discount_note' => '老仓优惠', 'start_date' => null, 'end_date' => null, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('discount_rules')->insert([
        ['id' => 1, 'name' => '教师子弟', 'discount_type' => 'fixed', 'discount_value' => 400, 'tax_base' => 'receivable', 'description' => '老仓描述（新仓无此列）', 'scope' => 'global', 'scope_id' => null, 'max_usage' => null, 'used_count' => 0, 'start_date' => null, 'end_date' => null, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
    ]);
    // 边界：各状态考勤
    $schema->table('attendance_records')->insert([
        ['id' => 1, 'student_id' => 1, 'course_class_id' => 1, 'class_date' => '2026-11-01', 'status' => 'present', 'check_in_time' => '09:01:00', 'remark' => null, 'makeup_class_id' => null, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 2, 'student_id' => 1, 'course_class_id' => 1, 'class_date' => '2026-11-08', 'status' => 'leave', 'check_in_time' => null, 'remark' => '病假', 'makeup_class_id' => null, 'created_at' => $now, 'updated_at' => $now],
        ['id' => 3, 'student_id' => 2, 'course_class_id' => 1, 'class_date' => '2026-11-01', 'status' => 'present', 'check_in_time' => null, 'remark' => null, 'makeup_class_id' => null, 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('makeup_classes')->insert([
        ['id' => 1, 'student_id' => 1, 'original_class_id' => 1, 'original_date' => '2026-11-08', 'makeup_class_id' => 1, 'makeup_date' => '2026-11-15', 'status' => 'completed', 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('attendance_record_histories')->insert([
        ['id' => 1, 'attendance_record_id' => 2, 'student_id' => 1, 'course_class_id' => 1, 'class_date' => '2026-11-08', 'from_status' => null, 'to_status' => 'leave', 'remark' => '补录', 'changed_by' => 1, 'created_at' => $now],
    ]);

    // 考试六表（老仓 Phase 5 期建，两仓 schema 1:1）
    $schema->statement('CREATE TABLE exams (id INTEGER PRIMARY KEY, name TEXT, exam_date TEXT, exam_type TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE exam_results (id INTEGER PRIMARY KEY, exam_id INTEGER, student_id INTEGER, course_class_id INTEGER, score REAL, total_score REAL, remark TEXT, trend TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE exam_essay_topics (id INTEGER PRIMARY KEY, exam_id INTEGER, school_id INTEGER, grade TEXT, topic TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE exam_skill_categories (id INTEGER PRIMARY KEY, name TEXT, sort INTEGER, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE exam_skill_items (id INTEGER PRIMARY KEY, exam_skill_category_id INTEGER, name TEXT, sort INTEGER, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE exam_skill_item_grade (id INTEGER PRIMARY KEY, exam_skill_item_id INTEGER, grade TEXT, created_at TEXT, updated_at TEXT)');
    $schema->statement('CREATE TABLE exam_exam_skill_item (id INTEGER PRIMARY KEY, exam_id INTEGER, exam_skill_item_id INTEGER, grade TEXT, created_at TEXT, updated_at TEXT)');

    $schema->table('exams')->insert([
        ['id' => 1, 'name' => '老仓月考', 'exam_date' => '2026-11-15', 'exam_type' => 'monthly', 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('exam_results')->insert([
        ['id' => 1, 'exam_id' => 1, 'student_id' => 1, 'course_class_id' => 1, 'score' => 88, 'total_score' => 100, 'remark' => null, 'trend' => 'up', 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('exam_essay_topics')->insert([
        ['id' => 1, 'exam_id' => 1, 'school_id' => 1, 'grade' => '五年级', 'topic' => '老仓作文题', 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('exam_skill_categories')->insert([
        ['id' => 1, 'name' => '老仓分类', 'sort' => 0, 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('exam_skill_items')->insert([
        ['id' => 1, 'exam_skill_category_id' => 1, 'name' => '老仓知识点', 'sort' => 0, 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('exam_skill_item_grade')->insert([
        ['id' => 1, 'exam_skill_item_id' => 1, 'grade' => '五年级', 'created_at' => $now, 'updated_at' => $now],
    ]);
    $schema->table('exam_exam_skill_item')->insert([
        ['id' => 1, 'exam_id' => 1, 'exam_skill_item_id' => 1, 'grade' => '五年级', 'created_at' => $now, 'updated_at' => $now],
    ]);
}

beforeEach(function () {
    $this->legacyPath = storage_path('app/test-legacy-'.str()->random(8).'.sqlite');
    etlBuildLegacyFixture($this->legacyPath);
});

afterEach(function () {
    if (isset($this->legacyPath) && File::exists($this->legacyPath)) {
        File::delete($this->legacyPath);
    }
});

test('dry run reports row counts without writing', function () {
    $this->artisan('migrate:legacy', ['--dry-run' => true])
        ->assertSuccessful();

    expect(DB::table('students')->count())->toBe(0)
        ->and(DB::table('payments')->count())->toBe(0);
});

test('etl migrates all tables with conversions and passes invariants', function () {
    $this->artisan('migrate:legacy', ['--force' => true])
        ->assertSuccessful();

    // 保留原主键 + 行数
    expect(DB::table('users')->count())->toBe(2)
        ->and(DB::table('students')->count())->toBe(2)
        ->and(DB::table('enrollments')->count())->toBe(2)
        ->and(DB::table('payments')->count())->toBe(2);

    // course_class_student → enrollments：course_id 反查 + dropped 留痕
    $dropped = DB::table('enrollments')->where('id', 2)->first();
    expect((int) $dropped->course_id)->toBe(1)
        ->and($dropped->status)->toBe('dropped')
        ->and($dropped->dropped_at)->toBe('2026-10-20')
        ->and($dropped->remark)->toBe('老仓退班备注');

    // canceled_at → cancelled_at 拼写修复
    $installment = DB::table('payment_installments')->where('id', 2)->first();
    expect($installment->cancelled_at)->toBe('2026-11-20 09:00:00')
        ->and($installment->course_id)->toBe(1);

    // courses inactive → is_enrollable=false（status 收敛 active/finished）
    $stopped = DB::table('courses')->where('id', 2)->first();
    expect($stopped->status)->toBe('active')
        ->and((bool) $stopped->is_enrollable)->toBeFalse();
    $enrollable = DB::table('courses')->where('id', 1)->first();
    expect((bool) $enrollable->is_enrollable)->toBeTrue();

    // students：status/lesson_credit 列不迁（新仓删除）
    $this->assertFalse(collect(DB::getSchemaBuilder()->getColumnListing('students'))->contains('status'));

    // 3 例 finished 补写系统结课快照（老仓 status=finished 1 例）
    $snapshot = DB::table('student_finish_reports')->where('student_id', 2)->first();
    expect($snapshot)->not->toBeNull()
        ->and($snapshot->finished_by)->toBeNull()
        ->and($snapshot->remark)->toBe('ETL 迁移补写（老仓 students.status=finished）');

    // 退款凭证带 course_id 反查
    expect((int) DB::table('payment_refunds')->where('id', 1)->value('course_id'))->toBe(1);

    // 三不变量对账全绿
    $this->artisan('etl:verify-invariants')
        ->assertSuccessful();
});

test('verify invariants fails on tampered data', function () {
    $this->artisan('migrate:legacy', ['--force' => true])->assertSuccessful();

    // 篡改一笔金额 → 对账非零退出
    DB::table('payments')->where('id', 1)->update(['final_amount' => 999.99]);
    // 篡改考勤一条状态 → 计数差
    DB::table('attendance_records')->where('id', 1)->update(['status' => 'leave']);
    // 篡改课次余额 → 复式不平
    DB::table('student_course_credits')->where('id', 1)->update(['lesson_credit' => 99]);

    $this->artisan('etl:verify-invariants')
        ->assertFailed();
});

test('precheck warns for active classes without future dates', function () {
    // 老仓班的课次全在过去（2026-11）→ 命中警告；不加 --force 拒绝执行
    $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay());

    $this->artisan('migrate:legacy')
        ->expectsOutputToContain('active 且无未来课次')
        ->assertFailed();

    expect(DB::table('payments')->count())->toBe(0);

    // --force 按原样迁移
    $this->artisan('migrate:legacy', ['--force' => true])
        ->assertSuccessful();
});

test('fresh option truncates targets before migrating', function () {
    $this->artisan('migrate:legacy', ['--force' => true])->assertSuccessful();

    $this->artisan('migrate:legacy', ['--fresh' => true, '--force' => true])->assertSuccessful();

    // fresh 后仍是 2（清空重迁，不重复）
    expect(DB::table('students')->count())->toBe(2)
        ->and(DB::table('payments')->count())->toBe(2);
});
