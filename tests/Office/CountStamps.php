<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests\Office;

final readonly class CountStamps
{
    public function __construct(public string $drawer = 'upper') {}
}
