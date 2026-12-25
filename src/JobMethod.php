<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

/** A method with #[Job]. */
final readonly class JobMethod
{
    /**
     * @param class-string $service
     * @param class-string $arguments
     * @param positive-int $attempts
     * @param positive-int $seconds
     * @param list<string> $every     the times of its schedule, as in cron
     */
    public function __construct(
        public string $name,
        public string $service,
        public string $method,
        public string $arguments,
        public int $attempts,
        public int $seconds,
        public string $queue,
        public array $every,
        public bool $takesRun,
    ) {}
}
