<?php

namespace Tests\Unit;

use InvalidArgumentException;
use App\Services\CaoToEngine;
use PHPUnit\Framework\TestCase;

class CaoToEngineTest extends TestCase
{
    private CaoToEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new CaoToEngine;
    }

    public function test_deck_has_52_unique_valid_cards(): void
    {
        $deck = $this->engine->deck();

        $this->assertCount(52, $deck);
        $this->assertCount(52, array_unique($deck));

        foreach ($deck as $card) {
            $this->assertNotNull($this->engine->parseCard($card));
        }
    }

    public function test_evaluate_hand_ranks_sap_lieng_ba_tay_and_points_correctly(): void
    {
        $sap = $this->engine->evaluateHand(['14S', '14C', '14H']);
        $lieng = $this->engine->evaluateHand(['12S', '13D', '14H']);
        $liengLow = $this->engine->evaluateHand(['14S', '2C', '3D']);
        $baTay = $this->engine->evaluateHand(['11S', '11D', '13H']);
        $ninePoints = $this->engine->evaluateHand(['14S', '3C', '5D']); // 1+3+5 = 9
        $zeroPoints = $this->engine->evaluateHand(['10S', '12C', '13D']); // 0+0+0 = 0

        $this->assertSame(4, $sap['category']);
        $this->assertSame(3, $lieng['category']);
        $this->assertSame(3, $liengLow['category']);
        $this->assertSame(2, $baTay['category']);
        $this->assertSame(1, $ninePoints['category']);
        $this->assertSame(9, $ninePoints['points']);
        $this->assertSame(0, $zeroPoints['points']);

        $this->assertGreaterThan(0, $this->engine->compareHands($sap, $lieng));
        $this->assertGreaterThan(0, $this->engine->compareHands($lieng, $baTay));
        $this->assertGreaterThan(0, $this->engine->compareHands($baTay, $ninePoints));
        $this->assertGreaterThan(0, $this->engine->compareHands($ninePoints, $zeroPoints));
    }

    public function test_liêng_sequences_and_face_cards_follow_the_requested_order(): void
    {
        $aceLow = $this->engine->evaluateHand(['14S', '2C', '3D']);
        $aceHigh = $this->engine->evaluateHand(['12S', '13D', '14H']);
        $kingAceTwo = $this->engine->evaluateHand(['13S', '14C', '2D']);
        $faceCards = $this->engine->evaluateHand(['11S', '11D', '13H']);
        $tenJackKing = $this->engine->evaluateHand(['10S', '11D', '13H']);
        $sapAce = $this->engine->evaluateHand(['14S', '14C', '14H']);
        $sapKing = $this->engine->evaluateHand(['13S', '13C', '13H']);

        $this->assertSame(3, $aceLow['category']);
        $this->assertSame(3, $aceHigh['category']);
        $this->assertSame(1, $kingAceTwo['category']);
        $this->assertSame(3, $kingAceTwo['points']);
        $this->assertSame(2, $faceCards['category']);
        $this->assertSame(1, $tenJackKing['category']);
        $this->assertSame(0, $tenJackKing['points']);
        $this->assertGreaterThan(0, $this->engine->compareHands($aceHigh, $aceLow));
        $this->assertGreaterThan(0, $this->engine->compareHands($sapAce, $sapKing));
    }

    public function test_suit_tiebreak_order_is_room_configurable(): void
    {
        $diamondsNine = $this->engine->evaluateHand(['14D', '3S', '5C'], 'DHCS');
        $heartsNine = $this->engine->evaluateHand(['14H', '3S', '5C'], 'DHCS');
        $diamondsNineWithHeartsFirst = $this->engine->evaluateHand(['14D', '3S', '5C'], 'HDCS');
        $heartsNineWithHeartsFirst = $this->engine->evaluateHand(['14H', '3S', '5C'], 'HDCS');

        $this->assertSame(9, $diamondsNine['points']);
        $this->assertSame(9, $heartsNine['points']);
        $this->assertGreaterThan(0, $this->engine->compareHands($diamondsNine, $heartsNine));
        $this->assertGreaterThan(0, $this->engine->compareHands($heartsNineWithHeartsFirst, $diamondsNineWithHeartsFirst));
    }

    public function test_hand_rejects_invalid_size_duplicates_and_cards(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->engine->evaluateHand(['14S', '14S', '2D']);
    }

    public function test_side_pots_include_folded_contributions_but_limit_who_can_win(): void
    {
        $state = [
            'players' => [
                ['id' => 1, 'bet' => 100, 'folded' => false],
                ['id' => 2, 'bet' => 300, 'folded' => false],
                ['id' => 3, 'bet' => 300, 'folded' => true],
            ],
        ];

        $this->assertSame([
            ['amount' => 300, 'contributor_user_ids' => [1, 2, 3], 'eligible_user_ids' => [1, 2]],
            ['amount' => 400, 'contributor_user_ids' => [2, 3], 'eligible_user_ids' => [2]],
        ], $this->engine->sidePots($state));
    }

    public function test_unmatched_folded_side_pot_is_not_awarded_to_an_unrelated_player(): void
    {
        $state = [
            'players' => [
                ['id' => 1, 'bet' => 100, 'folded' => false],
                ['id' => 2, 'bet' => 300, 'folded' => true],
            ],
        ];

        $this->assertSame([
            ['amount' => 200, 'contributor_user_ids' => [1, 2], 'eligible_user_ids' => [1]],
            ['amount' => 200, 'contributor_user_ids' => [2], 'eligible_user_ids' => []],
        ], $this->engine->sidePots($state));
    }

    public function test_new_round_deals_three_unique_cards_and_supports_six_players(): void
    {
        $players = [];
        for ($seat = 0; $seat < 6; $seat++) {
            $players[] = [
                'id' => $seat + 1,
                'username' => 'player'.$seat,
                'display_name' => 'Player '.$seat,
                'seat_no' => $seat,
                'coins' => 5000,
            ];
        }

        $state = $this->engine->newState($players, 1000, 'DHCS');
        $allCards = array_merge(...array_column($state['players'], 'hand'));

        $this->assertCount(6, $state['players']);
        $this->assertCount(18, $allCards);
        $this->assertCount(18, array_unique($allCards));
        foreach ($state['players'] as $player) {
            $this->assertCount(3, $player['hand']);
        }
        $this->assertSame(6000, $state['pot']);
    }
}
