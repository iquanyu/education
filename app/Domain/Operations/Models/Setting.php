<?php

namespace App\Domain\Operations\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 系统参数（key-value；覆盖 config 默认值，经 SettingService 生效）。
 *
 * @property int $id
 * @property string $key
 * @property string|null $value
 * @property int|null $updated_by
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
