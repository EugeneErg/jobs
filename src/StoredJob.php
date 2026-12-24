<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use DateTimeImmutable;

/** @internal */
final class StoredJob
{
    /** Of the worker that has taken it. */
    public ?string $token = null;

    /** @var int<0, max> */
    public int $attempts = 0;

    public string $error = '';
    public ?DateTimeImmutable $failedAt = null;

    /** @param DateTimeImmutable $at when it may be taken: the time of a waiting one, or the end of the time of a taken one */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $arguments,
        public readonly ?string $key,
        public DateTimeImmutable $at,
    ) {}
}
