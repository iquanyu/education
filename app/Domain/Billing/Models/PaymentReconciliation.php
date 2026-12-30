<?php

namespace App\Domain\Billing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 对账批次。
 *
 * @property int $id
 * @property string|null $name
 * @property Carbon $date_from
 * @property Carbon $date_to
 * @property string|null $source_filename
 * @property int $line_count
 * @property int $matched_count
 * @property int $unmatched_count
 * @property int $ignored_count
 * @property int $system_only_count
 * @property string $bank_total
 * @property string $matched_total
 */
class PaymentReconciliation extends Model
{
    protected $fillable = [
        'name',
        'date_from',
        'date_to',
        'source_filename',
        'line_count',
        'matched_count',
        'unmatched_count',
        'ignored_count',
        'system_only_count',
        'bank_total',
        'matched_total',
        'imported_by',
    ];

    protected function casts(): array
    {
        return [
            'date_from' => 'date',
            'date_to' => 'date',
            'line_count' => 'integer',
            'matched_count' => 'integer',
            'unmatched_count' => 'integer',
            'ignored_count' => 'integer',
            'system_only_count' => 'integer',
            'bank_total' => 'decimal:2',
            'matched_total' => 'decimal:2',
        ];
    }

    /**
     * 批次流水行。
     *
     * @return HasMany<PaymentReconciliationLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PaymentReconciliationLine::class);
    }

    /**
     * 导入人（Access 域 User）。
     *
     * @return BelongsTo<User, $this>
     */
    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}
