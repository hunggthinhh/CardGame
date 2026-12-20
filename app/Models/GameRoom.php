<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GameRoom extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'game_rooms';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'room_code',
        'game_type',
        'room_name',
        'password_hash',
        'min_coins',
        'ante',
        'suit_order',
        'max_players',
        'status',
        'created_by',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_coins' => 'integer',
            'ante' => 'integer',
            'max_players' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function hasPassword(): bool
    {
        return ! empty($this->password_hash);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function roomPlayers(): HasMany
    {
        return $this->hasMany(RoomPlayer::class, 'room_id')->orderBy('seat_no');
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'room_players', 'room_id', 'user_id')
            ->withPivot('seat_no', 'joined_at')
            ->orderByPivot('seat_no');
    }

    public function gameState(): HasOne
    {
        return $this->hasOne(GameState::class, 'room_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(GameHistory::class, 'room_id');
    }
}
