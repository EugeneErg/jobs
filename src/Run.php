<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use EugeneErg\Jobs\Contracts\Store;
use Psr\Clock\ClockInterface;

/** One attempt to do a job, for the method that does it. */
final class Run
{
    private bool $isFinished = false;

    /** @internal */
    public function __construct(private readonly TakenJob $job, private readonly JobMethod $method, private readonly Store $store, private readonly ClockInterface $clock) {}

    /** @return positive-int which attempt it is */
    public function attempt(): int
    {
        return $this->job->attempt;
    }

    /** Whether after a failure the job will wait for a person. */
    public function isLast(): bool
    {
        return $this->job->attempt >= $this->method->attempts;
    }

    /**
     * Says that the work goes on: the seconds of the job begin anew.
     *
     * @throws LostJob
     */
    public function keep(): void
    {
        if (!$this->store->keep($this->job, Moment::after($this->clock->now(), $this->method->seconds))) {
            throw $this->lost();
        }
    }

    /**
     * Ends the job here. Called in the transaction of what the job has done, it makes that exactly once: when another
     * worker has begun the job meanwhile, the exception undoes it.
     *
     * @throws LostJob
     */
    public function finish(): void
    {
        if (!$this->store->done($this->job)) {
            throw $this->lost();
        }

        $this->isFinished = true;
    }

    /** @internal */
    public function isFinished(): bool
    {
        return $this->isFinished;
    }

    private function lost(): LostJob
    {
        return new LostJob("The job '{$this->job->name}' has taken more than {$this->method->seconds} seconds, and another worker has begun it.");
    }
}
