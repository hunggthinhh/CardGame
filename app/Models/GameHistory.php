<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameHistory extends Model
{
    public const CREATED_AT = 'played_at';
    public const UPDATED_AT = null;

    protected $table = 'game_history';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'room_id',
        'game_type',
        'winner_id',
        'summary',
        'pot_amount',
        'commission_amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'room_id' => 'integer',
            'winner_id' => 'integer',
            'pot_amount' => 'integer',
            'commission_amount' => 'integer',
            'played_at' => 'datetime',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(GameRoom::class, 'room_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winner_id');
    }
}
