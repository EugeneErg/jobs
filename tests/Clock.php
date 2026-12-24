<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

final class Clock implements ClockInterface
{
    public function __construct(private DateTimeImmutable $now = new DateTimeImmutable('2026-01-01 12:00:00 Europe/Riga')) {}

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function pass(int $seconds): void
    {
        $this->now = $this->now->setTimestamp($this->now->getTimestamp() + $seconds);
    }
}
