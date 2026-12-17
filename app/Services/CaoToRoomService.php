<?php

namespace App\Services;

use App\Models\CoinTransaction;
use App\Models\GameHistory;
use App\Models\GameRoom;
use App\Models\GameState;
use App\Models\RoomPlayer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CaoToRoomService
{
    public function __construct(
        private readonly CaoToEngine $engine,
        private readonly DefaultTablesService $defaultTablesService,
    ) {}

    /**
     * @return array{room: ?GameRoom, error: ?string}
     */
    public function joinRandomRoom(User $user): array
    {
        $this->defaultTablesService->ensureDefaultTables();

        $candidates = GameRoom::query()
            ->where('status', 'waiting')
            ->where('game_type', 'tien_len')
            ->whereNull('password_hash')
            ->where('min_coins', '<=', $user->coins)
            ->withCount('roomPlayers')
            ->get()
            ->filter(fn (GameRoom $room): bool => $room->room_players_count < $room->max_players)
            ->values();

        if ($candidates->isEmpty()) {
            return [
                'room' => null,
                'error' => 'Hiện chưa có phòng trống phù hợp với số xu của bạn.',
            ];
        }

        $chosen = $candidates->random();

        return $this->joinByCode($user, $chosen->room_code);
    }

    /**
     * @return array{room: ?GameRoom, error: ?string, needs_password?: bool, room_code?: string}
     */
    public function joinByCode(User $user, string $rawCode, ?string $roomPassword = null): array
    {
        $code = strtoupper(trim($rawCode));
        $room = GameRoom::query()
            ->where('room_code', $code)
            ->where('game_type', 'tien_len')
            ->first();

        if (! $room) {
            return ['room' => null, 'error' => 'Mã phòng không đúng.'];
        }

        if ($user->coins < $room->min_coins) {
            return ['room' => null, 'error' => 'Bạn không đủ xu tối thiểu để vào phòng này.'];
        }

        return DB::transaction(function () use ($user, $room, $roomPassword): array {
            $lockedRoom = GameRoom::query()
                ->whereKey($room->id)
                ->lockForUpdate()
                ->first();

            $membership = RoomPlayer::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($membership && $membership->room_id === $room->id) {
                return ['room' => $lockedRoom, 'error' => null];
            }

            if ($lockedRoom && $lockedRoom->hasPassword()) {
                $password = (string) ($roomPassword ?? '');
                if ($password === '' || ! Hash::check($password, (string) $lockedRoom->password_hash)) {
                    return [
                        'room' => null,
                        'error' => $password === ''
                            ? 'Phòng này có mật khẩu. Vui lòng nhập mật khẩu phòng.'
                            : 'Mật khẩu phòng không đúng.',
                        'needs_password' => true,
                        'room_code' => $lockedRoom->room_code,
                    ];
                }
            }

            if (! $lockedRoom || $lockedRoom->status !== 'waiting') {
                return [
                    'room' => null,
                    'error' => 'Ván chơi đã bắt đầu. Chỉ người đã vào phòng từ trước mới được tham gia.',
                ];
            }

            if ($membership) {
                $membership->delete();
            }

            $playerCount = RoomPlayer::query()
                ->where('room_id', $lockedRoom->id)
                ->count();

            if ($playerCount >= $lockedRoom->max_players) {
                return ['room' => null, 'error' => 'Phòng đã đủ người.'];
            }

            $usedSeats = RoomPlayer::query()
                ->where('room_id', $lockedRoom->id)
                ->orderBy('seat_no')
                ->pluck('seat_no')
                ->map(fn ($seat): int => (int) $seat)
                ->all();

            $seatNo = 0;
            while (in_array($seatNo, $usedSeats, true)) {
                $seatNo++;
            }

            RoomPlayer::query()->create([
                'room_id' => $lockedRoom->id,
                'user_id' => $user->id,
                'seat_no' => $seatNo,
            ]);

            return ['room' => $lockedRoom, 'error' => null];
        });
    }

    public function currentRoomFor(User $user): ?GameRoom
    {
        return GameRoom::query()
            ->select('game_rooms.*')
            ->join('room_players', 'room_players.room_id', '=', 'game_rooms.id')
            ->where('room_players.user_id', $user->id)
            ->where('game_rooms.game_type', 'tien_len')
            ->whereIn('game_rooms.status', ['waiting', 'playing', 'finished'])
            ->orderByDesc('room_players.joined_at')
            ->first();
    }

    public function leaveRoom(User $user, int $roomId): void
    {
        RoomPlayer::query()
            ->where('room_id', $roomId)
            ->where('user_id', $user->id)
            ->delete();
    }

    /**
     * @return array{statusCode: int, payload: array<string, mixed>}
     */
    public function getState(GameRoom $room, User $user): array
    {
        $isMember = RoomPlayer::query()
            ->where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->exists();

        if (! $isMember) {
            return [
                'statusCode' => 403,
                'payload' => ['error' => 'Bạn không ở trong phòng này'],
            ];
        }

        return DB::transaction(function () use ($room, $user): array {
            $lockedRoom = GameRoom::query()
                ->whereKey($room->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedRoom) {
                return [
                    'statusCode' => 404,
                    'payload' => ['error' => 'Không tìm thấy phòng'],
                ];
            }

            $gameState = GameState::query()
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->first();

            if (! $gameState && $lockedRoom->status === 'waiting') {
                $players = $this->loadSeatPlayers($lockedRoom->id);

                if (count($players) >= 2) {
                    $ante = $this->roomAnte($lockedRoom);
                    $this->deductAnteFromPlayers($players, $ante, $lockedRoom);
                    $state = $this->engine->newState($players, $ante);
                    $gameState = GameState::query()->create([
                        'room_id' => $lockedRoom->id,
                        'state_json' => $state,
                    ]);
                    $lockedRoom->update(['status' => 'playing']);
                } else {
                    return [
                        'statusCode' => 200,
                        'payload' => [
                            'room' => $this->serializeRoom($lockedRoom),
                            'status' => 'waiting',
                            'ante' => $this->roomAnte($lockedRoom),
                            'pot' => 0,
                            'current_bet' => $this->roomAnte($lockedRoom),
                            'players' => array_map(static fn (array $player): array => [
                                'id' => (int) $player['id'],
                                'username' => $player['username'],
                                'display_name' => $player['display_name'],
                                'seat_no' => (int) $player['seat_no'],
                                'card_count' => 0,
                                'hand' => null,
                                'hand_label' => null,
                                'bet' => 0,
                                'folded' => false,
                            ], $players),
                            'current_user_id' => $user->id,
                            'my_coins' => (int) (User::query()->whereKey($user->id)->value('coins') ?? $user->coins),
                        ],
                    ];
                }
            } elseif (! $gameState && $lockedRoom->status === 'playing') {
                $players = $this->loadSeatPlayers($lockedRoom->id);
                if (count($players) < 2) {
                    return [
                        'statusCode' => 409,
                        'payload' => ['error' => 'Chưa đủ người để bắt đầu ván chơi'],
                    ];
                }

                $ante = $this->roomAnte($lockedRoom);
                $this->deductAnteFromPlayers($players, $ante, $lockedRoom);
                $state = $this->engine->newState($players, $ante);
                $gameState = GameState::query()->create([
                    'room_id' => $lockedRoom->id,
                    'state_json' => $state,
                ]);
            } elseif (! $gameState) {
                return [
                    'statusCode' => 409,
                    'payload' => ['error' => 'Phòng chơi đã kết thúc'],
                ];
            }

            $state = $gameState->state_json;
            $publicState = $this->engine->publicState($state, $user->id);
            $freshCoins = (int) (User::query()->whereKey($user->id)->value('coins') ?? $user->coins);

            return [
                'statusCode' => 200,
                'payload' => array_merge(
                    ['room' => $this->serializeRoom($lockedRoom)],
                    $publicState,
                    [
                        'current_user_id' => $user->id,
                        'my_coins' => $freshCoins,
                    ]
                ),
            ];
        });
    }

    /**
     * @return array{statusCode: int, payload: array<string, mixed>}
     */
    public function performAction(GameRoom $room, User $user, string $action, int $raiseAmount = 0): array
    {
        return DB::transaction(function () use ($room, $user, $action, $raiseAmount): array {
            $lockedRoom = GameRoom::query()
                ->whereKey($room->id)
                ->lockForUpdate()
                ->first();

            $isMember = RoomPlayer::query()
                ->where('room_id', $room->id)
                ->where('user_id', $user->id)
                ->exists();

            if (! $lockedRoom || ! $isMember) {
                return [
                    'statusCode' => 403,
                    'payload' => ['error' => 'Bạn không thuộc phòng chơi này'],
                ];
            }

            $gameState = GameState::query()
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->first();

            if (! $gameState) {
                return [
                    'statusCode' => 409,
                    'payload' => ['error' => 'Ván chơi chưa bắt đầu. Cần ít nhất 2 người trong phòng.'],
                ];
            }

            $state = $gameState->state_json;

            if ($action === 'restart') {
                if ($state['status'] !== 'finished') {
                    return [
                        'statusCode' => 409,
                        'payload' => ['error' => 'Ván chơi hiện tại chưa kết thúc'],
                    ];
                }

                $ante = $this->roomAnte($lockedRoom);
                $this->deductAnteFromPlayers($state['players'], $ante, $lockedRoom);
                $state = $this->engine->newState($state['players'], $ante);
                $lockedRoom->update(['status' => 'playing']);
            } else {
                if ($state['status'] !== 'playing') {
                    return [
                        'statusCode' => 409,
                        'payload' => ['error' => 'Ván chơi đã kết thúc'],
                    ];
                }

                if ((int) $state['turn_user_id'] !== $user->id) {
                    return [
                        'statusCode' => 409,
                        'payload' => ['error' => 'Chưa đến lượt của bạn'],
                    ];
                }

                $playerIndex = $this->engine->findPlayerIndex($state['players'], $user->id);
                if ($playerIndex === null || $state['players'][$playerIndex]['folded']) {
                    return [
                        'statusCode' => 403,
                        'payload' => ['error' => 'Bạn không thể thao tác trong ván này'],
                    ];
                }

                if ($action === 'call') {
                    $delta = max(0, (int) $state['current_bet'] - (int) $state['players'][$playerIndex]['bet']);
                    if ($delta > 0) {
                        $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                        if ($lockedUser->coins < $delta) {
                            return [
                                'statusCode' => 422,
                                'payload' => ['error' => 'Bạn không đủ xu để theo cược'],
                            ];
                        }
                        $this->adjustCoins($lockedUser, -$delta, 'Theo cược Cào Tố phòng '.$lockedRoom->room_code);
                        $state['players'][$playerIndex]['bet'] += $delta;
                        $state['pot'] += $delta;
                    }
                    $state['players'][$playerIndex]['acted'] = true;
                    $state['message'] = $state['players'][$playerIndex]['display_name'].' đã theo bài.';
                } elseif ($action === 'raise') {
                    $raise = $raiseAmount > 0 ? $raiseAmount : (int) $state['ante'];
                    $delta = max(0, (int) $state['current_bet'] - (int) $state['players'][$playerIndex]['bet']) + $raise;
                    $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                    if ($lockedUser->coins < $delta) {
                        return [
                            'statusCode' => 422,
                            'payload' => ['error' => 'Bạn không đủ xu để tố thêm'],
                        ];
                    }

                    $this->adjustCoins($lockedUser, -$delta, 'Tố Cào Tố phòng '.$lockedRoom->room_code);
                    $state['current_bet'] += $raise;
                    $state['players'][$playerIndex]['bet'] += $delta;
                    $state['pot'] += $delta;

                    foreach ($state['players'] as $idx => &$p) {
                        $p['acted'] = ($idx === $playerIndex);
                    }
                    unset($p);

                    $state['message'] = $state['players'][$playerIndex]['display_name'].' đã tố thêm '.number_format($raise).' xu!';
                } else {
                    $state['players'][$playerIndex]['folded'] = true;
                    $state['players'][$playerIndex]['acted'] = true;
                    $state['message'] = $state['players'][$playerIndex]['display_name'].' đã úp bài.';
                }

                $this->resolveTurnOrShowdown($state, $playerIndex, $lockedRoom);
            }

            $gameState->update(['state_json' => $state]);

            return [
                'statusCode' => 200,
                'payload' => [
                    'ok' => true,
                    'message' => $state['message'],
                ],
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function resolveTurnOrShowdown(array &$state, int $playerIndex, GameRoom $room): void
    {
        $activePlayers = array_values(array_filter(
            $state['players'],
            static fn (array $p): bool => ! $p['folded']
        ));

        if (count($activePlayers) === 1) {
            $winner = $activePlayers[0];
            $this->finishRound($state, $winner, $room, $winner['display_name'].' thắng '.number_format((int) $state['pot']).' xu vì đối thủ đã úp bài!');

            return;
        }

        $allSettled = true;
        foreach ($activePlayers as $p) {
            if (! $p['acted'] || (int) $p['bet'] !== (int) $state['current_bet']) {
                $allSettled = false;
                break;
            }
        }

        if ($allSettled) {
            $winner = $activePlayers[0];
            foreach ($activePlayers as $candidate) {
                if ($this->engine->compareHands($candidate['evaluation'], $winner['evaluation']) > 0) {
                    $winner = $candidate;
                }
            }

            $label = $winner['evaluation']['label'] ?? '';
            $this->finishRound(
                $state,
                $winner,
                $room,
                $winner['display_name'].' thắng '.number_format((int) $state['pot']).' xu với '.$label.'!'
            );

            return;
        }

        $nextIndex = $this->engine->nextActivePlayerIndex($state, $playerIndex);
        $state['turn_user_id'] = $nextIndex === null ? null : (int) $state['players'][$nextIndex]['id'];
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $winner
     */
    private function finishRound(array &$state, array $winner, GameRoom $room, string $message): void
    {
        $winnerId = (int) $winner['id'];
        $pot = (int) $state['pot'];

        if ($pot > 0) {
            $winnerUser = User::query()->whereKey($winnerId)->lockForUpdate()->first();
            if ($winnerUser) {
                $this->adjustCoins($winnerUser, $pot, 'Thắng ván Cào Tố phòng '.$room->room_code);
            }
        }

        $state['status'] = 'finished';
        $state['winner_id'] = $winnerId;
        $state['turn_user_id'] = null;
        $state['message'] = $message;

        $room->update(['status' => 'finished']);

        GameHistory::query()->create([
            'room_id' => $room->id,
            'game_type' => 'tien_len',
            'winner_id' => $winnerId,
            'summary' => $message,
        ]);
    }

    private function roomAnte(GameRoom $room): int
    {
        return $room->min_coins > 0 ? (int) $room->min_coins : 1000;
    }

    /**
     * @param  list<array<string, mixed>>  $players
     */
    private function deductAnteFromPlayers(array $players, int $ante, GameRoom $room): void
    {
        foreach ($players as $player) {
            $user = User::query()->whereKey((int) $player['id'])->lockForUpdate()->first();
            if ($user && $user->coins >= $ante) {
                $this->adjustCoins($user, -$ante, 'Tiền sàn Cào Tố phòng '.$room->room_code);
            }
        }
    }

    private function adjustCoins(User $user, int $amount, string $reason): void
    {
        $newBalance = max(0, $user->coins + $amount);
        $user->update(['coins' => $newBalance]);

        CoinTransaction::query()->create([
            'user_id' => $user->id,
            'admin_id' => null,
            'amount' => $amount,
            'balance_after' => $newBalance,
            'reason' => $reason,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadSeatPlayers(int $roomId): array
    {
        return RoomPlayer::query()
            ->with('user:id,username,display_name')
            ->where('room_id', $roomId)
            ->orderBy('seat_no')
            ->get()
            ->map(static fn (RoomPlayer $membership): array => [
                'id' => $membership->user->id,
                'username' => $membership->user->username,
                'display_name' => $membership->user->display_name,
                'seat_no' => $membership->seat_no,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRoom(GameRoom $room): array
    {
        return [
            'id' => $room->id,
            'room_code' => $room->room_code,
            'room_name' => $room->room_name,
            'max_players' => $room->max_players,
            'status' => $room->status,
        ];
    }
}
