<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use Cron\CronExpression;
use EugeneErg\Jobs\Attributes\Every;
use EugeneErg\Jobs\Attributes\Job;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;

/** All the jobs of a project. */
final readonly class JobMethods
{
    /** @var array<class-string, JobMethod> */
    private array $byArguments;

    /** @param array<string, JobMethod> $byName */
    private function __construct(private array $byName)
    {
        $byArguments = [];

        foreach ($byName as $method) {
            $byArguments[$method->arguments] = $method;
        }

        $this->byArguments = $byArguments;
    }

    /**
     * @param list<class-string> $services the classes whose methods do the jobs
     *
     * @throws InvalidJobs
     * @throws ReflectionException
     */
    public static function of(array $services): self
    {
        $methods = [];
        $places = [];

        foreach ($services as $service) {
            foreach ((new ReflectionClass($service))->getMethods(ReflectionMethod::IS_PUBLIC) as $reflection) {
                $job = ($reflection->getAttributes(Job::class)[0] ?? null)?->newInstance();
                $place = "{$service}::{$reflection->name}()";

                if ($job === null) {
                    if ($reflection->getAttributes(Every::class) !== []) {
                        throw new InvalidJobs("{$place} has #[Every], so it must have #[Job] too.");
                    }

                    continue;
                }

                $method = self::method($service, $reflection, $job, $place);

                foreach (["the job '{$job->name}'", $method->arguments] as $unique) {
                    if (isset($places[$unique])) {
                        throw new InvalidJobs("{$place}: {$unique} is already taken by {$places[$unique]}.");
                    }

                    $places[$unique] = $place;
                }

                $methods[$job->name] = $method;
            }
        }

        return new self($methods);
    }

    /** @return array<string, JobMethod> by their names; without queues, all of them */
    public function in(string ...$queues): array
    {
        return $queues === [] ? $this->byName : array_filter($this->byName, static fn(JobMethod $method): bool => \in_array($method->queue, $queues, true));
    }

    /**
     * @param class-string $arguments
     *
     * @throws InvalidJobs
     */
    public function taking(string $arguments): JobMethod
    {
        return $this->byArguments[$arguments] ?? throw new InvalidJobs("No method with #[Job] takes {$arguments}.");
    }

    /**
     * @param class-string $service
     *
     * @throws InvalidJobs
     */
    private static function method(string $service, ReflectionMethod $reflection, Job $job, string $place): JobMethod
    {
        if (preg_match('/^[\w.:-]{1,100}$/D', $job->name) !== 1) {
            throw new InvalidJobs("{$place}: the job '{$job->name}' must be named with up to 100 letters, digits and _ . : -");
        }

        if ($job->attempts < 1 || $job->seconds < 1) {
            throw new InvalidJobs("{$place}: there must be at least one attempt and one second.");
        }

        $types = array_map(static fn($parameter): ?string => ($type = $parameter->getType()) instanceof ReflectionNamedType ? $type->getName() : null, $reflection->getParameters());
        $arguments = $types[0] ?? '';

        if (!class_exists($arguments) || $arguments === Run::class || !\in_array(\array_slice($types, 1), [[], [Run::class]], true)) {
            throw new InvalidJobs("{$place} must take an object of its arguments, and may take " . Run::class . ' after it.');
        }

        $constructor = (new ReflectionClass($arguments))->getConstructor();
        $every = [];

        foreach ($reflection->getAttributes(Every::class) as $attribute) {
            $time = $attribute->newInstance()->time;

            if (!CronExpression::isValidExpression($time)) {
                throw new InvalidJobs("{$place}: '{$time}' is not a time of cron.");
            }

            if ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0) {
                throw new InvalidJobs("{$place} is done by a schedule, so everything in {$arguments} must have a default.");
            }

            $every[] = $time;
        }

        return new JobMethod($job->name, $service, $reflection->name, $arguments, $job->attempts, $job->seconds, $job->queue, $every, \count($types) === 2);
    }
}
