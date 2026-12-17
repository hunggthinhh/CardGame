<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoinTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'coin_transactions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'admin_id',
        'amount',
        'balance_after',
        'reason',
        'read_at',
        'admin_read_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'admin_id' => 'integer',
            'amount' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'datetime',
            'read_at' => 'datetime',
            'admin_read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
