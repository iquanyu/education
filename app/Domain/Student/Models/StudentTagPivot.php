<?php

namespace App\Domain\Student\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 学员自定义标签（门店运营分组：VIP/重点/潜力股等）。
 *
 * 与推导标签（在读/离校四态，纯计算不落库）并存：推导标签系统算，
 * 自定义标签门店打。
 *
 * @property int $id
 * @property string $name
 */
class StudentTagPivot extends Model
{
    protected $table = 'student_student_tag';

    public $timestamps = false;

    protected $fillable = ['student_id', 'student_tag_id'];
}
