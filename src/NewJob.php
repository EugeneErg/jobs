<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use DateTimeImmutable;

/** A job to be written down. */
final readonly class NewJob
{
    /**
     * @param string            $arguments JSON
     * @param null|string       $key       there is one waiting job of this name with the key
     * @param DateTimeImmutable $at        not to be begun before
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $arguments,
        public ?string $key,
        public DateTimeImmutable $at,
    ) {}
}
