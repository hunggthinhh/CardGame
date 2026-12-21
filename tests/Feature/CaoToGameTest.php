<?php

namespace Tests\Feature;

use App\Models\GameHistory;
use App\Models\GameRoom;
use App\Models\GameState;
use App\Models\User;
use App\Services\CaoToEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaoToGameTest extends TestCase
{
    use RefreshDatabase;

    public function test_players_join_cao_to_room_bet_showdown_and_restart(): void
    {
        $admin = User::factory()->admin()->create();
        $p1 = User::factory()->create(['username' => 'player1', 'display_name' => 'Người 1', 'coins' => 50000]);
        $p2 = User::factory()->create(['username' => 'player2', 'display_name' => 'Người 2', 'coins' => 50000]);

        $room = GameRoom::query()->create([
            'room_code' => 'CT1234',
            'game_type' => 'tien_len',
            'room_name' => 'Bàn Cào Tố',
            'min_coins' => 1000,
            'max_players' => 2,
            'status' => 'waiting',
            'created_by' => $admin->id,
        ]);

        // Player 1 joins -> waiting
        $this->actingAs($p1)->get('/games/cao-to?code=ct1234')
            ->assertOk()
            ->assertSee('class="seat seat-bottom you"', false);
        $this->actingAs($p1)->getJson("/games/cao-to/{$room->id}/state")
            ->assertOk()
            ->assertJsonPath('status', 'waiting');

        // Player 2 joins -> auto starts with 3 cards each & 2000 pot
        $this->actingAs($p2)->get('/games/cao-to?code=CT1234')
            ->assertOk()
            ->assertSee('class="seat seat-bottom you" data-player-id="'.$p2->id.'"', false)
            ->assertSee('class="seat seat-top" data-player-id="'.$p1->id.'"', false);
        $this->actingAs($p1)->get('/games/cao-to?code=CT1234')
            ->assertOk()
            ->assertSee('class="seat seat-bottom you" data-player-id="'.$p1->id.'"', false)
            ->assertSee('class="seat seat-top" data-player-id="'.$p2->id.'"', false);

        // Countdown starts (15s) until players click ready
        $this->actingAs($p1)->getJson("/games/cao-to/{$room->id}/state")
            ->assertOk()
            ->assertJsonPath('status', 'waiting')
            ->assertJsonPath('can_ready', true);

        $this->actingAs($p1)->postJson("/games/cao-to/{$room->id}/action", ['action' => 'ready'])->assertOk();
        $this->actingAs($p2)->postJson("/games/cao-to/{$room->id}/action", ['action' => 'ready'])->assertOk();

        $startedState = $this->actingAs($p1)->getJson("/games/cao-to/{$room->id}/state")
            ->assertOk()
            ->assertJsonPath('status', 'playing')
            ->assertJsonPath('pot', 2000)
            ->assertJsonCount(3, 'players.0.hand')
            ->assertJsonStructure(['round_id']);
        $firstRoundId = $startedState->json('round_id');

        $this->assertSame(49000, $p1->fresh()->coins);
        $this->assertSame(49000, $p2->fresh()->coins);

        // Set deterministic hands: P1 has Sap A, P2 has 5 points
        $gameState = GameState::query()->where('room_id', $room->id)->firstOrFail();
        $state = $gameState->state_json;
        $state['players'][0]['hand'] = ['14S', '14C', '14H'];
        $state['players'][0]['evaluation'] = ['category' => 4, 'label' => 'Sáp', 'points' => 14, 'tie' => [14, 59]];
        $state['players'][1]['hand'] = ['2S', '3C', '10D'];
        $state['players'][1]['evaluation'] = ['category' => 1, 'label' => '5 nút', 'points' => 5, 'tie' => [5, 42]];
        $gameState->update(['state_json' => $state]);

        // P1 raises +1000, P2 calls -> Showdown, P1 wins 3820 after 4.5% commission
        $this->actingAs($p1)->postJson("/games/cao-to/{$room->id}/action", [
            'action' => 'raise',
            'raise_amount' => '1,000',
        ])->assertOk();

        $this->actingAs($p2)->postJson("/games/cao-to/{$room->id}/action", [
            'action' => 'call',
        ])->assertOk();

        $this->assertSame('finished', $room->fresh()->status);
        $this->assertSame(51820, $p1->fresh()->coins);
        $this->assertSame(48000, $p2->fresh()->coins);
        $this->assertDatabaseHas(GameHistory::class, [
            'room_id' => $room->id,
            'winner_id' => $p1->id,
            'pot_amount' => 4000,
            'commission_amount' => 180,
        ]);

        // Restart starts a fresh round
        $this->actingAs($p2)->postJson("/games/cao-to/{$room->id}/action", [
            'action' => 'restart',
        ])->assertOk();

        $this->assertSame('playing', $room->fresh()->status);
        $this->assertNotSame(
            $firstRoundId,
            $this->actingAs($p2)->getJson("/games/cao-to/{$room->id}/state")->json('round_id')
        );
    }

    public function test_waiting_room_exposes_ante_bet_amount(): void
    {
        $admin = User::factory()->admin()->create();
        $p1 = User::factory()->create(['username' => 'solo_player', 'coins' => 50000]);

        $room = GameRoom::query()->create([
            'room_code' => 'WAIT01',
            'game_type' => 'tien_len',
            'room_name' => 'Bàn Chờ',
            'min_coins' => 2000,
            'ante' => 2000,
            'max_players' => 4,
            'status' => 'waiting',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($p1)->get('/games/cao-to?code=WAIT01')->assertOk();

        $this->actingAs($p1)->getJson("/games/cao-to/{$room->id}/state")
            ->assertOk()
            ->assertJsonPath('status', 'waiting')
            ->assertJsonPath('ante', 2000);
    }

    public function test_short_stack_call_is_all_in_and_side_pot_is_limited_to_matched_bets(): void
    {
        $admin = User::factory()->admin()->create();
        $p1 = User::factory()->create(['username' => 'sidepot1', 'coins' => 50000]);
        $p2 = User::factory()->create(['username' => 'sidepot2', 'coins' => 10000]);
        $p3 = User::factory()->create(['username' => 'sidepot3', 'coins' => 50000]);

        $room = GameRoom::query()->create([
            'room_code' => 'SIDE01',
            'game_type' => 'tien_len',
            'room_name' => 'Bàn Side Pot',
            'min_coins' => 0,
            'ante' => 1000,
            'max_players' => 3,
            'status' => 'waiting',
            'created_by' => $admin->id,
        ]);

        foreach ([$p1, $p2, $p3] as $player) {
            $this->actingAs($player)->get('/games/cao-to?code=SIDE01')->assertOk();
        }
        $this->actingAs($p1)->getJson("/games/cao-to/{$room->id}/state")->assertOk();
        foreach ([$p1, $p2, $p3] as $player) {
            $this->actingAs($player)->postJson("/games/cao-to/{$room->id}/action", ['action' => 'ready'])->assertOk();
        }

        $gameState = GameState::query()->where('room_id', $room->id)->firstOrFail();
        $state = $gameState->state_json;
        $engine = app(CaoToEngine::class);
        $hands = [
            ['2C', '3H', '4D'],
            ['14S', '14C', '14H'],
            ['14D', '5C', '6S'],
        ];
        foreach ($hands as $index => $hand) {
            $state['players'][$index]['hand'] = $hand;
            $state['players'][$index]['evaluation'] = $engine->evaluateHand($hand);
        }
        $gameState->update(['state_json' => $state]);

        $this->actingAs($p1)->postJson("/games/cao-to/{$room->id}/action", [
            'action' => 'raise',
            'raise_amount' => 9000,
        ])->assertOk();
        $this->actingAs($p2)->postJson("/games/cao-to/{$room->id}/action", [
            'action' => 'call',
        ])->assertOk();
        $this->actingAs($p3)->postJson("/games/cao-to/{$room->id}/action", [
            'action' => 'raise',
            'raise_amount' => 10000,
        ])->assertOk();
        $this->actingAs($p1)->postJson("/games/cao-to/{$room->id}/action", [
            'action' => 'call',
        ])->assertOk();

        $finalState = $gameState->fresh()->state_json;
        $this->assertSame('finished', $finalState['status']);
        $this->assertTrue($finalState['players'][1]['all_in']);
        $this->assertSame(28650, $finalState['payouts'][$p2->id]);
        $this->assertSame(19100, $finalState['payouts'][$p1->id]);
        $this->assertSame(49100, $p1->fresh()->coins);
        $this->assertSame(28650, $p2->fresh()->coins);
        $this->assertSame(30000, $p3->fresh()->coins);
        $this->assertSame(2250, $finalState['commission_amount']);
    }
}
