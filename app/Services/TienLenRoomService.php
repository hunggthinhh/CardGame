<?php

namespace App\Services;

use App\Models\GameHistory;
use App\Models\GameRoom;
use App\Models\GameState;
use App\Models\RoomPlayer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TienLenRoomService
{
    public function __construct(private readonly TienLenEngine $engine) {}

    /**
     * @return array{room: ?GameRoom, error: ?string}
     */
    public function joinByCode(User $user, string $rawCode): array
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

        return DB::transaction(function () use ($user, $room): array {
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
                    $state = $this->engine->newState($players);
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
                            'players' => array_map(static fn (array $player): array => [
                                'id' => (int) $player['id'],
                                'username' => $player['username'],
                                'display_name' => $player['display_name'],
                                'seat_no' => (int) $player['seat_no'],
                                'card_count' => 0,
                                'hand' => null,
                            ], $players),
                            'current_user_id' => $user->id,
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

                $state = $this->engine->newState($players);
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

            return [
                'statusCode' => 200,
                'payload' => [
                    'room' => $this->serializeRoom($lockedRoom),
                    'status' => $publicState['status'],
                    'players' => $publicState['players'],
                    'turn_user_id' => $publicState['turn_user_id'],
                    'trick' => $publicState['trick'],
                    'played_cards' => $publicState['played_cards'],
                    'winner_id' => $publicState['winner_id'],
                    'message' => $publicState['message'],
                    'current_user_id' => $user->id,
                ],
            ];
        });
    }

    /**
     * @param  list<string>  $cards
     * @return array{statusCode: int, payload: array<string, mixed>}
     */
    public function performAction(GameRoom $room, User $user, string $action, array $cards = []): array
    {
        return DB::transaction(function () use ($room, $user, $action, $cards): array {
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

                $state = $this->engine->newState($state['players']);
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
                if ($playerIndex === null) {
                    return [
                        'statusCode' => 403,
                        'payload' => ['error' => 'Không tìm thấy người chơi trong ván này'],
                    ];
                }

                if ($action === 'play') {
                    $result = $this->applyPlay($state, $playerIndex, $user, $cards, $lockedRoom);
                    if ($result !== null) {
                        return $result;
                    }
                } else {
                    $result = $this->applyPass($state, $playerIndex, $user);
                    if ($result !== null) {
                        return $result;
                    }
                }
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
     * @param  list<string>  $cards
     * @return array{statusCode: int, payload: array<string, mixed>}|null
     */
    private function applyPlay(array &$state, int $playerIndex, User $user, array $cards, GameRoom $room): ?array
    {
        if (empty($cards)) {
            return [
                'statusCode' => 422,
                'payload' => ['error' => 'Hãy chọn ít nhất một lá bài'],
            ];
        }

        $cards = array_values(array_map('strval', $cards));
        if (count($cards) !== count(array_unique($cards))) {
            return [
                'statusCode' => 422,
                'payload' => ['error' => 'Lá bài bị chọn trùng'],
            ];
        }

        $hand = $state['players'][$playerIndex]['hand'];
        foreach ($cards as $card) {
            if (! in_array($card, $hand, true)) {
                return [
                    'statusCode' => 422,
                    'payload' => ['error' => 'Bạn không có lá bài đã chọn'],
                ];
            }
        }

        $combo = $this->engine->classify($cards);
        if (! $combo) {
            return [
                'statusCode' => 422,
                'payload' => ['error' => 'Các lá đã chọn không tạo thành tổ hợp hợp lệ'],
            ];
        }

        if ($state['trick'] === null && empty($state['played_cards']) && ! in_array('3S', $cards, true)) {
            return [
                'statusCode' => 422,
                'payload' => ['error' => 'Lượt đánh đầu tiên phải có lá 3♠'],
            ];
        }

        if ($state['trick'] !== null && ! $this->engine->beats($combo, $state['trick']['combo'])) {
            return [
                'statusCode' => 422,
                'payload' => ['error' => 'Bài này không chặt được tổ hợp hiện tại'],
            ];
        }

        $state['players'][$playerIndex]['hand'] = array_values(array_diff($hand, $cards));
        $state['trick'] = [
            'owner_user_id' => $user->id,
            'cards' => $combo['cards'],
            'combo' => $combo,
            'passed' => [],
        ];
        $state['played_cards'][] = [
            'player_id' => $user->id,
            'cards' => $combo['cards'],
        ];

        if (empty($state['players'][$playerIndex]['hand'])) {
            $state['status'] = 'finished';
            $state['winner_id'] = $user->id;
            $state['turn_user_id'] = null;
            $state['message'] = $state['players'][$playerIndex]['display_name'].' đã hết bài và chiến thắng!';
            $room->update(['status' => 'finished']);

            GameHistory::query()->create([
                'room_id' => $room->id,
                'game_type' => 'tien_len',
                'winner_id' => $user->id,
                'summary' => $state['message'],
            ]);
        } else {
            $nextIndex = $this->engine->nextPlayer($state, $playerIndex);
            $state['turn_user_id'] = $nextIndex === null ? null : (int) $state['players'][$nextIndex]['id'];
            $state['message'] = $state['players'][$playerIndex]['display_name'].' đã đánh '.count($combo['cards']).' lá.';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array{statusCode: int, payload: array<string, mixed>}|null
     */
    private function applyPass(array &$state, int $playerIndex, User $user): ?array
    {
        if ($state['trick'] === null) {
            return [
                'statusCode' => 422,
                'payload' => ['error' => 'Bạn đang mở lượt nên không thể bỏ lượt'],
            ];
        }

        $ownerId = (int) $state['trick']['owner_user_id'];
        $state['trick']['passed'][] = $user->id;

        $excluded = array_values(array_unique(array_merge(
            [$user->id, $ownerId],
            array_map('intval', $state['trick']['passed'])
        )));

        $nextIndex = $this->engine->nextPlayer($state, $playerIndex, $excluded);
        if ($nextIndex === null) {
            $state['trick'] = null;
            $state['turn_user_id'] = $ownerId;
            $state['message'] = 'Tất cả đã bỏ lượt. Người đánh gần nhất được mở lượt mới.';
        } else {
            $state['turn_user_id'] = (int) $state['players'][$nextIndex]['id'];
            $state['message'] = $state['players'][$playerIndex]['display_name'].' đã bỏ lượt.';
        }

        return null;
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
