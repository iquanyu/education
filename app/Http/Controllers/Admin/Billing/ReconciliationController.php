<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Domain\Billing\Data\MatchStatus;
use App\Domain\Billing\Data\PaymentMethod;
use App\Domain\Billing\Data\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentReconciliation;
use App\Domain\Billing\Models\PaymentReconciliationLine;
use App\Domain\Billing\Services\ReconciliationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 银行流水对账：导入（自动匹配）→ 三操作（match/ignore/unmatch）→ 批次详情。
 */
class ReconciliationController extends Controller
{
    public function __construct(
        protected ReconciliationService $reconciliations,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Payment::class);

        $reconciliations = PaymentReconciliation::query()
            ->with('importer:id,name')
            ->latest('id')
            ->paginate((int) $request->input('per_page', 15))
            ->through(fn (PaymentReconciliation $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'date_from' => $item->date_from->format('Y-m-d'),
                'date_to' => $item->date_to->format('Y-m-d'),
                'source_filename' => $item->source_filename,
                'line_count' => $item->line_count,
                'matched_count' => $item->matched_count,
                'unmatched_count' => $item->unmatched_count,
                'ignored_count' => $item->ignored_count,
                'system_only_count' => $item->system_only_count,
                'bank_total' => (float) $item->bank_total,
                'matched_total' => (float) $item->matched_total,
                'imported_by_name' => $item->importer?->name,
                'created_at' => $item->created_at?->format('Y-m-d H:i'),
            ]);

        return Inertia::render('billing/Reconciliations/Index', [
            'reconciliations' => $reconciliations,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('viewAny', Payment::class);

        return Inertia::render('billing/Reconciliations/Create', [
            'defaults' => [
                'date_from' => now()->startOfMonth()->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
            ],
            'template_headers' => $this->reconciliations->templateHeaders(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', Payment::class);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'file' => ['required', 'file', 'mimes:xlsx,csv', 'max:5120'],
        ]);

        $reconciliation = $this->reconciliations->import(
            $request->file('file'),
            $validated['date_from'],
            $validated['date_to'],
            $validated['name'] ?? null,
            $request->user()?->id,
        );

        return redirect()
            ->route('admin.billing.reconciliations.show', $reconciliation)
            ->with('success', '流水已导入并完成自动核对');
    }

    public function show(Request $request, PaymentReconciliation $reconciliation): Response
    {
        $this->authorize('viewAny', Payment::class);

        $validated = $request->validate([
            'status' => ['nullable', 'in:all,matched,unmatched,ignored'],
        ]);
        $status = $validated['status'] ?? 'all';

        $linesQuery = $reconciliation->lines()
            ->with(['payment.student:id,name'])
            ->orderBy('row_number');

        if ($status !== 'all') {
            $linesQuery->where('match_status', $status);
        }

        $lines = $linesQuery->get()->map(fn (PaymentReconciliationLine $line) => [
            'id' => $line->id,
            'row_number' => $line->row_number,
            'line_date' => $line->line_date->format('Y-m-d'),
            'amount' => (float) $line->amount,
            'transaction_no' => $line->transaction_no,
            'payment_method' => $line->payment_method,
            'payment_method_label' => $this->lineMethodLabel($line->payment_method),
            'counterparty' => $line->counterparty,
            'remark' => $line->remark,
            'match_status' => $line->match_status->value,
            'match_status_label' => $line->match_status->label(),
            'match_note' => $line->match_note,
            'matched_amount' => $line->matched_amount !== null ? (float) $line->matched_amount : null,
            'payment' => $line->payment ? [
                'id' => $line->payment->id,
                'student_name' => $line->payment->student?->name,
                'final_amount' => (float) $line->payment->final_amount,
                'payment_date' => $line->payment->payment_date->format('Y-m-d'),
                'transaction_no' => $line->payment->transaction_no,
            ] : null,
        ]);

        $candidatePayments = Payment::query()
            ->with('student:id,name')
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
            ->whereDate('payment_date', '>=', $reconciliation->date_from)
            ->whereDate('payment_date', '<=', $reconciliation->date_to)
            ->orderByDesc('payment_date')
            ->limit(200)
            ->get()
            ->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'label' => sprintf(
                    '#%d %s ¥%s %s',
                    $payment->id,
                    $payment->student->name ?? '—',
                    number_format((float) $payment->final_amount, 2, '.', ''),
                    $payment->payment_date->format('Y-m-d'),
                ),
            ]);

        return Inertia::render('billing/Reconciliations/Show', [
            'reconciliation' => [
                'id' => $reconciliation->id,
                'name' => $reconciliation->name,
                'date_from' => $reconciliation->date_from->format('Y-m-d'),
                'date_to' => $reconciliation->date_to->format('Y-m-d'),
                'source_filename' => $reconciliation->source_filename,
                'line_count' => $reconciliation->line_count,
                'matched_count' => $reconciliation->matched_count,
                'unmatched_count' => $reconciliation->unmatched_count,
                'ignored_count' => $reconciliation->ignored_count,
                'system_only_count' => $reconciliation->system_only_count,
                'bank_total' => (float) $reconciliation->bank_total,
                'matched_total' => (float) $reconciliation->matched_total,
                'imported_by_name' => $reconciliation->importer?->name,
                'created_at' => $reconciliation->created_at?->format('Y-m-d H:i'),
            ],
            'lines' => $lines,
            'system_only' => $this->reconciliations->systemOnlyPayments($reconciliation),
            'candidate_payments' => $candidatePayments,
            'filters' => [
                'status' => $status,
            ],
            'status_options' => [
                'all' => '全部',
                ...Collection::make(MatchStatus::cases())
                    ->mapWithKeys(fn (MatchStatus $case) => [$case->value => $case->label()])
                    ->all(),
            ],
        ]);
    }

    public function match(Request $request, PaymentReconciliationLine $reconciliationLine): RedirectResponse
    {
        $this->authorize('viewAny', Payment::class);

        $validated = $request->validate([
            'payment_id' => ['required', 'integer', 'exists:payments,id'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $payment = Payment::query()->findOrFail((int) $validated['payment_id']);

        $this->reconciliations->matchLine(
            $reconciliationLine,
            $payment,
            $validated['note'] ?? null,
        );

        return redirect()
            ->route('admin.billing.reconciliations.show', $reconciliationLine->payment_reconciliation_id)
            ->with('success', '已手工匹配');
    }

    public function ignore(Request $request, PaymentReconciliationLine $reconciliationLine): RedirectResponse
    {
        $this->authorize('viewAny', Payment::class);

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $this->reconciliations->ignoreLine(
            $reconciliationLine,
            $validated['note'] ?? null,
        );

        return redirect()
            ->route('admin.billing.reconciliations.show', $reconciliationLine->payment_reconciliation_id)
            ->with('success', '已忽略该流水');
    }

    public function unmatch(Request $request, PaymentReconciliationLine $reconciliationLine): RedirectResponse
    {
        $this->authorize('viewAny', Payment::class);

        $this->reconciliations->unmatchLine($reconciliationLine);

        return redirect()
            ->route('admin.billing.reconciliations.show', $reconciliationLine->payment_reconciliation_id)
            ->with('success', '已取消匹配');
    }

    public function destroy(Request $request, PaymentReconciliation $reconciliation): RedirectResponse
    {
        $this->authorize('viewAny', Payment::class);

        $reconciliation->delete();

        return redirect()
            ->route('admin.billing.reconciliations.index')
            ->with('success', '对账批次已删除');
    }

    public function downloadTemplate(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Payment::class);

        $rows = $this->reconciliations->templateRows();

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, '银行流水导入模板.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function lineMethodLabel(?string $method): string
    {
        if ($method === null) {
            return '—';
        }

        return PaymentMethod::tryFrom($method)?->label() ?? $method;
    }
}
