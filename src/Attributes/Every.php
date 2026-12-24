<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Attributes;

use Attribute;

/** The job is done by a schedule too. All the arguments must have defaults. */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class Every
{
    /** @param string $time as in cron: "0 3 * * *" is every night at three, "@hourly", in the time zone of the clock */
    public function __construct(public string $time) {}
}
