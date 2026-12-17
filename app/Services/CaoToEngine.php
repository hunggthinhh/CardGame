<?php

namespace App\Services;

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
     * @return array{rank: int, suit: int, value: int}|null
     */
    public function parseCard(string $card): ?array
    {
        if (! preg_match('/^(1[0-4]|[2-9])([SCDH])$/', $card, $matches)) {
            return null;
        }

        $suitValues = ['S' => 0, 'C' => 1, 'D' => 2, 'H' => 3];
        $rank = (int) $matches[1];
        $suit = $suitValues[$matches[2]];

        return [
            'rank' => $rank,
            'suit' => $suit,
            'value' => ($rank * 4) + $suit,
        ];
    }

    /**
     * Evaluate a 3-card Cao To hand:
     * 4: Sap (three of a kind)
     * 3: Lieng (three consecutive ranks, including A-2-3 and Q-K-A)
     * 2: Ba Tay (all J/Q/K)
     * 1: Diem (0-9 points)
     *
     * @param  list<string>  $cards
     * @return array{category: int, label: string, points: int, tie: list<int>}
     */
    public function evaluateHand(array $cards): array
    {
        $parsed = array_map(fn (string $card): ?array => $this->parseCard($card), $cards);
        $parsed = array_values(array_filter($parsed));

        usort($parsed, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        $ranks = array_column($parsed, 'rank');
        sort($ranks);

        $highValue = $parsed[0]['value'] ?? 0;

        // 1. Sáp (3 lá giống nhau)
        if (count($ranks) === 3 && $ranks[0] === $ranks[1] && $ranks[1] === $ranks[2]) {
            return [
                'category' => 4,
                'label' => 'Sáp',
                'points' => $ranks[0],
                'tie' => [$ranks[0], $highValue],
            ];
        }

        // 2. Liêng (3 lá liên tiếp, gồm cả A-2-3)
        if (count($ranks) === 3) {
            $isNormalStraight = ($ranks[0] + 1 === $ranks[1]) && ($ranks[1] + 1 === $ranks[2]);
            $isAceLowStraight = ($ranks === [2, 3, 14]);
            if ($isNormalStraight || $isAceLowStraight) {
                $topRank = $isAceLowStraight ? 3 : $ranks[2];

                return [
                    'category' => 3,
                    'label' => 'Liêng',
                    'points' => $topRank,
                    'tie' => [$topRank, $highValue],
                ];
            }
        }

        // 3. Ba Tây (3 lá J, Q, K)
        if (count($ranks) === 3 && $ranks[0] >= 11 && $ranks[2] <= 13) {
            return [
                'category' => 2,
                'label' => 'Ba Tây',
                'points' => 10,
                'tie' => [$highValue],
            ];
        }

        // 4. Điểm thường (0-9 nút)
        $sum = 0;
        foreach ($parsed as $card) {
            if ($card['rank'] === 14) {
                $sum += 1;
            } elseif ($card['rank'] >= 10) {
                $sum += 0;
            } else {
                $sum += $card['rank'];
            }
        }
        $points = $sum % 10;

        return [
            'category' => 1,
            'label' => $points.' nút',
            'points' => $points,
            'tie' => [$points, $highValue],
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

        $len = max(count($a['tie']), count($b['tie']));
        for ($i = 0; $i < $len; $i++) {
            $left = $a['tie'][$i] ?? 0;
            $right = $b['tie'][$i] ?? 0;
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
    public function newState(array $players, int $ante): array
    {
        $deck = $this->deck();
        $gamePlayers = [];

        usort($players, static fn (array $left, array $right): int => $left['seat_no'] <=> $right['seat_no']);

        $offset = 0;
        foreach ($players as $player) {
            $hand = array_slice($deck, $offset, 3);
            $offset += 3;
            $eval = $this->evaluateHand($hand);

            $gamePlayers[] = [
                'id' => (int) $player['id'],
                'username' => (string) $player['username'],
                'display_name' => (string) $player['display_name'],
                'seat_no' => (int) $player['seat_no'],
                'hand' => $hand,
                'evaluation' => $eval,
                'bet' => $ante,
                'folded' => false,
                'acted' => false,
            ];
        }

        return [
            'status' => 'playing',
            'ante' => $ante,
            'pot' => $ante * count($gamePlayers),
            'current_bet' => $ante,
            'players' => $gamePlayers,
            'turn_user_id' => $gamePlayers[0]['id'] ?? null,
            'winner_id' => null,
            'message' => 'Ván Cào Tố 3 lá bắt đầu! Mỗi người góp '.number_format($ante).' xu.',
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
    public function nextActivePlayerIndex(array $state, int $fromIndex): ?int
    {
        $players = $state['players'];
        $count = count($players);

        for ($step = 1; $step <= $count; $step++) {
            $index = ($fromIndex + $step) % $count;
            if (! $players[$index]['folded']) {
                return $index;
            }
        }

        return null;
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
            $revealHand = $isMe || ($isFinished && ! $player['folded']);

            $players[] = [
                'id' => (int) $player['id'],
                'username' => $player['username'],
                'display_name' => $player['display_name'],
                'seat_no' => (int) $player['seat_no'],
                'card_count' => count($player['hand']),
                'hand' => $revealHand ? $player['hand'] : null,
                'hand_label' => $revealHand ? ($player['evaluation']['label'] ?? '') : null,
                'bet' => (int) $player['bet'],
                'folded' => (bool) $player['folded'],
            ];
        }

        return [
            'status' => $state['status'],
            'ante' => (int) $state['ante'],
            'pot' => (int) $state['pot'],
            'current_bet' => (int) $state['current_bet'],
            'players' => $players,
            'turn_user_id' => $state['turn_user_id'],
            'winner_id' => $state['winner_id'],
            'message' => $state['message'],
        ];
    }
}
