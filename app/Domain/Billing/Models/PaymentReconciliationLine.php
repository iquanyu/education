<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Data\MatchStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 对账流水行（银行/支付渠道侧导入的流水）。
 *
 * @property int $id
 * @property int $payment_reconciliation_id
 * @property int $row_number
 * @property Carbon $line_date
 * @property string $amount
 * @property string|null $transaction_no
 * @property string|null $payment_method
 * @property string|null $counterparty
 * @property string|null $remark
 * @property MatchStatus $match_status
 * @property int|null $payment_id
 * @property string|null $matched_amount
 * @property string|null $match_note
 */
class PaymentReconciliationLine extends Model
{
    protected $fillable = [
        'payment_reconciliation_id',
        'row_number',
        'line_date',
        'amount',
        'transaction_no',
        'payment_method',
        'counterparty',
        'remark',
        'match_status',
        'payment_id',
        'matched_amount',
        'match_note',
    ];

    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'line_date' => 'date',
            'amount' => 'decimal:2',
            'match_status' => MatchStatus::class,
            'matched_amount' => 'decimal:2',
        ];
    }

    /**
     * 所属批次。
     *
     * @return BelongsTo<PaymentReconciliation, $this>
     */
    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(PaymentReconciliation::class, 'payment_reconciliation_id');
    }

    /**
     * 匹配到的缴费单。
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
