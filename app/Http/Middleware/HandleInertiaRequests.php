<?php

namespace App\Http\Middleware;

use App\Domain\Communication\Models\Notification;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        // vite dev（hot 文件存在）时版本钉死：parent::version() 走 build/manifest.json
        // 哈希，开发期间跑 npm run build 会重写 manifest 使已打开页面的 Inertia
        // 版本漂移——每次客户端导航 409、URL 变了内容冻结在旧页。生产无 hot 文件不受影响。
        if (file_exists(public_path('hot'))) {
            return 'hot';
        }

        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // 后端 toast 通道：->with('toast', ...) 常规闪存只在导航响应出现一次
            'toast' => fn (): ?array => $request->session()->get('toast'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // 顶栏铃铛未读角标（站内通知）
            'unreadNotifications' => fn (): int => $request->user() !== null
                ? Notification::query()->where('user_id', $request->user()->id)->where('is_read', false)->count()
                : 0,
        ];
    }
}
