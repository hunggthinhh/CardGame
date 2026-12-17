<?php

namespace Tests\Unit;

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
}
