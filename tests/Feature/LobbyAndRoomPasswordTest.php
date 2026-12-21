<?php

namespace Tests\Feature;

use App\Models\GameRoom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LobbyAndRoomPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_lobby_ensures_8_default_tables_exist(): void
    {
        $player = User::factory()->create(['coins' => 50000]);

        $response = $this->actingAs($player)->get('/lobby');

        $response->assertOk();
        $response->assertSee('BAN001');
        $response->assertSee('BAN008');
        $response->assertSee('data-target="coin-deposit"', false);
        $response->assertSee('data-target="coin-withdrawal"', false);
        $response->assertSee('data-lobby-section="coin-deposit"', false);
        $response->assertSee('data-lobby-section="coin-withdrawal"', false);
        $response->assertSee('data-comma-number', false);
        $this->assertSame(8, GameRoom::query()->where('room_code', 'like', 'BAN%')->count());
    }

    public function test_user_can_create_password_protected_room_and_others_must_enter_password(): void
    {
        $creator = User::factory()->create(['username' => 'creator1', 'coins' => 50000]);
        $guest = User::factory()->create(['username' => 'guest1', 'coins' => 50000]);

        $this->actingAs($creator)->post('/lobby/rooms', [
            'room_name' => 'Phòng Riêng Tư',
            'max_players' => 4,
            'min_coins' => '1,000',
            'ante' => '1,000',
            'room_password' => 'bi_mat_123',
        ])->assertRedirect('/games/cao-to');

        $room = GameRoom::query()->where('room_name', 'Phòng Riêng Tư')->firstOrFail();
        $this->assertTrue($room->hasPassword());
        $this->assertSame(1000, $room->ante);
        $this->assertSame(1000, $room->min_coins);
        $this->assertDatabaseHas('room_players', [
            'room_id' => $room->id,
            'user_id' => $creator->id,
        ]);

        // Guest without password is rejected
        $this->actingAs($guest)
            ->get("/games/cao-to?code={$room->room_code}")
            ->assertOk()
            ->assertSee('Phòng này có mật khẩu');

        $this->assertDatabaseMissing('room_players', [
            'room_id' => $room->id,
            'user_id' => $guest->id,
        ]);

        // Guest with wrong password is rejected
        $this->actingAs($guest)
            ->get("/games/cao-to?code={$room->room_code}&room_password=sai_roi")
            ->assertOk()
            ->assertSee('Mật khẩu phòng không đúng');

        // Guest with correct password joins
        $this->actingAs($guest)
            ->get("/games/cao-to?code={$room->room_code}&room_password=bi_mat_123")
            ->assertOk();

        $this->assertDatabaseHas('room_players', [
            'room_id' => $room->id,
            'user_id' => $guest->id,
        ]);
    }

    public function test_clicking_enter_game_joins_a_random_public_room(): void
    {
        $admin = User::factory()->admin()->create();
        $player = User::factory()->create(['coins' => 5000]);

        // Password-protected room should be skipped by random join
        $lockedRoom = GameRoom::query()->create([
            'room_code' => 'LOCK01',
            'game_type' => 'tien_len',
            'room_name' => 'Phòng Khóa',
            'password_hash' => bcrypt('secret'),
            'min_coins' => 0,
            'max_players' => 4,
            'status' => 'waiting',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($player)
            ->get('/games/cao-to?random=1')
            ->assertOk();

        $this->assertDatabaseHas('room_players', [
            'user_id' => $player->id,
        ]);
        $this->assertDatabaseMissing('room_players', [
            'room_id' => $lockedRoom->id,
            'user_id' => $player->id,
        ]);
    }
}
