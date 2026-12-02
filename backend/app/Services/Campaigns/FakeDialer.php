<?php

namespace App\Services\Campaigns;

class FakeDialer
{
    public function outcome(): string
    {
        $number = random_int(1, 100);

        return match (true) {
            $number <= 65 => 'answered',
            $number <= 75 => 'declined',
            $number <= 90 => 'unanswered',
            default => 'failed',
        };
    }

    public function durationSeconds(): int
    {
        return random_int(20, 240);
    }
}
