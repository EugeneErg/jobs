<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests\Office;

final readonly class SendMail
{
    public function __construct(public string $to, public int $times = 1) {}
}
