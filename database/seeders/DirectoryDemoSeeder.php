<?php

namespace Database\Seeders;

use App\Domain\Directory\Data\ClassroomStatus;
use App\Domain\Directory\Data\SchoolType;
use App\Domain\Directory\Models\Classroom;
use App\Domain\Directory\Models\Community;
use App\Domain\Directory\Models\School;
use Illuminate\Database\Seeder;

/**
 * 基础数据演示：学校 / 小区 / 教室。
 */
class DirectoryDemoSeeder extends Seeder
{
    public function run(): void
    {
        $schools = [
            ['name' => '中关村第一小学', 'type' => SchoolType::Primary, 'district' => '海淀区', 'address' => '海淀区中关村南大街12号', 'remark' => '对口小区多，学员主力校'],
            ['name' => '中关村第二小学', 'type' => SchoolType::Primary, 'district' => '海淀区', 'address' => '海淀区中关村北大街30号', 'remark' => null],
            ['name' => '海淀区实验小学', 'type' => SchoolType::Primary, 'district' => '海淀区', 'address' => '海淀区苏州街75号', 'remark' => null],
            ['name' => '人大附中实验小学', 'type' => SchoolType::Primary, 'district' => '海淀区', 'address' => '海淀区蓝靛厂路15号', 'remark' => null],
            ['name' => '中关村中学', 'type' => SchoolType::Middle, 'district' => '海淀区', 'address' => '海淀区中关村大街49号', 'remark' => null],
            ['name' => '北京市八一学校', 'type' => SchoolType::Middle, 'district' => '海淀区', 'address' => '海淀区苏州街29号', 'remark' => '九年一贯制'],
            ['name' => '蓝天幼儿园', 'type' => SchoolType::Kindergarten, 'district' => '海淀区', 'address' => '海淀区中关村南三街8号', 'remark' => null],
            ['name' => '明天幼稚园', 'type' => SchoolType::Kindergarten, 'district' => '海淀区', 'address' => '海淀区知春路22号', 'remark' => null],
        ];

        foreach ($schools as $s) {
            School::query()->firstOrCreate(['name' => $s['name']], $s);
        }

        $communities = [
            ['name' => '中关村南里小区', 'address' => '海淀区中关村南一条甲2号'],
            ['name' => '航天社区', 'address' => '海淀区知春路82号院'],
            ['name' => '黄庄小区', 'address' => '海淀区黄庄小区8号楼'],
            ['name' => '双榆树东里', 'address' => '海淀区双榆树东里15号院'],
            ['name' => '蔚秀园小区', 'address' => '海淀区颐和园路5号（北大燕园）'],
            ['name' => '当代城市家园', 'address' => '海淀区西三旗建材城中路12号'],
        ];

        foreach ($communities as $c) {
            Community::query()->firstOrCreate(['name' => $c['name']], $c);
        }

        $classrooms = [
            ['name' => 'A101', 'building' => 'A座', 'floor' => 1, 'capacity' => 12, 'facilities' => ['白板', '投影', '空调'], 'status' => ClassroomStatus::Available, 'remark' => '小班教室'],
            ['name' => 'A102', 'building' => 'A座', 'floor' => 1, 'capacity' => 10, 'facilities' => ['白板', '空调'], 'status' => ClassroomStatus::Available, 'remark' => null],
            ['name' => 'B201', 'building' => 'B座', 'floor' => 2, 'capacity' => 16, 'facilities' => ['白板', '投影', '音响', '空调'], 'status' => ClassroomStatus::Available, 'remark' => '可上中班'],
            ['name' => 'B202', 'building' => 'B座', 'floor' => 2, 'capacity' => 16, 'facilities' => ['白板', '音响', '空调'], 'status' => ClassroomStatus::Available, 'remark' => null],
            ['name' => 'C301 舞蹈房', 'building' => 'C座', 'floor' => 3, 'capacity' => 20, 'facilities' => ['镜子', '把杆', '音响', '地胶'], 'status' => ClassroomStatus::Available, 'remark' => '舞蹈专用'],
            ['name' => 'C302 美术室', 'building' => 'C座', 'floor' => 3, 'capacity' => 14, 'facilities' => ['画架', '水槽', '空调'], 'status' => ClassroomStatus::Available, 'remark' => '美术专用'],
            ['name' => 'D101 多功能厅', 'building' => 'D座', 'floor' => 1, 'capacity' => 40, 'facilities' => ['投影', '音响', '舞台灯', '空调'], 'status' => ClassroomStatus::InUse, 'remark' => '活动/讲座用'],
            ['name' => 'D102 会议室', 'building' => 'D座', 'floor' => 1, 'capacity' => 8, 'facilities' => ['白板', '空调'], 'status' => ClassroomStatus::Maintenance, 'remark' => '空调维修中，暂不可排课'],
        ];

        foreach ($classrooms as $c) {
            Classroom::query()->firstOrCreate(['name' => $c['name']], $c);
        }
    }
}
