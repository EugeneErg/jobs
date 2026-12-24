<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use DateTimeImmutable;

/** @internal */
final readonly class Moment
{
    public static function after(DateTimeImmutable $moment, int $seconds): DateTimeImmutable
    {
        return $moment->setTimestamp($moment->getTimestamp() + $seconds);
    }
}
