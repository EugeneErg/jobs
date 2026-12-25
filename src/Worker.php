<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use Closure;
use Cron\CronExpression;
use DateTimeImmutable;
use DateTimeInterface;
use EugeneErg\Jobs\Contracts\Serializer;
use EugeneErg\Jobs\Contracts\Store;
use Exception;
use LogicException;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Random\Randomizer;
use stdClass;
use Throwable;

/** Does the jobs, one after another. Run as many of them as you need: they do not hinder each other. */
final class Worker
{
    /** Seconds after each attempt; then every six hours. */
    private const array PAUSES = [10, 40, 160, 640, 2560, 10_240];

    private const int LONGEST_ERROR = 4000;
    private const int PLANNING = 60;
    private bool $isStopped = false;

    /** @var Closure(positive-int): void */
    private readonly Closure $sleep;

    /**
     * @param ContainerInterface               $services gives the objects whose methods do the jobs, by their classes
     * @param null|Closure(positive-int): void $sleep    waits for seconds
     */
    public function __construct(
        private readonly JobMethods $methods,
        private readonly Store $store,
        private readonly Serializer $serializer,
        private readonly ContainerInterface $services,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger = new NullLogger(),
        ?Closure $sleep = null,
        private readonly Randomizer $random = new Randomizer(),
    ) {
        $this->sleep = $sleep ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    /**
     * Works until a limit or a signal. A failure of the store goes out: let what runs the worker begin it anew.
     *
     * @param list<string> $queues all of them, when empty
     *
     * @return int how many jobs were begun
     */
    public function work(Limits $limits = new Limits(), array $queues = []): int
    {
        $this->isStopped = false;
        $signals = Signals::listen($this->stop(...), \function_exists('pcntl_async_signals'));

        try {
            return $this->loop($limits, $this->methods->in(...$queues));
        } finally {
            $signals->restore();
        }
    }

    /** Ends after the job that is being done. */
    public function stop(): void
    {
        $this->isStopped = true;
    }

    /** @param array<string, JobMethod> $methods */
    private function loop(Limits $limits, array $methods): int
    {
        $seconds = array_map(static fn(JobMethod $method): int => $method->seconds, $methods);
        $began = $this->clock->now()->getTimestamp();
        $plannedAt = null;
        $count = 0;

        while (!$this->isStopped) {
            $now = $this->clock->now();
            $time = $now->getTimestamp();

            if ($limits->areReached($count, $time - $began, memory_get_usage())) {
                break;
            }

            if ($plannedAt === null || $time - $plannedAt >= self::PLANNING) {
                $this->plan($methods, $now);
                $plannedAt = $time;
            }

            $job = $seconds === [] ? null : $this->store->take($seconds, $now);

            if ($job !== null) {
                $this->do($job, $methods[$job->name] ?? throw new LogicException("The store has given the job '{$job->name}', which was not asked for."));
                ++$count;
            } elseif ($limits->untilEmpty) {
                break;
            } else {
                ($this->sleep)($limits->pause);
            }
        }

        return $count;
    }

    /**
     * The next time of every schedule waits in the store, so it is one for all the workers, and is not missed when none
     * of them works at that moment.
     *
     * @param array<string, JobMethod> $methods
     */
    private function plan(array $methods, DateTimeImmutable $now): void
    {
        foreach ($methods as $method) {
            foreach ($method->every as $time) {
                $this->store->plan(new NewJob(Jobs::id(), $method->name, '{}', "every {$time}", self::next($time, $now)));
            }
        }
    }

    private static function next(string $time, DateTimeImmutable $now): DateTimeImmutable
    {
        try {
            return DateTimeImmutable::createFromInterface((new CronExpression($time))->getNextRunDate($now, timeZone: $now->getTimezone()->getName()));
        } catch (Exception $exception) {
            throw new InvalidJobs("'{$time}' never comes.", previous: $exception);
        }
    }

    private function do(TakenJob $job, JobMethod $method): void
    {
        if ($job->attempt > $method->attempts) {
            $this->fail($job, "It has not ended {$method->attempts} times: the process died, or {$method->seconds} seconds are not enough.");

            return;
        }

        $run = new Run($job, $method, $this->store, $this->clock);

        try {
            $arguments = $this->serializer->read($method->arguments, self::values($job));
            $service = $this->services->get($method->service);
            $do = [$service, $method->method];

            if (!\is_callable($do)) {
                throw new LogicException("The container gave for {$method->service} what has no {$method->method}().");
            }

            $do(...($method->takesRun ? [$arguments, $run] : [$arguments]));
        } catch (GiveUp|InvalidArguments $exception) {
            $this->fail($job, self::text($exception), $exception);

            return;
        } catch (Throwable $exception) {
            if ($run->isLast()) {
                $this->fail($job, self::text($exception), $exception);

                return;
            }

            $at = Moment::after($this->clock->now(), $this->pause($job->attempt));
            $isOurs = $this->store->again($job, $at, self::text($exception));
            $this->logger->warning($isOurs ? "The job '{$job->name}' has failed, the next attempt is at {$at->format(DateTimeInterface::ATOM)}." : self::lost($job), self::context($job, $exception));

            return;
        }

        if (!$run->isFinished() && !$this->store->done($job)) {
            $this->logger->warning(self::lost($job), self::context($job));
        }
    }

    /**
     * @return array<mixed>
     *
     * @throws InvalidArguments
     */
    private static function values(TakenJob $job): array
    {
        $values = json_decode($job->arguments);

        return $values instanceof stdClass ? get_object_vars($values) : throw new InvalidArguments("They are not an object of JSON: {$job->arguments}");
    }

    private function fail(TakenJob $job, string $error, ?Throwable $exception = null): void
    {
        $isOurs = $this->store->fail($job, $this->clock->now(), $error);
        $this->logger->error($isOurs ? "The job '{$job->name}' has failed and waits for a person: {$error}" : self::lost($job), self::context($job, $exception));
    }

    private static function lost(TakenJob $job): string
    {
        return "The job '{$job->name}' has taken too long: another worker has begun it, and it may be done twice.";
    }

    /** @return array<string, mixed> */
    private static function context(TakenJob $job, ?Throwable $exception = null): array
    {
        return ['id' => $job->id, 'attempt' => $job->attempt, ...$exception === null ? [] : ['exception' => $exception]];
    }

    /** Up to a half more by chance, or all would come at one moment. */
    private function pause(int $attempt): int
    {
        $pause = self::PAUSES[$attempt - 1] ?? 21_600;

        return $pause + $this->random->getInt(0, intdiv($pause, 2));
    }

    private static function text(Throwable $exception): string
    {
        $text = $exception::class . ": {$exception->getMessage()} in {$exception->getFile()}:{$exception->getLine()}";

        return mb_strcut(mb_scrub($text, 'UTF-8'), 0, self::LONGEST_ERROR, 'UTF-8');
    }
}
