<?php

namespace Tests\Feature;

use App\Models\GameHistory;
use App\Models\GameRoom;
use App\Models\GameState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TienLenGameTest extends TestCase
{
    use RefreshDatabase;

    public function test_players_join_room_auto_start_play_pass_win_and_restart(): void
    {
        $admin = User::factory()->admin()->create();
        $p1 = User::factory()->create(['username' => 'player1', 'display_name' => 'Người 1']);
        $p2 = User::factory()->create(['username' => 'player2', 'display_name' => 'Người 2']);

        $room = GameRoom::query()->create([
            'room_code' => 'AB12CD',
            'game_type' => 'tien_len',
            'room_name' => 'Bàn 1',
            'min_coins' => 0,
            'max_players' => 2,
            'status' => 'waiting',
            'created_by' => $admin->id,
        ]);

        // Player 1 joins -> waiting
        $this->actingAs($p1)->get('/games/tien-len?code=ab12cd')->assertOk();
        $this->actingAs($p1)->getJson("/games/tien-len/{$room->id}/state")
            ->assertOk()
            ->assertJsonPath('status', 'waiting')
            ->assertJsonCount(1, 'players');

        // Player 2 joins -> auto starts on state poll
        $this->actingAs($p2)->get('/games/tien-len?code=AB12CD')->assertOk();
        $stateResponse = $this->actingAs($p1)->getJson("/games/tien-len/{$room->id}/state")
            ->assertOk()
            ->assertJsonPath('status', 'playing')
            ->assertJsonCount(2, 'players');

        $this->assertSame('playing', $room->fresh()->status);

        // Set deterministic hands to test play, pass, win, and restart cleanly
        $gameState = GameState::query()->where('room_id', $room->id)->firstOrFail();
        $gameState->update([
            'state_json' => [
                'status' => 'playing',
                'players' => [
                    [
                        'id' => $p1->id,
                        'username' => $p1->username,
                        'display_name' => $p1->display_name,
                        'seat_no' => 0,
                        'hand' => ['3S', '9H'],
                    ],
                    [
                        'id' => $p2->id,
                        'username' => $p2->username,
                        'display_name' => $p2->display_name,
                        'seat_no' => 1,
                        'hand' => ['5D', '10S'],
                    ],
                ],
                'turn_user_id' => $p1->id,
                'trick' => null,
                'played_cards' => [],
                'winner_id' => null,
                'message' => 'Bắt đầu',
            ],
        ]);

        // First play must include 3S
        $this->actingAs($p1)->postJson("/games/tien-len/{$room->id}/action", [
            'action' => 'play',
            'cards' => ['9H'],
        ])->assertStatus(422);

        // P1 plays 3S
        $this->actingAs($p1)->postJson("/games/tien-len/{$room->id}/action", [
            'action' => 'play',
            'cards' => ['3S'],
        ])->assertOk();

        // P2 passes -> trick resets to P1
        $this->actingAs($p2)->postJson("/games/tien-len/{$room->id}/action", [
            'action' => 'pass',
        ])->assertOk();

        $this->actingAs($p1)->getJson("/games/tien-len/{$room->id}/state")
            ->assertOk()
            ->assertJsonPath('turn_user_id', $p1->id)
            ->assertJsonPath('trick', null);

        // P1 plays last card 9H -> wins & creates GameHistory
        $this->actingAs($p1)->postJson("/games/tien-len/{$room->id}/action", [
            'action' => 'play',
            'cards' => ['9H'],
        ])->assertOk();

        $this->assertSame('finished', $room->fresh()->status);
        $this->assertDatabaseHas(GameHistory::class, [
            'room_id' => $room->id,
            'game_type' => 'tien_len',
            'winner_id' => $p1->id,
        ]);

        // Restart starts a fresh round
        $this->actingAs($p2)->postJson("/games/tien-len/{$room->id}/action", [
            'action' => 'restart',
        ])->assertOk();

        $this->assertSame('playing', $room->fresh()->status);
        $this->assertCount(13, $stateResponse->json('players.0.hand') ?? []);
    }
}
