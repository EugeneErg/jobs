<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Attributes;

use Attribute;
use EugeneErg\Jobs\Run;

/** The method does a job. It takes the object of its arguments, and may take a {@see Run} after it. */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Job
{
    /**
     * @param string       $name     stays the same when the class is renamed: jobs may be waiting under it
     * @param positive-int $attempts how many times it is begun before it waits for a person
     * @param positive-int $seconds  when it has not ended by then, its worker is thought dead and another one begins it
     * @param string       $queue    a worker may do the jobs of chosen queues only, so that slow ones do not hold up the rest
     */
    public function __construct(
        public string $name,
        public int $attempts = 5,
        public int $seconds = 300,
        public string $queue = 'default',
    ) {}
}
