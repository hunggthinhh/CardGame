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
            return ['room' => null, 'error' => 'Hiện chưa có phòng trống phù hợp với số xu của bạn.'];
        }

        return $this->joinByCode($user, $candidates->random()->room_code);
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
            $lockedRoom = GameRoom::query()->whereKey($room->id)->lockForUpdate()->first();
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

            $playerCount = RoomPlayer::query()->where('room_id', $lockedRoom->id)->count();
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
        DB::transaction(function () use ($user, $roomId): void {
            $room = GameRoom::query()->whereKey($roomId)->lockForUpdate()->first();
            if (! $room) {
                return;
            }

            $membership = RoomPlayer::query()
                ->where('room_id', $roomId)
                ->where('user_id', $user->id)
                ->first();
            if (! $membership) {
                return;
            }

            $stateModel = GameState::query()->where('room_id', $roomId)->lockForUpdate()->first();
            if ($stateModel && $stateModel->state_json['status'] === 'playing') {
                $state = $stateModel->state_json;
                $playerIndex = $this->engine->findPlayerIndex($state['players'], $user->id);
                if ($playerIndex !== null && ! $state['players'][$playerIndex]['folded']) {
                    $wasTurn = (int) $state['turn_user_id'] === $user->id;
                    $state['players'][$playerIndex]['folded'] = true;
                    $state['players'][$playerIndex]['acted'] = true;
                    $state['message'] = $state['players'][$playerIndex]['display_name'].' đã rời bàn và úp bài.';
                    $activeCount = count(array_filter(
                        $state['players'],
                        static fn (array $player): bool => ! $player['folded']
                    ));
                    if ($wasTurn || $activeCount <= 1) {
                        $this->resolveTurnOrShowdown($state, $playerIndex, $room);
                    }
                    $stateModel->update(['state_json' => $state]);
                }
            }

            $membership->delete();
        });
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
            return ['statusCode' => 403, 'payload' => ['error' => 'Bạn không ở trong phòng này']];
        }

        return DB::transaction(function () use ($room, $user): array {
            $lockedRoom = GameRoom::query()->whereKey($room->id)->lockForUpdate()->first();
            if (! $lockedRoom) {
                return ['statusCode' => 404, 'payload' => ['error' => 'Không tìm thấy phòng']];
            }

            $gameState = GameState::query()
                ->where('room_id', $lockedRoom->id)
                ->lockForUpdate()
                ->first();

            if ($lockedRoom->status === 'waiting' && (! $gameState || ($gameState->state_json['status'] ?? null) === 'waiting')) {
                $players = $this->loadSeatPlayers($lockedRoom->id);
                if (count($players) < 2) {
                    if ($gameState) {
                        $gameState->update([
                            'state_json' => [
                                'status' => 'waiting',
                                'ready_user_ids' => [],
                                'ready_deadline' => null,
                            ],
                        ]);
                    }

                    return [
                        'statusCode' => 200,
                        'payload' => $this->waitingState($lockedRoom, $players, $user),
                    ];
                }

                $ante = $this->roomAnte($lockedRoom);
                if ($shortPlayer = $this->playerShortOnAnte($players, $ante)) {
                    $waiting = $this->waitingState($lockedRoom, $players, $user);
                    $waiting['message'] = $shortPlayer['display_name'].' chưa đủ xu để góp tiền sàn.';

                    return ['statusCode' => 200, 'payload' => $waiting];
                }

                $playerIds = array_map(static fn (array $p): int => (int) $p['id'], $players);
                $existing = $gameState?->state_json ?? [];
                $readyIds = array_values(array_unique(array_intersect(
                    array_map('intval', $existing['ready_user_ids'] ?? []),
                    $playerIds
                )));
                $deadline = isset($existing['ready_deadline']) && is_int($existing['ready_deadline'])
                    ? $existing['ready_deadline']
                    : (time() + 15);

                $requiredReady = count($players) >= 3 ? 3 : count($players);

                if (count($readyIds) < $requiredReady && time() < $deadline) {
                    $waitingPayload = [
                        'status' => 'waiting',
                        'ready_user_ids' => $readyIds,
                        'ready_deadline' => $deadline,
                    ];

                    if ($gameState) {
                        $gameState->update(['state_json' => $waitingPayload]);
                    } else {
                        GameState::query()->create([
                            'room_id' => $lockedRoom->id,
                            'state_json' => $waitingPayload,
                        ]);
                    }

                    return [
                        'statusCode' => 200,
                        'payload' => $this->waitingState(
                            $lockedRoom,
                            $players,
                            $user,
                            $readyIds,
                            max(0, $deadline - time()),
                            $requiredReady
                        ),
                    ];
                }

                $this->deductAnteFromPlayers($players, $ante, $lockedRoom);
                $state = $this->engine->newState($players, $ante, $lockedRoom->suit_order ?: 'DHCS');
                if ($state['turn_user_id'] === null) {
                    $this->resolveTurnOrShowdown($state, 0, $lockedRoom);
                }
                if ($gameState) {
                    $gameState->update(['state_json' => $state]);
                } else {
                    $gameState = GameState::query()->create([
                        'room_id' => $lockedRoom->id,
                        'state_json' => $state,
                    ]);
                }
                if ($state['status'] === 'playing') {
                    $lockedRoom->update(['status' => 'playing']);
                } else {
                    $lockedRoom->update(['status' => 'finished']);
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
                if ($shortPlayer = $this->playerShortOnAnte($players, $ante)) {
                    return [
                        'statusCode' => 409,
                        'payload' => ['error' => $shortPlayer['display_name'].' chưa đủ xu tiền sàn.'],
                    ];
                }
                $this->deductAnteFromPlayers($players, $ante, $lockedRoom);
                $state = $this->engine->newState($players, $ante, $lockedRoom->suit_order ?: 'DHCS');
                $gameState = GameState::query()->create([
                    'room_id' => $lockedRoom->id,
                    'state_json' => $state,
                ]);
            } elseif (! $gameState) {
                return ['statusCode' => 409, 'payload' => ['error' => 'Phòng chơi đã kết thúc']];
            }

            $state = $gameState->state_json;
            $publicState = $this->engine->publicState($state, $user->id);
            $freshCoins = (int) (User::query()->whereKey($user->id)->value('coins') ?? $user->coins);

            return [
                'statusCode' => 200,
                'payload' => array_merge(
                    ['room' => $this->serializeRoom($lockedRoom)],
                    $publicState,
                    ['current_user_id' => $user->id, 'my_coins' => $freshCoins]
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
            $lockedRoom = GameRoom::query()->whereKey($room->id)->lockForUpdate()->first();
            $isMember = RoomPlayer::query()
                ->where('room_id', $room->id)
                ->where('user_id', $user->id)
                ->exists();
            if (! $lockedRoom || ! $isMember) {
                return ['statusCode' => 403, 'payload' => ['error' => 'Bạn không thuộc phòng chơi này']];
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
            if ($action === 'ready') {
                if ($lockedRoom->status !== 'waiting' || ($state['status'] ?? '') !== 'waiting') {
                    return ['statusCode' => 409, 'payload' => ['error' => 'Ván chơi đã bắt đầu']];
                }

                $players = $this->loadSeatPlayers($lockedRoom->id);
                if (count($players) < 2) {
                    return ['statusCode' => 409, 'payload' => ['error' => 'Cần ít nhất 2 người để sẵn sàng']];
                }

                $playerIds = array_map(static fn (array $p): int => (int) $p['id'], $players);
                $readyIds = array_values(array_unique(array_merge(
                    array_intersect(array_map('intval', $state['ready_user_ids'] ?? []), $playerIds),
                    [$user->id]
                )));
                $deadline = isset($state['ready_deadline']) && is_int($state['ready_deadline'])
                    ? $state['ready_deadline']
                    : (time() + 15);
                $requiredReady = count($players) >= 3 ? 3 : count($players);

                if (count($readyIds) >= $requiredReady || time() >= $deadline) {
                    $ante = $this->roomAnte($lockedRoom);
                    if ($shortPlayer = $this->playerShortOnAnte($players, $ante)) {
                        return ['statusCode' => 422, 'payload' => ['error' => $shortPlayer['display_name'].' chưa đủ xu tiền sàn.']];
                    }

                    $this->deductAnteFromPlayers($players, $ante, $lockedRoom);
                    $state = $this->engine->newState($players, $ante, $lockedRoom->suit_order ?: 'DHCS');
                    if ($state['turn_user_id'] === null) {
                        $this->resolveTurnOrShowdown($state, 0, $lockedRoom);
                    }
                    $lockedRoom->update(['status' => $state['status'] === 'playing' ? 'playing' : 'finished']);
                    $gameState->update(['state_json' => $state]);

                    return ['statusCode' => 200, 'payload' => ['ok' => true, 'message' => $state['message']]];
                }

                $gameState->update([
                    'state_json' => [
                        'status' => 'waiting',
                        'ready_user_ids' => $readyIds,
                        'ready_deadline' => $deadline,
                    ],
                ]);

                return [
                    'statusCode' => 200,
                    'payload' => [
                        'ok' => true,
                        'message' => 'Đã sẵn sàng ('.count($readyIds).'/'.$requiredReady.')',
                    ],
                ];
            }

            if ($action === 'restart') {
                if ($state['status'] !== 'finished') {
                    return ['statusCode' => 409, 'payload' => ['error' => 'Ván chơi hiện tại chưa kết thúc']];
                }
                $players = $this->loadSeatPlayers($lockedRoom->id);
                $ante = $this->roomAnte($lockedRoom);
                if (count($players) < 2) {
                    return ['statusCode' => 409, 'payload' => ['error' => 'Cần ít nhất 2 người để chơi ván mới']];
                }
                if ($shortPlayer = $this->playerShortOnAnte($players, $ante)) {
                    return [
                        'statusCode' => 422,
                        'payload' => ['error' => $shortPlayer['display_name'].' chưa đủ xu để góp tiền sàn.'],
                    ];
                }

                $this->deductAnteFromPlayers($players, $ante, $lockedRoom);
                $state = $this->engine->newState($players, $ante, $lockedRoom->suit_order ?: 'DHCS');
                $lockedRoom->update(['status' => 'playing']);
                if ($state['turn_user_id'] === null) {
                    $this->resolveTurnOrShowdown($state, 0, $lockedRoom);
                }
            } else {
                if ($state['status'] !== 'playing') {
                    return ['statusCode' => 409, 'payload' => ['error' => 'Ván chơi đã kết thúc']];
                }
                if ((int) $state['turn_user_id'] !== $user->id) {
                    return ['statusCode' => 409, 'payload' => ['error' => 'Chưa đến lượt của bạn']];
                }

                $playerIndex = $this->engine->findPlayerIndex($state['players'], $user->id);
                if ($playerIndex === null || $state['players'][$playerIndex]['folded'] || $state['players'][$playerIndex]['all_in']) {
                    return ['statusCode' => 403, 'payload' => ['error' => 'Bạn không thể thao tác trong ván này']];
                }

                $player = &$state['players'][$playerIndex];
                $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $toCall = max(0, (int) $state['current_bet'] - (int) $player['bet']);

                if ($action === 'call') {
                    if ($lockedUser->coins < $toCall) {
                        return [
                            'statusCode' => 422,
                            'payload' => ['error' => 'Bạn không đủ xu để theo. Hãy chọn Tất tay hoặc Úp bài.'],
                        ];
                    }
                    $this->contribute($lockedUser, $state, $player, $toCall, 'Theo cược');
                    $player['acted'] = true;
                    $state['message'] = $player['display_name'].($toCall > 0
                        ? ' đã theo '.number_format($toCall).' xu.'
                        : ' đã xem.');
                } elseif ($action === 'raise') {
                    $minimumRaise = (int) $state['ante'];
                    if ($raiseAmount < $minimumRaise) {
                        return [
                            'statusCode' => 422,
                            'payload' => ['error' => 'Mức tố thêm tối thiểu bằng tiền sàn '.number_format($minimumRaise).' xu.'],
                        ];
                    }
                    $contribution = $toCall + $raiseAmount;
                    if ($lockedUser->coins < $contribution) {
                        return ['statusCode' => 422, 'payload' => ['error' => 'Bạn không đủ xu để tố mức này.']];
                    }
                    $this->contribute($lockedUser, $state, $player, $contribution, 'Tố thêm');
                    $state['current_bet'] = (int) $player['bet'];
                    $this->reopenActionForPlayers($state, $user->id);
                    $state['message'] = $player['display_name'].' đã tố thêm '.number_format($raiseAmount).' xu.';
                } elseif ($action === 'all_in') {
                    $allInAmount = (int) $lockedUser->coins;
                    if ($allInAmount < 1) {
                        return ['statusCode' => 422, 'payload' => ['error' => 'Bạn không còn xu để tất tay.']];
                    }
                    $this->contribute($lockedUser, $state, $player, $allInAmount, 'Tất tay');
                    $player['all_in'] = true;
                    $player['acted'] = true;
                    if ((int) $player['bet'] > (int) $state['current_bet']) {
                        $state['current_bet'] = (int) $player['bet'];
                        $this->reopenActionForPlayers($state, $user->id);
                        $player['all_in'] = true;
                    }
                    $state['message'] = $player['display_name'].' đã TẤT TAY '.number_format($allInAmount).' xu!';
                } else {
                    $player['folded'] = true;
                    $player['acted'] = true;
                    $state['message'] = $player['display_name'].' đã úp bài.';
                }
                unset($player);

                $this->resolveTurnOrShowdown($state, $playerIndex, $lockedRoom);
            }

            $gameState->update(['state_json' => $state]);

            return ['statusCode' => 200, 'payload' => ['ok' => true, 'message' => $state['message']]];
        });
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function resolveTurnOrShowdown(array &$state, int $playerIndex, GameRoom $room): void
    {
        $activePlayers = array_values(array_filter(
            $state['players'],
            static fn (array $player): bool => ! $player['folded']
        ));

        if (count($activePlayers) === 1) {
            $winner = $activePlayers[0];
            $this->finishRound(
                $state,
                [(int) $winner['id'] => (int) $state['pot']],
                (int) $winner['id'],
                false,
                $room,
                $winner['display_name'].' thắng quỹ '.number_format((int) $state['pot']).' xu vì các đối thủ đã úp bài.'
            );

            return;
        }

        $allSettled = true;
        foreach ($activePlayers as $player) {
            if (! $player['all_in']
                && (! $player['acted'] || (int) $player['bet'] < (int) $state['current_bet'])) {
                $allSettled = false;
                break;
            }
        }

        if ($allSettled) {
            $this->settleShowdown($state, $room);

            return;
        }

        $state['turn_user_id'] = $this->engine->nextPlayerNeedingAction($state, $playerIndex) !== null
            ? (int) $state['players'][$this->engine->nextPlayerNeedingAction($state, $playerIndex)]['id']
            : null;
        if ($state['turn_user_id'] === null) {
            $this->settleShowdown($state, $room);
        }
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function settleShowdown(array &$state, GameRoom $room): void
    {
        $payouts = [];
        $refunds = [];
        $primaryWinnerId = null;
        foreach ($this->engine->sidePots($state) as $pot) {
            $eligible = array_values(array_filter(
                $state['players'],
                static fn (array $player): bool => in_array((int) $player['id'], $pot['eligible_user_ids'], true)
            ));

            if ($eligible === []) {
                $contributors = $pot['contributor_user_ids'];
                $share = intdiv($pot['amount'], count($contributors));
                foreach ($contributors as $userId) {
                    $refunds[$userId] = ($refunds[$userId] ?? 0) + $share;
                }
                continue;
            }

            $winners = [$eligible[0]];
            foreach (array_slice($eligible, 1) as $candidate) {
                $comparison = $this->engine->compareHands($candidate['evaluation'], $winners[0]['evaluation']);
                if ($comparison > 0) {
                    $winners = [$candidate];
                } elseif ($comparison === 0) {
                    $winners[] = $candidate;
                }
            }
            usort($winners, static fn (array $left, array $right): int => $left['seat_no'] <=> $right['seat_no']);

            $share = intdiv($pot['amount'], count($winners));
            $remainder = $pot['amount'] % count($winners);
            foreach ($winners as $index => $winner) {
                $id = (int) $winner['id'];
                $payouts[$id] = ($payouts[$id] ?? 0) + $share + ($index < $remainder ? 1 : 0);
                $primaryWinnerId ??= $id;
            }
        }

        if ($payouts === [] && $refunds === []) {
            return;
        }

        foreach ($refunds as $userId => $amount) {
            $player = User::query()->whereKey($userId)->lockForUpdate()->first();
            if ($player) {
                $this->adjustCoins($player, $amount, 'Hoàn cược không có đối thủ tại phòng '.$room->room_code);
            }
            foreach ($state['players'] as &$statePlayer) {
                if ((int) $statePlayer['id'] === (int) $userId) {
                    $statePlayer['stack'] = (int) ($statePlayer['stack'] ?? 0) + $amount;
                    break;
                }
            }
            unset($statePlayer);
        }
        $state['pot'] = max(0, (int) $state['pot'] - array_sum($refunds));

        $winnerIds = array_map('intval', array_keys($payouts));
        $winnerNames = collect($state['players'])
            ->filter(static fn (array $player): bool => in_array((int) $player['id'], $winnerIds, true))
            ->pluck('display_name')
            ->implode(', ');
        $this->finishRound(
            $state,
            $payouts,
            (int) ($primaryWinnerId ?? $winnerIds[0]),
            true,
            $room,
            'Hạ bài: '.$winnerNames.' thắng tổng '.number_format(array_sum($payouts)).' xu.'
        );
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<int, int>  $payouts
     */
    private function finishRound(
        array &$state,
        array $payouts,
        int $winnerId,
        bool $showdown,
        GameRoom $room,
        string $message
    ): void {
        $potAmount = max(0, (int) $state['pot']);
        $commissionForAmount = static fn (int $amount): int => intdiv($amount, 200) * 9
            + intdiv(($amount % 200) * 9, 200);
        $commissionAmount = $commissionForAmount($potAmount);
        $grossPayoutTotal = array_sum($payouts);

        if ($commissionAmount > 0 && $grossPayoutTotal > 0) {
            $commissionShares = [];
            $commissionRemainders = [];
            foreach ($payouts as $userId => $amount) {
                $commissionShares[$userId] = $commissionForAmount($amount);
                $commissionRemainders[$userId] = (($amount % 200) * 9) % 200;
            }

            $remainingCommission = $commissionAmount - array_sum($commissionShares);
            $seatOrder = [];
            foreach ($state['players'] as $player) {
                $seatOrder[(int) $player['id']] = (int) $player['seat_no'];
            }
            $commissionRecipients = array_keys($payouts);
            usort($commissionRecipients, static function (int $left, int $right) use ($commissionRemainders, $seatOrder): int {
                $remainderOrder = $commissionRemainders[$right] <=> $commissionRemainders[$left];

                return $remainderOrder !== 0
                    ? $remainderOrder
                    : (($seatOrder[$left] ?? PHP_INT_MAX) <=> ($seatOrder[$right] ?? PHP_INT_MAX));
            });

            foreach (array_slice($commissionRecipients, 0, $remainingCommission) as $userId) {
                $commissionShares[$userId]++;
            }
            foreach ($payouts as $userId => $amount) {
                $payouts[$userId] = $amount - ($commissionShares[$userId] ?? 0);
            }
        } else {
            $commissionAmount = 0;
        }

        $state['gross_pot'] = $potAmount;
        $state['commission_amount'] = $commissionAmount;
        $state['payouts'] = $payouts;
        if ($commissionAmount > 0) {
            $message .= ' Hoa hồng 4,5%: '.number_format($commissionAmount).' xu.';
        }

        foreach ($payouts as $userId => $amount) {
            if ($amount < 1) {
                continue;
            }
            $winner = User::query()->whereKey($userId)->lockForUpdate()->first();
            if ($winner) {
                $this->adjustCoins($winner, $amount, 'Nhận quỹ Cào Tố phòng '.$room->room_code);
            }
            foreach ($state['players'] as &$player) {
                if ((int) $player['id'] === (int) $userId) {
                    $player['stack'] = (int) ($player['stack'] ?? 0) + $amount;
                    break;
                }
            }
            unset($player);
        }

        $state['status'] = 'finished';
        $state['winner_id'] = $winnerId;
        $state['winners'] = array_map('intval', array_keys($payouts));
        $state['payouts'] = $payouts;
        $state['turn_user_id'] = null;
        $state['showdown'] = $showdown;
        $state['message'] = $message;
        $room->update(['status' => 'finished']);

        GameHistory::query()->create([
            'room_id' => $room->id,
            'game_type' => 'tien_len',
            'winner_id' => $winnerId,
            'summary' => $message,
            'pot_amount' => $potAmount,
            'commission_amount' => $commissionAmount,
        ]);
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $player
     */
    private function contribute(User $user, array &$state, array &$player, int $amount, string $reason): void
    {
        if ($amount === 0) {
            return;
        }
        $this->adjustCoins($user, -$amount, $reason.' trong ván Cào Tố');
        $player['bet'] = (int) $player['bet'] + $amount;
        $player['stack'] = max(0, (int) ($player['stack'] ?? 0) - $amount);
        $player['all_in'] = (int) $user->coins === 0;
        $state['pot'] = (int) $state['pot'] + $amount;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function reopenActionForPlayers(array &$state, int $actorId): void
    {
        foreach ($state['players'] as &$player) {
            $player['acted'] = $player['folded'] || $player['all_in'] || (int) $player['id'] === $actorId;
        }
        unset($player);
    }

    /**
     * @param  list<array<string, mixed>>  $players
     */
    private function playerShortOnAnte(array $players, int $ante): ?array
    {
        foreach ($players as $player) {
            if ((int) $player['coins'] < $ante) {
                return $player;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $players
     */
    private function deductAnteFromPlayers(array $players, int $ante, GameRoom $room): void
    {
        $lockedUsers = [];
        foreach ($players as $player) {
            $lockedUsers[] = User::query()->whereKey((int) $player['id'])->lockForUpdate()->firstOrFail();
        }
        foreach ($lockedUsers as $lockedUser) {
            if ($lockedUser->coins < $ante) {
                throw new \RuntimeException('A player no longer has enough coins for the ante.');
            }
        }
        foreach ($lockedUsers as $lockedUser) {
            $this->adjustCoins($lockedUser, -$ante, 'Tiền sàn Cào Tố phòng '.$room->room_code);
        }
    }

    private function adjustCoins(User $user, int $amount, string $reason): void
    {
        $newBalance = $user->coins + $amount;
        if ($newBalance < 0) {
            throw new \RuntimeException('A betting action would make a player balance negative.');
        }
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
            ->with('user:id,username,display_name,coins')
            ->where('room_id', $roomId)
            ->orderBy('seat_no')
            ->get()
            ->map(static fn (RoomPlayer $membership): array => [
                'id' => $membership->user->id,
                'username' => $membership->user->username,
                'display_name' => $membership->user->display_name,
                'seat_no' => $membership->seat_no,
                'coins' => $membership->user->coins,
            ])
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $players
     * @param  list<int>  $readyUserIds
     * @return array<string, mixed>
     */
    private function waitingState(
        GameRoom $room,
        array $players,
        User $user,
        array $readyUserIds = [],
        ?int $readySecondsLeft = null,
        int $readyRequired = 2
    ): array {
        $isReady = in_array($user->id, $readyUserIds, true);

        return [
            'room' => $this->serializeRoom($room),
            'status' => 'waiting',
            'ante' => $this->roomAnte($room),
            'pot' => 0,
            'current_bet' => $this->roomAnte($room),
            'suit_order' => $room->suit_order ?: 'DHCS',
            'ready_user_ids' => $readyUserIds,
            'ready_seconds_left' => $readySecondsLeft,
            'ready_required' => $readyRequired,
            'can_ready' => count($players) >= 2 && ! $isReady,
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
                'all_in' => false,
                'ready' => in_array((int) $player['id'], $readyUserIds, true),
            ], $players),
            'current_user_id' => $user->id,
            'my_coins' => (int) (User::query()->whereKey($user->id)->value('coins') ?? $user->coins),
            'message' => $readySecondsLeft !== null
                ? 'Đang đếm ngược '.$readySecondsLeft.'s để sẵn sàng ('.count($readyUserIds).'/'.$readyRequired.' đã sẵn sàng).'
                : 'Chờ ít nhất 2 người chơi và đủ xu tiền sàn.',
        ];
    }

    private function roomAnte(GameRoom $room): int
    {
        return max(1, (int) ($room->ante ?: 1000));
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
            'ante' => $this->roomAnte($room),
            'suit_order' => $room->suit_order ?: 'DHCS',
            'max_players' => $room->max_players,
            'status' => $room->status,
        ];
    }
}
