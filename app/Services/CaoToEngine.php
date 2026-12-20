<?php

namespace App\Services;

use InvalidArgumentException;

class CaoToEngine
{
    /**
     * @return list<string>
     */
    public function deck(): array
    {
        $deck = [];

        foreach (['S', 'C', 'D', 'H'] as $suit) {
            for ($rank = 2; $rank <= 14; $rank++) {
                $deck[] = $rank.$suit;
            }
        }

        for ($i = count($deck) - 1; $i > 0; $i--) {
            $swap = random_int(0, $i);
            [$deck[$i], $deck[$swap]] = [$deck[$swap], $deck[$i]];
        }

        return $deck;
    }

    /**
     * Suit order is strongest to weakest, e.g. DHCS means diamonds > hearts > clubs > spades.
     *
     * @return array{rank: int, suit: int, suit_code: string, value: int}|null
     */
    public function parseCard(string $card, string $suitOrder = 'DHCS'): ?array
    {
        if (! preg_match('/^(1[0-4]|[2-9])([SCDH])$/', $card, $matches)) {
            return null;
        }

        $order = $this->suitOrderValues($suitOrder);
        $rank = (int) $matches[1];
        $suitCode = $matches[2];
        $suit = $order[$suitCode];

        return [
            'rank' => $rank,
            'suit' => $suit,
            'suit_code' => $suitCode,
            'value' => ($rank * 4) + $suit,
        ];
    }

    /**
     * @param  list<string>  $cards
     * @return array{category: int, label: string, points: int, tie: list<int>}
     */
    public function evaluateHand(array $cards, string $suitOrder = 'DHCS'): array
    {
        if (count($cards) !== 3 || count(array_unique($cards)) !== 3) {
            throw new InvalidArgumentException('A Liêng hand must contain three different cards.');
        }

        $parsed = [];
        foreach ($cards as $card) {
            $parsedCard = $this->parseCard($card, $suitOrder);
            if ($parsedCard === null) {
                throw new InvalidArgumentException('The hand contains an invalid card.');
            }
            $parsed[] = $parsedCard;
        }

        $ranks = array_column($parsed, 'rank');
        sort($ranks);
        $highestCard = $this->highestCard($parsed);

        if ($ranks[0] === $ranks[1] && $ranks[1] === $ranks[2]) {
            $rankLabel = $this->rankLabel($ranks[0]);

            return [
                'category' => 4,
                'label' => 'Sáp '.$rankLabel,
                'points' => $ranks[0],
                'tie' => [$ranks[0], $highestCard['suit']],
            ];
        }

        $isAceLowStraight = $ranks === [2, 3, 14];
        $isStraight = $isAceLowStraight
            || ($ranks[0] + 1 === $ranks[1] && $ranks[1] + 1 === $ranks[2]);
        if ($isStraight) {
            $highRank = $isAceLowStraight ? 3 : $ranks[2];
            $highCard = $this->highestRankCard($parsed, $highRank);

            return [
                'category' => 3,
                'label' => 'Liêng '.$this->rankLabel($ranks[0]).'-'.$this->rankLabel($ranks[1]).'-'.$this->rankLabel($ranks[2]),
                'points' => $highRank,
                'tie' => [$highRank, $highCard['suit']],
            ];
        }

        if ($ranks[0] >= 11 && $ranks[2] <= 13) {
            return [
                'category' => 2,
                'label' => 'Ảnh',
                'points' => 10,
                'tie' => [$highestCard['suit'], $highestCard['rank']],
            ];
        }

        $sum = 0;
        foreach ($parsed as $card) {
            $sum += match ($card['rank']) {
                14 => 1,
                10, 11, 12, 13 => 0,
                default => $card['rank'],
            };
        }
        $points = $sum % 10;

        return [
            'category' => 1,
            'label' => $points.' điểm',
            'points' => $points,
            'tie' => [$points, $highestCard['suit'], $highestCard['rank']],
        ];
    }

    /**
     * @param  array{category: int, label: string, points: int, tie: list<int>}  $a
     * @param  array{category: int, label: string, points: int, tie: list<int>}  $b
     */
    public function compareHands(array $a, array $b): int
    {
        if ($a['category'] !== $b['category']) {
            return $a['category'] <=> $b['category'];
        }

        $length = max(count($a['tie']), count($b['tie']));
        for ($index = 0; $index < $length; $index++) {
            $left = $a['tie'][$index] ?? 0;
            $right = $b['tie'][$index] ?? 0;
            if ($left !== $right) {
                return $left <=> $right;
            }
        }

        return 0;
    }

    /**
     * @param  list<array<string, mixed>>  $players
     * @return array<string, mixed>
     */
    public function newState(array $players, int $ante, string $suitOrder = 'DHCS'): array
    {
        if (count($players) < 2 || count($players) > 6) {
            throw new InvalidArgumentException('A Liêng table must have two to six players.');
        }
        if ($ante < 1) {
            throw new InvalidArgumentException('The ante must be greater than zero.');
        }

        $this->suitOrderValues($suitOrder);
        $deck = $this->deck();
        $gamePlayers = [];
        usort($players, static fn (array $left, array $right): int => $left['seat_no'] <=> $right['seat_no']);

        foreach ($players as $index => $player) {
            $hand = array_slice($deck, $index * 3, 3);
            $coins = (int) ($player['coins'] ?? $ante);
            $gamePlayers[] = [
                'id' => (int) $player['id'],
                'username' => (string) $player['username'],
                'display_name' => (string) $player['display_name'],
                'seat_no' => (int) $player['seat_no'],
                'hand' => $hand,
                'evaluation' => $this->evaluateHand($hand, $suitOrder),
                'bet' => $ante,
                'stack' => max(0, $coins - $ante),
                'folded' => false,
                'acted' => false,
                'all_in' => $coins === $ante,
            ];
        }

        $firstToAct = null;
        foreach ($gamePlayers as $player) {
            if (! $player['all_in']) {
                $firstToAct = (int) $player['id'];
                break;
            }
        }

        return [
            'status' => 'playing',
            'round_id' => bin2hex(random_bytes(8)),
            'ante' => $ante,
            'pot' => $ante * count($gamePlayers),
            'current_bet' => $ante,
            'suit_order' => strtoupper($suitOrder),
            'players' => $gamePlayers,
            'turn_user_id' => $firstToAct,
            'winner_id' => null,
            'winners' => [],
            'payouts' => [],
            'showdown' => false,
            'message' => 'Ván Liêng bắt đầu! Mỗi người góp '.number_format($ante).' xu tiền sàn.',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $players
     */
    public function findPlayerIndex(array $players, int $userId): ?int
    {
        foreach ($players as $index => $player) {
            if ((int) $player['id'] === $userId) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function nextPlayerNeedingAction(array $state, int $fromIndex): ?int
    {
        $players = $state['players'];
        $count = count($players);

        for ($step = 1; $step <= $count; $step++) {
            $index = ($fromIndex + $step) % $count;
            $player = $players[$index];
            if (! $player['folded']
                && ! $player['all_in']
                && (! $player['acted'] || (int) $player['bet'] < (int) $state['current_bet'])) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<array{amount: int, contributor_user_ids: list<int>, eligible_user_ids: list<int>}>
     */
    public function sidePots(array $state): array
    {
        $levels = array_values(array_unique(array_filter(
            array_map(static fn (array $player): int => (int) $player['bet'], $state['players']),
            static fn (int $bet): bool => $bet > 0
        )));
        sort($levels);

        $pots = [];
        $previousLevel = 0;
        foreach ($levels as $level) {
            $contributors = array_filter(
                $state['players'],
                static fn (array $player): bool => (int) $player['bet'] >= $level
            );
            $eligible = array_values(array_map(
                static fn (array $player): int => (int) $player['id'],
                array_filter(
                    $contributors,
                    static fn (array $player): bool => ! $player['folded']
                )
            ));
            $amount = ($level - $previousLevel) * count($contributors);
            if ($amount > 0) {
                $pots[] = [
                    'amount' => $amount,
                    'contributor_user_ids' => array_values(array_map(
                        static fn (array $player): int => (int) $player['id'],
                        $contributors
                    )),
                    'eligible_user_ids' => $eligible,
                ];
            }
            $previousLevel = $level;
        }

        return $pots;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function publicState(array $state, int $currentUserId): array
    {
        $isFinished = $state['status'] === 'finished';
        $players = [];

        foreach ($state['players'] as $player) {
            $isMe = (int) $player['id'] === $currentUserId;
            $revealHand = $isMe || ($isFinished && ($state['showdown'] ?? false) && ! $player['folded']);

            $players[] = [
                'id' => (int) $player['id'],
                'username' => $player['username'],
                'display_name' => $player['display_name'],
                'seat_no' => (int) $player['seat_no'],
                'card_count' => count($player['hand']),
                'hand' => $revealHand ? $player['hand'] : null,
                'hand_label' => $revealHand ? ($player['evaluation']['label'] ?? '') : null,
                'bet' => (int) $player['bet'],
                'stack' => (int) ($player['stack'] ?? 0),
                'folded' => (bool) $player['folded'],
                'all_in' => (bool) ($player['all_in'] ?? false),
                'acted' => (bool) ($player['acted'] ?? false),
            ];
        }

        return [
            'status' => $state['status'],
            'round_id' => $state['round_id'] ?? null,
            'ante' => (int) $state['ante'],
            'pot' => (int) $state['pot'],
            'current_bet' => (int) $state['current_bet'],
            'suit_order' => $state['suit_order'] ?? 'DHCS',
            'players' => $players,
            'turn_user_id' => $state['turn_user_id'],
            'winner_id' => $state['winner_id'],
            'winners' => $state['winners'] ?? [],
            'payouts' => $state['payouts'] ?? [],
            'showdown' => (bool) ($state['showdown'] ?? false),
            'message' => $state['message'],
        ];
    }

    /**
     * @param  list<array{rank: int, suit: int, suit_code: string, value: int}>  $cards
     * @return array{rank: int, suit: int, suit_code: string, value: int}
     */
    private function highestCard(array $cards): array
    {
        usort($cards, static fn (array $a, array $b): int => [$b['suit'], $b['rank']] <=> [$a['suit'], $a['rank']]);

        return $cards[0];
    }

    /**
     * @param  list<array{rank: int, suit: int, suit_code: string, value: int}>  $cards
     * @return array{rank: int, suit: int, suit_code: string, value: int}
     */
    private function highestRankCard(array $cards, int $rank): array
    {
        $matching = array_values(array_filter(
            $cards,
            static fn (array $card): bool => $card['rank'] === $rank
        ));

        return $this->highestCard($matching);
    }

    /**
     * @return array<string, int>
     */
    private function suitOrderValues(string $suitOrder): array
    {
        $order = strtoupper((string) preg_replace('/[^SCDH]/i', '', $suitOrder));
        if (strlen($order) !== 4 || count(array_unique(str_split($order))) !== 4) {
            throw new InvalidArgumentException('Suit order must contain S, C, D and H exactly once.');
        }

        return array_flip(array_reverse(str_split($order)));
    }

    private function rankLabel(int $rank): string
    {
        return match ($rank) {
            11 => 'J',
            12 => 'Q',
            13 => 'K',
            14 => 'A',
            default => (string) $rank,
        };
    }
}
