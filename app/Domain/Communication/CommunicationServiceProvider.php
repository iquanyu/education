<?php

namespace App\Domain\Communication;

use App\Domain\Communication\Models\Notification;
use App\Domain\Communication\Policies\NotificationPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Communication 域 ServiceProvider：站内通知。
 */
class CommunicationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Notification::class, NotificationPolicy::class);
    }
}
