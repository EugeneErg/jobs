<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

/** When a worker ends by itself. A new process is cheaper than a search for what the old one has not released. */
final readonly class Limits
{
    /**
     * @param bool              $untilEmpty ends when there is nothing to do; for cron
     * @param null|positive-int $jobs       after so many jobs
     * @param null|positive-int $seconds    after such a time; the job it does then is ended
     * @param null|positive-int $megabytes  when it has taken so much memory
     * @param positive-int      $pause      seconds between the questions whether there is something to do
     */
    public function __construct(
        public bool $untilEmpty = false,
        public ?int $jobs = null,
        public ?int $seconds = null,
        public ?int $megabytes = 128,
        public int $pause = 1,
    ) {}

    /** @internal */
    public function areReached(int $jobs, int $seconds, int $bytes): bool
    {
        return $jobs === $this->jobs
            || ($this->seconds !== null && $seconds >= $this->seconds)
            || ($this->megabytes !== null && $bytes >= $this->megabytes * 1_048_576);
    }
}
