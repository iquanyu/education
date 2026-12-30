<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Domain\Operations\Models\OperationLog;
use App\Domain\Operations\Services\OperationLogService;
use App\Domain\Operations\Services\SettingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 系统参数中心（老仓 SystemSettingController 移植；admin/staff）。
 */
class SystemSettingController extends Controller
{
    public function __construct(protected SettingService $settings) {}

    public function edit(): Response
    {
        $this->authorize('viewAny', OperationLog::class);

        $groups = collect($this->settings->formFields())
            ->groupBy('group')
            ->map(fn ($items, $group) => [
                'group' => $group,
                'group_label' => $items->first()['group_label'],
                'fields' => array_values($items->all()),
            ])
            ->values()
            ->all();

        return Inertia::render('operations/Settings/Index', [
            'groups' => $groups,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', OperationLog::class);

        $validator = ValidatorFacade::make($request->all(), [
            'settings' => ['required', 'array'],
        ]);

        $validator->after(fn (Validator $v) => $this->validateCatalog($v, (array) $request->input('settings', [])));

        $validated = $validator->validateWithBag('default');

        $this->settings->updateMany(
            $validated['settings'],
            $request->user()?->id,
        );

        OperationLogService::log(
            OperationLog::MODULE_SYSTEM,
            OperationLog::ACTION_UPDATE,
            '更新系统参数',
            null,
            null,
            null,
            $validated['settings'],
        );

        return redirect()->route('admin.system-settings.edit')
            ->with('success', '系统参数已保存，立即生效');
    }

    /**
     * 目录外 key 拒绝 + 全量必填 + 整数范围校验（老仓 UpdateSystemSettingsRequest 移植）。
     *
     * @param  array<string, mixed>  $settings
     */
    protected function validateCatalog(Validator $validator, array $settings): void
    {
        $catalog = collect($this->settings->catalog())->keyBy('key');

        $unknown = array_diff(array_keys($settings), $catalog->keys()->all());
        foreach ($unknown as $key) {
            $validator->errors()->add('settings', '包含未知参数：'.$key);
        }

        foreach ($catalog as $key => $meta) {
            if (! array_key_exists($key, $settings)) {
                $validator->errors()->add("settings.{$key}", "请填写{$meta['label']}");

                continue;
            }

            $value = $settings[$key];
            if (! is_numeric($value) || (int) $value != $value) {
                $validator->errors()->add("settings.{$key}", "{$meta['label']}必须是整数");

                continue;
            }

            $int = (int) $value;
            if ($int < $meta['min'] || $int > $meta['max']) {
                $validator->errors()->add(
                    "settings.{$key}",
                    "{$meta['label']}须在 {$meta['min']}–{$meta['max']} 之间",
                );
            }
        }
    }
}
