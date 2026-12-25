<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

/** A job a worker has taken. */
final readonly class TakenJob
{
    /**
     * @param string       $token     of this attempt: who has another one has lost the job
     * @param string       $arguments JSON
     * @param positive-int $attempt   which one it is
     */
    public function __construct(
        public string $id,
        public string $token,
        public string $name,
        public string $arguments,
        public int $attempt,
    ) {}
}
