<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Testing;

use EugeneErg\Jobs\FailedJob;
use EugeneErg\Jobs\InvalidJobs;
use EugeneErg\Jobs\JobMethods;
use EugeneErg\Jobs\Jobs;
use EugeneErg\Jobs\Limits;
use EugeneErg\Jobs\MemoryStore;
use EugeneErg\Jobs\SimpleSerializer;
use EugeneErg\Jobs\Worker;
use LogicException;
use Psr\Clock\ClockInterface;
use ReflectionException;
use Throwable;

/** For the tests of an application: the same Jobs and the same Worker, with the jobs in memory. */
final readonly class JobQueue
{
    /** For what gives the jobs. */
    public Jobs $jobs;

    private JobMethods $methods;
    private MemoryStore $store;
    private ExceptionLog $log;

    /**
     * @param list<class-string> $classes whose methods do the jobs
     *
     * @throws InvalidJobs
     * @throws ReflectionException
     */
    public function __construct(private ClockInterface $clock, private array $classes)
    {
        $this->methods = JobMethods::of($classes);
        $this->store = new MemoryStore();
        $this->log = new ExceptionLog();
        $this->jobs = new Jobs($this->methods, $this->store, new SimpleSerializer(), $clock);
    }

    /**
     * Does all that may be done now, with what these jobs give. After a failure move the clock and call it again.
     *
     * @param object ...$services of all the classes
     *
     * @return int how many jobs were begun
     *
     * @throws LogicException when a class has no service
     */
    public function work(object ...$services): int
    {
        $container = new GivenServices($services);

        // The worker would take it for a failure of the job.
        foreach ($this->classes as $class) {
            $container->get($class);
        }

        return (new Worker($this->methods, $this->store, new SimpleSerializer(), $container, $this->clock, $this->log))
            ->work(new Limits(untilEmpty: true, megabytes: null))
        ;
    }

    /** @return list<Throwable> of all the attempts that have failed: a worker does not let them out */
    public function exceptions(): array
    {
        return $this->log->exceptions;
    }

    /** @return list<FailedJob> what waits for a person, the last ones first */
    public function failed(): array
    {
        return $this->store->failed(PHP_INT_MAX);
    }
}
