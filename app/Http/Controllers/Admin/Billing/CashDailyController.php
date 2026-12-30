<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Services\CashDailyService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 收费日报（按日/收银员维度；结转单列不计实收）。
 */
class CashDailyController extends Controller
{
    public function __construct(
        protected CashDailyService $reports,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Payment::class);

        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'cashier_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $date = $validated['date'] ?? today()->toDateString();
        $cashierId = isset($validated['cashier_id']) ? (int) $validated['cashier_id'] : null;

        return Inertia::render('billing/CashDaily/Index', [
            'report' => $this->reports->build($date, $cashierId),
            'filters' => [
                'date' => $date,
                'cashier_id' => $cashierId ? (string) $cashierId : '',
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Payment::class);

        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'cashier_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $date = $validated['date'] ?? today()->toDateString();
        $cashierId = isset($validated['cashier_id']) ? (int) $validated['cashier_id'] : null;

        return response()->streamDownload(
            function () use ($date, $cashierId) {
                echo $this->reports->exportXlsx($date, $cashierId);
            },
            $date.'_收费日报.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }
}
