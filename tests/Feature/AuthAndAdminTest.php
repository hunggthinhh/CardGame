<?php

namespace Tests\Feature;

use App\Models\CoinTransaction;
use App\Models\GameHistory;
use App\Models\GameRoom;
use App\Models\RoomPlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AuthAndAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_provisions_fixed_admin_and_allows_admin_login(): void
    {
        $this->get('/login')->assertOk();

        $response = $this->post('/login', [
            'username' => config('cardgame.admin_username'),
            'password' => config('cardgame.admin_password'),
        ]);

        $response->assertRedirect('/admin');
        $this->assertAuthenticated();
        $this->get('/admin')->assertOk()->assertSee('Tổng quan');
        $this->get('/admin/overview')->assertOk();
        $this->get('/')->assertRedirect('/admin');
        $managementPage = $this->get('/admin/manage')
            ->assertOk()
            ->assertSee('Quản lý tài khoản người chơi')
            ->assertSee('Hoa hồng hôm nay')
            ->assertSee('data-target="all">Tổng quan', false)
            ->assertSee('data-admin-section="overview"', false)
            ->assertDontSee('Tất cả mục');
        $this->assertLessThan(
            strpos($managementPage->getContent(), 'Quản lý tài khoản người chơi'),
            strpos($managementPage->getContent(), 'Hoa hồng hôm nay')
        );
    }

    public function test_register_is_disabled(): void
    {
        $this->get('/register')->assertStatus(403);
    }

    public function test_locked_user_cannot_login_and_player_cannot_access_admin(): void
    {
        $locked = User::factory()->locked()->create([
            'username' => 'locked_user',
            'password_hash' => Hash::make('secret123'),
        ]);

        $this->post('/login', [
            'username' => $locked->username,
            'password' => 'secret123',
        ])->assertSessionHasErrors('username');
        $this->assertGuest();

        $player = User::factory()->create([
            'username' => 'player_one',
            'password_hash' => Hash::make('secret123'),
        ]);

        $this->post('/login', [
            'username' => $player->username,
            'password' => 'secret123',
        ])->assertRedirect('/lobby');

        $this->get('/lobby')->assertOk();
        $this->get('/admin')->assertStatus(403);
    }

    public function test_admin_can_create_manage_players_adjust_coins_and_manage_rooms(): void
    {
        $admin = User::factory()->admin()->create([
            'username' => 'admin',
            'password_hash' => Hash::make('Admin@CardGame2026!'),
        ]);

        $this->actingAs($admin);

        $this->post('/admin/users', [
            'username' => 'player_new',
            'display_name' => 'Người chơi mới',
            'password' => 'password123',
            'initial_coins' => '50,000',
        ])->assertRedirect('/admin/manage');

        $player = User::query()->where('username', 'player_new')->firstOrFail();
        $this->assertSame(50000, $player->coins);
        $this->assertSame('password123', $player->decryptedPassword());
        $this->assertDatabaseHas(CoinTransaction::class, [
            'user_id' => $player->id,
            'amount' => 50000,
            'balance_after' => 50000,
        ]);

        // Admin changes player password and can view the updated password
        $this->post("/admin/users/{$player->id}/password", [
            'new_password' => 'NewPass@999',
        ])->assertRedirect('/admin/manage');
        $player->refresh();
        $this->assertSame('NewPass@999', $player->decryptedPassword());
        $this->assertTrue(Hash::check('NewPass@999', $player->password_hash));

        $this->post("/admin/users/{$player->id}/coins", [
            'amount' => '25,000',
            'operation' => 'deposit',
            'reason' => 'Thưởng sự kiện',
        ])->assertRedirect('/admin/manage');
        $this->assertSame(75000, $player->fresh()->coins);

        $this->post("/admin/users/{$player->id}/coins", [
            'amount' => '25,00',
            'operation' => 'deposit',
        ])->assertSessionHasErrors('amount');
        $this->assertSame(75000, $player->fresh()->coins);

        $this->post("/admin/users/{$player->id}/coins", [
            'amount' => 5000,
            'operation' => 'withdraw',
        ])->assertRedirect('/admin/manage');
        $this->assertSame(70000, $player->fresh()->coins);

        $this->post("/admin/users/{$player->id}/coins", [
            'amount' => 25000,
            'operation' => 'deposit',
            'reason' => 'Thưởng sự kiện',
        ])->assertRedirect('/admin/manage');
        $this->assertSame(95000, $player->fresh()->coins);

        // Admin also receives notification on admin bell
        $this->actingAs($admin)
            ->getJson('/notifications/coins')
            ->assertOk()
            ->assertJsonPath('unread_count', 4)
            ->assertJsonPath('items.0.title', 'Đã nạp thành công 25,000 xu cho Người chơi mới');

        $this->actingAs($admin)
            ->postJson('/notifications/coins/read')
            ->assertOk();

        $this->actingAs($admin)
            ->getJson('/notifications/coins')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        // Player receives unread coin notification and can mark it as read
        $this->actingAs($player)
            ->getJson('/notifications/coins')
            ->assertOk()
            ->assertJsonPath('coins', 95000)
            ->assertJsonPath('unread_count', 4)
            ->assertJsonPath('items.0.amount', 25000)
            ->assertJsonPath('items.0.title', 'Đã nạp thành công 25,000 xu')
            ->assertJsonPath('items.0.reason', 'Thưởng sự kiện');

        $this->actingAs($player)
            ->postJson('/notifications/coins/read')
            ->assertOk();

        $this->actingAs($player)
            ->getJson('/notifications/coins')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($admin);

        $this->get('/admin/manage')
            ->assertOk()
            ->assertSee('Lịch sử nạp / rút xu')
            ->assertSee('Thưởng sự kiện');

        $this->post("/admin/users/{$player->id}/coins", [
            'amount' => 200000,
            'operation' => 'withdraw',
        ])->assertSessionHasErrors('admin');
        $this->assertSame(95000, $player->fresh()->coins);

        $this->post("/admin/users/{$player->id}/status", ['status' => 'locked'])
            ->assertRedirect('/admin/manage');
        $this->assertSame('locked', $player->fresh()->status);

        // Cannot lock fixed admin
        $this->post("/admin/users/{$admin->id}/status", ['status' => 'locked'])
            ->assertSessionHasErrors('admin');
        $this->assertSame('active', $admin->fresh()->status);

        $this->post('/admin/rooms', [
            'room_name' => 'Phòng VIP',
            'max_players' => 4,
            'min_coins' => '1,000',
            'ante' => '1,000',
            'room_password' => 'vip123',
        ])->assertRedirect('/admin/manage');

        $room = GameRoom::query()->firstOrFail();
        $this->assertSame('waiting', $room->status);
        $this->assertSame(6, strlen($room->room_code));
        $this->assertSame(1000, $room->ante);
        $this->assertSame(1000, $room->min_coins);
        $this->assertTrue($room->hasPassword());

        RoomPlayer::query()->create([
            'room_id' => $room->id,
            'user_id' => $player->id,
            'seat_no' => 0,
        ]);

        $this->post("/admin/rooms/{$room->id}/close")->assertRedirect('/admin/manage');
        $this->assertSame('finished', $room->fresh()->status);
        $this->assertDatabaseCount('room_players', 0);

        // Admin can delete player account cleanly
        $this->post("/admin/users/{$player->id}/delete")->assertRedirect('/admin/manage');
        $this->assertDatabaseMissing('users', ['id' => $player->id]);

        // Cannot delete fixed admin
        $this->post("/admin/users/{$admin->id}/delete")->assertSessionHasErrors('admin');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_can_view_a_players_paginated_coin_history(): void
    {
        $admin = User::factory()->admin()->create();
        $player = User::factory()->create(['coins' => 100000]);

        foreach (range(1, 26) as $number) {
            CoinTransaction::query()->create([
                'user_id' => $player->id,
                'admin_id' => $admin->id,
                'amount' => 100,
                'balance_after' => 100000 + ($number * 100),
                'reason' => "History record {$number}.",
                'created_at' => now()->subMinutes($number),
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.users.coins.history', $player))
            ->assertOk()
            ->assertViewHas('transactions', fn ($transactions) => $transactions->total() === 26
                && $transactions->count() === 25)
            ->assertSee('History record 26.')
            ->assertDontSee('History record 1.');

        $this->get(route('admin.users.coins.history', $player).'?page=2')
            ->assertOk()
            ->assertSee('History record 1.')
            ->assertDontSee('History record 26.');
    }

    public function test_admin_overview_shows_top_ten_depositors_excluding_initial_coins_and_game_winnings(): void
    {
        $admin = User::factory()->admin()->create();
        $depositors = [];

        foreach (range(1, 11) as $number) {
            $player = User::factory()->create([
                'username' => "depositor_{$number}",
                'display_name' => "Depositor {$number}",
            ]);
            $depositors[] = $player->id;

            CoinTransaction::query()->create([
                'user_id' => $player->id,
                'admin_id' => $admin->id,
                'amount' => $number * 1000,
                'balance_after' => $number * 1000,
                'reason' => 'Admin nạp xu',
            ]);
        }

        $newPlayer = User::factory()->create([
            'username' => 'initial_user',
            'display_name' => 'Initial User',
        ]);
        CoinTransaction::query()->create([
            'user_id' => $newPlayer->id,
            'admin_id' => $admin->id,
            'amount' => 999999,
            'balance_after' => 999999,
            'reason' => 'Cấp xu khởi tạo khi tạo tài khoản',
        ]);

        $winner = User::factory()->create([
            'username' => 'game_winner',
            'display_name' => 'Game Winner',
        ]);
        CoinTransaction::query()->create([
            'user_id' => $winner->id,
            'admin_id' => null,
            'amount' => 999999,
            'balance_after' => 999999,
            'reason' => 'Nhận quỹ Cào Tố',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.overview'))
            ->assertOk()
            ->assertSee('Top 10 người nạp xu nhiều nhất')
            ->assertSee('Hoa hồng được tính 4,5%')
            ->assertViewHas('topDepositors', function ($topDepositors) use ($depositors, $newPlayer, $winner): bool {
                $topDepositorIds = $topDepositors->pluck('id')->all();

                return count($topDepositorIds) === 10
                    && $topDepositorIds === array_reverse(array_slice($depositors, 1))
                    && ! in_array($newPlayer->id, $topDepositorIds, true)
                    && ! in_array($winner->id, $topDepositorIds, true);
            });
    }

    public function test_admin_overview_sums_recorded_commissions_by_day_month_and_all_time(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([
            ['commission' => 100, 'played_at' => now()->setDate(2026, 12, 23)->setTime(10, 0)],
            ['commission' => 200, 'played_at' => now()->setDate(2026, 12, 21)->setTime(10, 0)],
            ['commission' => 300, 'played_at' => now()->setDate(2026, 12, 1)->setTime(10, 0)],
            ['commission' => 400, 'played_at' => now()->setDate(2026, 11, 30)->setTime(10, 0)],
        ] as $game) {
            GameHistory::query()->forceCreate([
                'game_type' => 'tien_len',
                'summary' => 'Test game',
                'pot_amount' => $game['commission'] * 20,
                'commission_amount' => $game['commission'],
                'played_at' => $game['played_at'],
            ]);
        }

        $this->travelTo(now()->setDate(2026, 12, 23)->setTime(12, 0));

        $this->actingAs($admin)
            ->get(route('admin.overview', ['period' => 'day']))
            ->assertOk()
            ->assertViewHas('periodCommission', 100)
            ->assertViewHas('periodGames', 1)
            ->assertViewHas('totalCommission', 1000);

        $this->get(route('admin.overview', ['period' => 'week']))
            ->assertOk()
            ->assertViewHas('periodCommission', 300)
            ->assertViewHas('periodGames', 2);

        $this->get(route('admin.overview', ['period' => 'month']))
            ->assertOk()
            ->assertViewHas('periodCommission', 600)
            ->assertViewHas('periodGames', 3);
    }

    public function test_admin_can_export_filtered_coin_transactions_as_xlsx(): void
    {
        $admin = User::factory()->admin()->create([
            'username' => 'excel_admin',
            'display_name' => 'Excel Admin',
        ]);
        $player = User::factory()->create([
            'username' => 'excel_player',
            'display_name' => 'Excel Player',
        ]);
        $otherPlayer = User::factory()->create([
            'username' => 'other_player',
            'display_name' => 'Other Player',
        ]);

        CoinTransaction::query()->create([
            'user_id' => $player->id,
            'admin_id' => $admin->id,
            'amount' => 12000,
            'balance_after' => 12000,
            'reason' => 'Nạp kiểm thử',
        ]);
        CoinTransaction::query()->create([
            'user_id' => $otherPlayer->id,
            'admin_id' => $admin->id,
            'amount' => 5000,
            'balance_after' => 5000,
            'reason' => 'Giao dịch không khớp lọc',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.coins.export', [
                'player' => 'excel_player',
                'admin' => 'excel_admin',
                'date' => now()->format('Y-m-d'),
            ]))
            ->assertOk();

        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type')
        );

        $temporaryFile = tempnam(sys_get_temp_dir(), 'coin-export-');
        try {
            file_put_contents($temporaryFile, $response->streamedContent());
            $rows = IOFactory::load($temporaryFile)->getActiveSheet()->toArray();
            $this->assertCount(2, $rows);
            $this->assertSame('excel_player', $rows[1][2]);
            $this->assertSame('Excel Player', $rows[1][3]);
            $this->assertSame('Nạp', $rows[1][4]);
            $this->assertSame('12,000', $rows[1][5]);
            $this->assertSame('Nạp kiểm thử', $rows[1][7]);
        } finally {
            unlink($temporaryFile);
        }

        $this->actingAs($player)
            ->get(route('admin.coins.export'))
            ->assertForbidden();
    }

    public function test_admin_can_assign_partial_permissions_to_staff_user(): void
    {
        $admin = User::factory()->admin()->create([
            'username' => 'admin',
            'password_hash' => Hash::make('Admin@CardGame2026!'),
        ]);
        $staff = User::factory()->create([
            'username' => 'staff_one',
            'display_name' => 'Quản lý 1',
        ]);

        // Admin grants only create_room and manage_rooms
        $this->actingAs($admin)->post("/admin/users/{$staff->id}/permissions", [
            'permissions' => ['create_room', 'manage_rooms'],
        ])->assertRedirect('/admin/manage');

        $staff->refresh();
        $this->assertTrue($staff->hasAnyAdminPermission());
        $this->assertTrue($staff->hasPermission('create_room'));
        $this->assertFalse($staff->hasPermission('create_user'));
        $this->actingAs($staff)->get('/admin')
            ->assertOk()
            ->assertDontSee('Hoa hồng');

        // Staff without player-management permission is sent to the management page
        $response = $this->actingAs($staff)->get('/admin/manage');
        $response->assertOk();
        $response->assertSee('Tạo phòng Cào Tố');
        $response->assertDontSee('Phân quyền quản lý');
        $response->assertDontSee('Tạo tài khoản cho người chơi');

        // Staff can create room
        $this->actingAs($staff)->post('/admin/rooms', [
            'room_name' => 'Phòng Staff',
            'max_players' => 4,
            'min_coins' => 0,
        ])->assertRedirect('/admin/manage');

        // Staff cannot create user or change permissions
        $this->actingAs($staff)->post('/admin/users', [
            'username' => 'unauthorized',
            'display_name' => 'Blocked',
            'password' => 'password123',
            'initial_coins' => 1000,
        ])->assertStatus(403);

        $this->actingAs($staff)->post("/admin/users/{$staff->id}/permissions", [
            'permissions' => ['create_user'],
        ])->assertStatus(403);
    }

    public function test_closed_default_room_stays_hidden_from_user_lobby_until_reopened(): void
    {
        $admin = User::factory()->admin()->create([
            'username' => 'admin',
            'password_hash' => Hash::make('Admin@CardGame2026!'),
        ]);
        $player = User::factory()->create(['coins' => 50000]);

        // Ensure default tables exist
        $this->actingAs($player)->get('/lobby')->assertOk()->assertSee('BAN001');

        $ban1 = GameRoom::query()->where('room_code', 'BAN001')->firstOrFail();

        // Admin closes BAN001
        $this->actingAs($admin)->post("/admin/rooms/{$ban1->id}/close")->assertRedirect('/admin/manage');

        // User lobby must NOT show BAN001 anymore
        $this->actingAs($player)->get('/lobby')->assertOk()->assertDontSee('BAN001');

        // Admin reopens BAN001 -> shows up in lobby again
        $this->actingAs($admin)->post("/admin/rooms/{$ban1->id}/reopen")->assertRedirect('/admin/manage');
        $this->actingAs($player)->get('/lobby')->assertOk()->assertSee('BAN001');

        // Admin deletes BAN001 -> removed from DB and stays gone from lobby
        $this->actingAs($admin)->post("/admin/rooms/{$ban1->id}/delete")->assertRedirect('/admin/manage');
        $this->assertDatabaseMissing('game_rooms', ['id' => $ban1->id]);
        $this->actingAs($player)->get('/lobby')->assertOk()->assertDontSee('BAN001');
    }
}
