<?php

namespace App\Services;

class TienLenEngine
{
    /**
     * @return list<string>
     */
    public function deck(): array
    {
        $deck = [];

        foreach (['S', 'C', 'D', 'H'] as $suit) {
            for ($rank = 3; $rank <= 15; $rank++) {
                $deck[] = $rank.$suit;
            }
        }

        for ($i = count($deck) - 1; $i > 0; $i--) {
            $swap = random_int(0, $i);
            [$deck[$i], $deck[$swap]] = [$deck[$swap], $deck[$i]];
        }

        return $deck;
    }

    public function cardValue(string $card): int
    {
        if (! preg_match('/^(1[0-5]|[3-9])([SCDH])$/', $card, $matches)) {
            return -1;
        }

        $suitValues = ['S' => 0, 'C' => 1, 'D' => 2, 'H' => 3];

        return ((int) $matches[1] * 4) + $suitValues[$matches[2]];
    }

    /**
     * @param  list<string>  $hand
     */
    public function sortHand(array &$hand): void
    {
        usort($hand, fn (string $left, string $right): int => $this->cardValue($left) <=> $this->cardValue($right));
    }

    /**
     * @param  list<array<string, mixed>>  $players
     * @return array<string, mixed>
     */
    public function newState(array $players): array
    {
        $deck = $this->deck();
        $gamePlayers = [];

        foreach ($players as $player) {
            $gamePlayers[] = [
                'id' => (int) $player['id'],
                'username' => (string) $player['username'],
                'display_name' => (string) $player['display_name'],
                'seat_no' => (int) $player['seat_no'],
                'hand' => [],
            ];
        }

        usort($gamePlayers, static fn (array $left, array $right): int => $left['seat_no'] <=> $right['seat_no']);

        $deal = array_slice($deck, 0, count($gamePlayers) * 13);
        if (! in_array('3S', $deal, true)) {
            $deal[count($deal) - 1] = '3S';
        }

        foreach ($deal as $index => $card) {
            $gamePlayers[$index % count($gamePlayers)]['hand'][] = $card;
        }

        foreach ($gamePlayers as &$player) {
            $this->sortHand($player['hand']);
        }
        unset($player);

        $turnUserId = null;
        foreach ($gamePlayers as $player) {
            if (in_array('3S', $player['hand'], true)) {
                $turnUserId = $player['id'];
                break;
            }
        }

        return [
            'status' => 'playing',
            'players' => $gamePlayers,
            'turn_user_id' => $turnUserId,
            'trick' => null,
            'played_cards' => [],
            'winner_id' => null,
            'message' => 'Ván mới bắt đầu. Người có 3♠ đánh trước.',
        ];
    }

    /**
     * @param  list<string>  $cards
     * @return array<string, mixed>|null
     */
    public function classify(array $cards): ?array
    {
        $count = count($cards);
        if ($count === 0 || $count !== count(array_unique($cards))) {
            return null;
        }

        foreach ($cards as $card) {
            if ($this->cardValue((string) $card) < 0) {
                return null;
            }
        }

        $this->sortHand($cards);

        $ranks = [];
        foreach ($cards as $card) {
            preg_match('/^(1[0-5]|[3-9])/', $card, $matches);
            $rank = (int) $matches[1];
            $ranks[$rank] = ($ranks[$rank] ?? 0) + 1;
        }

        $rankCounts = array_values($ranks);
        $type = null;

        if ($count === 1) {
            $type = 'single';
        } elseif ($count === 2 && count($ranks) === 1) {
            $type = 'pair';
        } elseif ($count === 3 && count($ranks) === 1) {
            $type = 'triple';
        } elseif ($count === 4 && count($ranks) === 1) {
            $type = 'quad';
        } elseif ($count >= 3 && count($ranks) === $count && ! isset($ranks[15])) {
            $rankList = array_keys($ranks);
            sort($rankList);
            if ($rankList === range($rankList[0], $rankList[0] + $count - 1)) {
                $type = 'straight';
            }
        } elseif ($count >= 6 && $count % 2 === 0 && count($ranks) === $count / 2
            && ! isset($ranks[15]) && max($rankCounts) === 2 && min($rankCounts) === 2) {
            $rankList = array_keys($ranks);
            sort($rankList);
            if ($rankList === range($rankList[0], $rankList[0] + count($rankList) - 1)) {
                $type = 'double_straight';
            }
        }

        if ($type === null) {
            return null;
        }

        return [
            'type' => $type,
            'count' => $count,
            'high_value' => $this->cardValue($cards[$count - 1]),
            'high_rank' => (int) max(array_keys($ranks)),
            'cards' => $cards,
        ];
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @param  array<string, mixed>  $current
     */
    public function beats(array $candidate, array $current): bool
    {
        if ($candidate['type'] === 'quad' && in_array($current['type'], ['single', 'pair'], true)
            && $current['high_rank'] === 15) {
            return true;
        }

        if ($candidate['type'] === 'double_straight' && $candidate['count'] >= 6
            && $current['type'] === 'single' && $current['high_rank'] === 15) {
            return true;
        }

        if ($candidate['type'] === 'double_straight' && $candidate['count'] >= 8
            && $current['type'] === 'pair' && $current['high_rank'] === 15) {
            return true;
        }

        if ($candidate['type'] === 'double_straight' && $candidate['count'] >= 8
            && $current['type'] === 'quad') {
            return true;
        }

        return $candidate['type'] === $current['type']
            && $candidate['count'] === $current['count']
            && $candidate['high_value'] > $current['high_value'];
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
     * @param  list<int>  $excluded
     */
    public function nextPlayer(array $state, int $fromIndex, array $excluded = []): ?int
    {
        $players = $state['players'];
        $count = count($players);

        for ($step = 1; $step <= $count; $step++) {
            $index = ($fromIndex + $step) % $count;
            $player = $players[$index];
            if (! empty($player['hand']) && ! in_array((int) $player['id'], $excluded, true)) {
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
        $players = [];

        foreach ($state['players'] as $player) {
            $players[] = [
                'id' => (int) $player['id'],
                'username' => $player['username'],
                'display_name' => $player['display_name'],
                'seat_no' => (int) $player['seat_no'],
                'card_count' => count($player['hand']),
                'hand' => (int) $player['id'] === $currentUserId ? $player['hand'] : null,
            ];
        }

        return [
            'status' => $state['status'],
            'players' => $players,
            'turn_user_id' => $state['turn_user_id'],
            'trick' => $state['trick'],
            'played_cards' => $state['played_cards'],
            'winner_id' => $state['winner_id'],
            'message' => $state['message'],
        ];
    }
}
