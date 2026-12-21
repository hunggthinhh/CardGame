<?php

namespace Tests\Feature;

use App\Models\CoinDepositRequest;
use App\Models\CoinTransaction;
use App\Models\User;
use App\Services\ZaloDepositRequestNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Mockery;
use Tests\TestCase;

class CoinDepositRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_player_can_submit_deposit_request_with_phone_and_zalo_notification(): void
    {
        $player = User::factory()->create(['username' => 'deposit_player']);
        $zalo = Mockery::mock(ZaloDepositRequestNotifier::class);
        $zalo->shouldReceive('notifyAdmin')->once();
        $this->app->instance(ZaloDepositRequestNotifier::class, $zalo);

        $this->actingAs($player)
            ->post(route('coin-deposit-requests.store'), [
                'amount' => '25,000',
                'phone' => '+84 (912) 345-678',
            ])
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionMissing('warning');

        $this->assertDatabaseHas('coin_deposit_requests', [
            'user_id' => $player->id,
            'amount' => 25000,
            'phone' => '+84912345678',
            'status' => 'pending',
        ]);
    }

    public function test_admin_approval_credits_coins_once(): void
    {
        $admin = User::factory()->admin()->create();
        $player = User::factory()->create(['coins' => 50000]);
        $depositRequest = CoinDepositRequest::query()->create([
            'user_id' => $player->id,
            'amount' => 18000,
            'phone' => '0912345678',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.deposit-requests.approve', $depositRequest), ['review_note' => 'Đã nhận chuyển khoản'])
            ->assertRedirect(route('admin.deposit-requests'))
            ->assertSessionHas('success');

        $this->assertSame(68000, $player->fresh()->coins);
        $this->assertDatabaseHas(CoinTransaction::class, [
            'user_id' => $player->id,
            'admin_id' => $admin->id,
            'amount' => 18000,
            'balance_after' => 68000,
            'reason' => 'Nạp xu theo yêu cầu #'.$depositRequest->id,
        ]);
        $this->assertDatabaseHas('coin_deposit_requests', [
            'id' => $depositRequest->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
            'review_note' => 'Đã nhận chuyển khoản',
        ]);

        $this->post(route('admin.deposit-requests.approve', $depositRequest))
            ->assertSessionHasErrors('request');
        $this->assertSame(68000, $player->fresh()->coins);
    }

    public function test_admin_can_review_request_and_contact_player_from_request_page(): void
    {
        $admin = User::factory()->admin()->create();
        $player = User::factory()->create(['display_name' => 'Người nạp']);
        $depositRequest = CoinDepositRequest::query()->create([
            'user_id' => $player->id,
            'amount' => 12000,
            'phone' => '0912345678',
        ]);
        $this->actingAs($admin)
            ->get(route('admin.deposit-requests'))
            ->assertOk()
            ->assertSee('Người nạp')
            ->assertSee('tel:0912345678', false)
            ->assertSee(route('admin.deposit-requests.approve', $depositRequest), false);

        $liveResponse = $this->actingAs($admin)
            ->getJson(route('admin.deposit-requests'))
            ->assertOk()
            ->assertJsonStructure(['version', 'html']);
        $this->assertStringContainsString('Người nạp', $liveResponse->json('html'));

        $this->getJson('/notifications/coins')
            ->assertJsonPath('pending_deposit_count', 1)
            ->assertJsonPath('pending_withdrawal_count', 0);
    }

    public function test_request_is_kept_when_zalo_is_not_configured(): void
    {
        Config::set('services.zalo.oa_access_token', '');
        Config::set('services.zalo.admin_user_id', '');
        $player = User::factory()->create();

        $this->actingAs($player)
            ->post(route('coin-deposit-requests.store'), [
                'amount' => 10000,
                'phone' => '0912345678',
            ])
            ->assertRedirect()
            ->assertSessionHas('warning', 'Yêu cầu đã được lưu nhưng chưa gửi được thông báo Zalo.');

        $this->assertDatabaseHas('coin_deposit_requests', [
            'user_id' => $player->id,
            'amount' => 10000,
            'status' => 'pending',
        ]);
    }

    public function test_rejected_request_does_not_change_player_balance(): void
    {
        $admin = User::factory()->admin()->create();
        $player = User::factory()->create(['coins' => 15000]);
        $depositRequest = CoinDepositRequest::query()->create([
            'user_id' => $player->id,
            'amount' => 10000,
            'phone' => '0912345678',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.deposit-requests.reject', $depositRequest), ['review_note' => 'Không thấy giao dịch'])
            ->assertRedirect(route('admin.deposit-requests'))
            ->assertSessionHas('success');

        $this->assertSame(15000, $player->fresh()->coins);
        $this->assertDatabaseCount('coin_transactions', 0);
    }
}
