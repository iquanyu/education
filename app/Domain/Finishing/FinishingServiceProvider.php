<?php

namespace App\Domain\Finishing;

use App\Domain\Finishing\Models\CourseFinishBalance;
use App\Domain\Finishing\Models\CourseFinishReport;
use App\Domain\Finishing\Models\StudentFinishReport;
use App\Domain\Finishing\Policies\CourseFinishPolicy;
use App\Domain\Finishing\Policies\StudentFinishPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Finishing 域 ServiceProvider：课程结课 + 结课剩余权益 +（后续切片）
 * 学员结课/班级结课。
 */
class FinishingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(CourseFinishReport::class, CourseFinishPolicy::class);
        Gate::policy(CourseFinishBalance::class, CourseFinishPolicy::class);
        Gate::policy(StudentFinishReport::class, StudentFinishPolicy::class);
    }
}
