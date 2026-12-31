<?php

namespace App\Domain\Examination;

use App\Domain\Examination\Models\Exam;
use App\Domain\Examination\Models\ExamSkillCategory;
use App\Domain\Examination\Models\ExamSkillItem;
use App\Domain\Examination\Policies\ExamPolicy;
use App\Domain\Examination\Policies\ExamSkillItemPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Examination 域 ServiceProvider：考试 + 知识点 + 作文题 + 成绩。
 */
class ExaminationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Exam::class, ExamPolicy::class);
        Gate::policy(ExamSkillItem::class, ExamSkillItemPolicy::class);
        Gate::policy(ExamSkillCategory::class, ExamSkillItemPolicy::class);
    }
}
