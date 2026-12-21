<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public const ADMIN_PERMISSIONS = [
        'create_user' => 'Tạo tài khoản',
        'manage_players' => 'Quản lý người chơi (Xem / Khóa / Xu)',
        'create_room' => 'Tạo phòng Cào Tố',
        'manage_rooms' => 'Quản lý phòng Cào Tố (Xem / Đóng)',
        'view_history' => 'Xem lịch sử ván đấu',
    ];

    protected $table = 'users';

    protected $authPasswordName = 'password_hash';

    protected $rememberTokenName = '';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'password_hash',
        'password_encrypted',
        'display_name',
        'coins',
        'role',
        'status',
        'permissions',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
        'password_encrypted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'coins' => 'integer',
            'permissions' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return in_array($permission, $this->permissions ?? [], true);
    }

    public function hasAnyAdminPermission(): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $granted = array_intersect(array_keys(self::ADMIN_PERMISSIONS), $this->permissions ?? []);

        return count($granted) > 0;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function decryptedPassword(): ?string
    {
        if (empty($this->password_encrypted)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->password_encrypted);
        } catch (Throwable) {
            return null;
        }
    }

    public function createdRooms(): HasMany
    {
        return $this->hasMany(GameRoom::class, 'created_by');
    }

    public function roomMembership(): HasOne
    {
        return $this->hasOne(RoomPlayer::class, 'user_id');
    }

    public function coinTransactions(): HasMany
    {
        return $this->hasMany(CoinTransaction::class, 'user_id');
    }

    public function coinDepositRequests(): HasMany
    {
        return $this->hasMany(CoinDepositRequest::class, 'user_id');
    }

    public function coinWithdrawalRequests(): HasMany
    {
        return $this->hasMany(CoinWithdrawalRequest::class, 'user_id');
    }
}
