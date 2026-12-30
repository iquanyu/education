<?php

namespace Database\Seeders;

use App\Domain\Student\Data\Gender;
use App\Domain\Student\Models\Student;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 学员演示数据。
 *
 * 姓氏与名字均虚构；手机号 138/139/136 段随机，仅用于演示视图（PII 打码、同班同学）。
 */
class StudentDemoSeeder extends Seeder
{
    public function run(): void
    {
        $schools = DB::table('schools')->whereIn('name', [
            '中关村第一小学', '中关村第二小学', '海淀区实验小学', '人大附中实验小学',
            '中关村中学', '北京市八一学校', '蓝天幼儿园', '明天幼稚园',
        ])->pluck('id', 'name');

        $communities = DB::table('communities')->pluck('id', 'name');

        // [name, gender, birth, school, grade, class, community, parent, parentRel, source, referredByName]
        $students = [
            ['陈一鸣', 'male', '2019-03-12', '中关村第一小学', '一年级', '3班', '中关村南里小区', '陈志强', 'father', 'referral', '李梓萱'],
            ['李梓萱', 'female', '2019-05-28', '中关村第一小学', '一年级', '3班', '黄庄小区', '李建军', 'father', 'promotion', null],
            ['王思远', 'male', '2018-11-02', '中关村第一小学', '二年级', '1班', '中关村南里小区', '王丽', 'mother', 'online', null],
            ['张欣怡', 'female', '2018-09-15', '中关村第二小学', '二年级', '5班', '航天社区', '张伟', 'father', 'other', null],
            ['刘子墨', 'male', '2017-06-21', '海淀区实验小学', '三年级', '2班', '双榆树东里', '刘芳', 'mother', 'referral', '王思远'],
            ['赵雨桐', 'female', '2017-12-08', '海淀区实验小学', '三年级', '2班', '黄庄小区', '赵磊', 'father', 'online', null],
            ['孙浩然', 'male', '2016-04-17', '人大附中实验小学', '四年级', '1班', '中关村南里小区', '孙倩', 'mother', 'promotion', null],
            ['周子涵', 'female', '2016-08-30', '人大附中实验小学', '四年级', '1班', '航天社区', '周涛', 'father', 'referral', '孙浩然'],
            ['吴一诺', 'female', '2015-02-14', '中关村第一小学', '五年级', '4班', '双榆树东里', '吴静', 'mother', 'online', null],
            ['郑博文', 'male', '2015-07-09', '中关村第一小学', '五年级', '4班', '中关村南里小区', '郑浩', 'father', 'other', null],
            ['冯雅琪', 'female', '2014-10-25', '中关村中学', '初一', '2班', '黄庄小区', '冯敏', 'mother', 'referral', '陈一鸣'],
            ['蒋天佑', 'male', '2014-01-19', '中关村中学', '初一', '2班', '航天社区', '蒋勇', 'father', 'promotion', null],
            ['韩语汐', 'female', '2013-05-06', '北京市八一学校', '初二', '1班', '双榆树东里', '韩雪', 'mother', 'online', null],
            ['曹俊熙', 'male', '2013-09-23', '北京市八一学校', '初二', '1班', '中关村南里小区', '曹阳', 'father', 'other', null],
            ['谢依林', 'female', '2020-06-11', '蓝天幼儿园', '幼儿园中班', null, '黄庄小区', '谢婷', 'mother', 'promotion', null],
            ['邹明轩', 'male', '2020-02-27', '蓝天幼儿园', '幼儿园中班', null, '航天社区', '邹凯', 'father', 'referral', '谢依林'],
            ['林诗涵', 'female', '2021-09-03', '明天幼稚园', '幼儿园小班', null, '中关村南里小区', '林芳芳', 'mother', 'online', null],
            ['何宇轩', 'male', '2019-12-19', '中关村第二小学', '一年级', '1班', '双榆树东里', '何强', 'father', 'other', null],
            ['高心悦', 'female', '2018-03-08', '海淀区实验小学', '二年级', '3班', '黄庄小区', '高媛', 'mother', 'referral', '吴一诺'],
            ['罗一菲', 'female', '2017-11-16', '人大附中实验小学', '三年级', '3班', '航天社区', '罗静', 'mother', 'online', null],
            ['许文博', 'male', '2016-06-04', '中关村第一小学', '四年级', '2班', '中关村南里小区', '许鹏', 'father', 'promotion', null],
            ['沈天琪', 'female', '2015-04-22', '海淀区实验小学', '五年级', '1班', '双榆树东里', '沈悦', 'mother', 'other', null],
            ['姜皓宇', 'male', '2020-08-15', '蓝天幼儿园', '幼儿园大班', null, '黄庄小区', '姜山', 'father', 'referral', '邹明轩'],
            ['崔恩惠', 'female', '2021-01-30', '明天幼稚园', '幼儿园小班', null, '航天社区', '崔丽', 'mother', 'online', null],
        ];

        $nameToId = [];

        foreach ($students as [$name, $gender, $birth, $school, $grade, $class, $community, $parent, $rel, $source, $referredBy]) {
            $s = Student::query()->firstOrCreate(
                ['name' => $name, 'parent_phone' => '13'.random_int(100000000, 999999999)],
                [
                    'gender' => $gender,
                    'birth_date' => $birth,
                    'school_id' => $schools[$school] ?? null,
                    'grade' => $grade,
                    'class_name' => $class,
                    'community_id' => $communities[$community] ?? null,
                    'address' => null,
                    'parent_name' => $parent,
                    'parent_relation' => $rel,
                    'source' => $source,
                    'referred_by_student_id' => null, // 二次遍历回填
                    'remark' => null,
                ],
            );
            $nameToId[$name] = $s->id;
        }

        /** @var array<string, int> $nameToId */
        $nameToId = $nameToId;

        // 回填转介绍人
        foreach ($students as [$name, , , , , , , , , $source, $referredBy]) {
            if ($source === 'referral' && $referredBy !== null && isset($nameToId[$referredBy])) {
                Student::query()->where('id', $nameToId[$name])
                    ->update(['referred_by_student_id' => $nameToId[$referredBy]]);
            }
        }
    }
}
