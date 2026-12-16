<?php

namespace Tests\Unit;

use App\Services\TienLenEngine;
use PHPUnit\Framework\TestCase;

class TienLenEngineTest extends TestCase
{
    private TienLenEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new TienLenEngine;
    }

    public function test_deck_has_52_unique_valid_cards(): void
    {
        $deck = $this->engine->deck();

        $this->assertCount(52, $deck);
        $this->assertCount(52, array_unique($deck));

        foreach ($deck as $card) {
            $this->assertGreaterThan(0, $this->engine->cardValue($card));
        }
    }

    public function test_new_state_deals_13_cards_and_assigns_turn_to_three_spades(): void
    {
        $state = $this->engine->newState([
            ['id' => 10, 'username' => 'p1', 'display_name' => 'Player 1', 'seat_no' => 0],
            ['id' => 20, 'username' => 'p2', 'display_name' => 'Player 2', 'seat_no' => 1],
        ]);

        $this->assertSame('playing', $state['status']);
        $this->assertCount(13, $state['players'][0]['hand']);
        $this->assertCount(13, $state['players'][1]['hand']);

        $turnPlayer = collect($state['players'])->firstWhere('id', $state['turn_user_id']);
        $this->assertNotNull($turnPlayer);
        $this->assertContains('3S', $turnPlayer['hand']);
    }

    public function test_classify_identifies_valid_and_invalid_combinations(): void
    {
        $this->assertSame('single', $this->engine->classify(['3S'])['type']);
        $this->assertSame('pair', $this->engine->classify(['7S', '7H'])['type']);
        $this->assertSame('triple', $this->engine->classify(['9S', '9C', '9D'])['type']);
        $this->assertSame('quad', $this->engine->classify(['10S', '10C', '10D', '10H'])['type']);
        $this->assertSame('straight', $this->engine->classify(['3S', '4H', '5D'])['type']);
        $this->assertSame('double_straight', $this->engine->classify(['3S', '3C', '4D', '4H', '5S', '5H'])['type']);

        // 2 cannot be in a straight or double straight
        $this->assertNull($this->engine->classify(['13S', '14H', '15D']));
        $this->assertNull($this->engine->classify(['3S', '4D']));
        $this->assertNull($this->engine->classify([]));
    }

    public function test_beats_enforces_standard_and_special_tien_len_rules(): void
    {
        $threeSpades = $this->engine->classify(['3S']);
        $threeHearts = $this->engine->classify(['3H']);
        $twoHearts = $this->engine->classify(['15H']);
        $pairTwo = $this->engine->classify(['15S', '15H']);
        $quadFour = $this->engine->classify(['4S', '4C', '4D', '4H']);
        $threePairs = $this->engine->classify(['3S', '3C', '4S', '4C', '5S', '5C']);
        $fourPairs = $this->engine->classify(['3S', '3C', '4S', '4C', '5S', '5C', '6S', '6C']);

        $this->assertTrue($this->engine->beats($threeHearts, $threeSpades));
        $this->assertFalse($this->engine->beats($threeSpades, $threeHearts));
        $this->assertTrue($this->engine->beats($quadFour, $twoHearts));
        $this->assertTrue($this->engine->beats($quadFour, $pairTwo));
        $this->assertTrue($this->engine->beats($threePairs, $twoHearts));
        $this->assertFalse($this->engine->beats($threePairs, $pairTwo));
        $this->assertTrue($this->engine->beats($fourPairs, $pairTwo));
        $this->assertTrue($this->engine->beats($fourPairs, $quadFour));
    }
}
