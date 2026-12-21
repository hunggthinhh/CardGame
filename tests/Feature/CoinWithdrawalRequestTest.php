<?php

namespace Tests\Feature;

use App\Models\CoinTransaction;
use App\Models\CoinWithdrawalRequest;
use App\Models\User;
use App\Services\ZaloDepositRequestNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class CoinWithdrawalRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_player_can_submit_withdrawal_request_without_immediate_deduction(): void
    {
        $player = User::factory()->create(['coins' => 50000, 'username' => 'withdraw_player']);
        $zalo = Mockery::mock(ZaloDepositRequestNotifier::class);
        $zalo->shouldReceive('notifyWithdrawalAdmin')->once();
        $this->app->instance(ZaloDepositRequestNotifier::class, $zalo);

        $this->actingAs($player)
            ->post(route('coin-withdrawal-requests.store'), [
                'amount' => '25,000',
                'phone' => '+84 (912) 345-678',
            ])
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionMissing('warning');

        $this->assertSame(50000, $player->fresh()->coins);
        $this->assertDatabaseHas('coin_withdrawal_requests', [
            'user_id' => $player->id,
            'amount' => 25000,
            'phone' => '+84912345678',
            'status' => 'pending',
        ]);
    }

    public function test_player_cannot_request_more_coins_than_their_balance(): void
    {
        $player = User::factory()->create(['coins' => 5000]);

        $this->actingAs($player)
            ->post(route('coin-withdrawal-requests.store'), [
                'amount' => 5001,
                'phone' => '0912345678',
            ])
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('coin_withdrawal_requests', 0);
    }

    public function test_admin_approval_deducts_coins_once(): void
    {
        $admin = User::factory()->admin()->create();
        $player = User::factory()->create(['coins' => 50000]);
        $withdrawalRequest = CoinWithdrawalRequest::query()->create([
            'user_id' => $player->id,
            'amount' => 18000,
            'phone' => '0912345678',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.withdrawal-requests.approve', $withdrawalRequest), ['review_note' => 'Đã xử lý'])
            ->assertRedirect(route('admin.withdrawal-requests'))
            ->assertSessionHas('success');

        $this->assertSame(32000, $player->fresh()->coins);
        $this->assertDatabaseHas(CoinTransaction::class, [
            'user_id' => $player->id,
            'admin_id' => $admin->id,
            'amount' => -18000,
            'balance_after' => 32000,
            'reason' => 'Rút xu theo yêu cầu #'.$withdrawalRequest->id,
        ]);
        $this->assertDatabaseHas('coin_withdrawal_requests', [
            'id' => $withdrawalRequest->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
            'review_note' => 'Đã xử lý',
        ]);

        $this->post(route('admin.withdrawal-requests.approve', $withdrawalRequest))
            ->assertSessionHasErrors('request');
        $this->assertSame(32000, $player->fresh()->coins);
    }

    public function test_admin_cannot_approve_pending_withdrawal_if_balance_was_spent(): void
    {
        $admin = User::factory()->admin()->create();
        $player = User::factory()->create(['coins' => 10000]);
        $firstRequest = CoinWithdrawalRequest::query()->create([
            'user_id' => $player->id,
            'amount' => 8000,
            'phone' => '0912345678',
        ]);
        $secondRequest = CoinWithdrawalRequest::query()->create([
            'user_id' => $player->id,
            'amount' => 8000,
            'phone' => '0912345678',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.withdrawal-requests.approve', $firstRequest))
            ->assertSessionHas('success');

        $this->post(route('admin.withdrawal-requests.approve', $secondRequest))
            ->assertSessionHasErrors('request');

        $this->assertSame(2000, $player->fresh()->coins);
        $this->assertDatabaseHas('coin_withdrawal_requests', [
            'id' => $secondRequest->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('coin_transactions', 1);
    }

    public function test_rejected_withdrawal_request_does_not_change_balance(): void
    {
        $admin = User::factory()->admin()->create();
        $player = User::factory()->create(['coins' => 15000]);
        $withdrawalRequest = CoinWithdrawalRequest::query()->create([
            'user_id' => $player->id,
            'amount' => 10000,
            'phone' => '0912345678',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.withdrawal-requests.reject', $withdrawalRequest), ['review_note' => 'Không đủ điều kiện'])
            ->assertRedirect(route('admin.withdrawal-requests'))
            ->assertSessionHas('success');

        $this->assertSame(15000, $player->fresh()->coins);
        $this->assertDatabaseCount('coin_transactions', 0);
    }

    public function test_admin_can_review_withdrawal_and_contact_player(): void
    {
        $admin = User::factory()->admin()->create();
        $player = User::factory()->create(['display_name' => 'Người rút']);
        $withdrawalRequest = CoinWithdrawalRequest::query()->create([
            'user_id' => $player->id,
            'amount' => 12000,
            'phone' => '0912345678',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.withdrawal-requests'))
            ->assertOk()
            ->assertSee('Người rút')
            ->assertSee('tel:0912345678', false)
            ->assertSee(route('admin.withdrawal-requests.approve', $withdrawalRequest), false);

        $liveResponse = $this->actingAs($admin)
            ->getJson(route('admin.withdrawal-requests'))
            ->assertOk()
            ->assertJsonStructure(['version', 'html']);
        $this->assertStringContainsString('Người rút', $liveResponse->json('html'));

        $this->getJson('/notifications/coins')
            ->assertJsonPath('pending_deposit_count', 0)
            ->assertJsonPath('pending_withdrawal_count', 1);
    }
}
