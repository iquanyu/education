<?php

namespace App\Providers;

use App\Domain\Access\AccessServiceProvider;
use App\Domain\Attendance\AttendanceServiceProvider;
use App\Domain\Billing\BillingServiceProvider;
use App\Domain\Catalog\CatalogServiceProvider;
use App\Domain\Communication\CommunicationServiceProvider;
use App\Domain\Directory\DirectoryServiceProvider;
use App\Domain\Enrollment\EnrollmentServiceProvider;
use App\Domain\Examination\ExaminationServiceProvider;
use App\Domain\Finishing\FinishingServiceProvider;
use App\Domain\Operations\OperationsServiceProvider;
use App\Domain\Scheduling\SchedulingServiceProvider;
use App\Domain\Student\StudentServiceProvider;
use Illuminate\Support\ServiceProvider;

/**
 * 域注册中心（重构方案 §2.1：每域一个 ServiceProvider，在此统一挂载）。
 *
 * 各域 ServiceProvider 随 Phase 落地逐个加入 $this->app->register()；
 * Phase 0 仅注册示范域 Access。
 */
class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(AccessServiceProvider::class);
        $this->app->register(AttendanceServiceProvider::class);
        $this->app->register(BillingServiceProvider::class);
        $this->app->register(CatalogServiceProvider::class);
        $this->app->register(CommunicationServiceProvider::class);
        $this->app->register(DirectoryServiceProvider::class);
        $this->app->register(EnrollmentServiceProvider::class);
        $this->app->register(ExaminationServiceProvider::class);
        $this->app->register(FinishingServiceProvider::class);
        $this->app->register(OperationsServiceProvider::class);
        $this->app->register(SchedulingServiceProvider::class);
        $this->app->register(StudentServiceProvider::class);
    }
}
