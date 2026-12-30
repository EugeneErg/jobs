<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use DateTimeImmutable;
use EugeneErg\Jobs\Contracts\Store;
use Override;

/** For tests: the jobs live as long as the object. */
final class MemoryStore implements Store
{
    /** @var array<string, StoredJob> by their ids, in the order they were added */
    private array $jobs = [];

    #[Override]
    public function add(NewJob $job): void
    {
        $same = $this->waiting($job->name, $job->key);

        if ($same !== null) {
            unset($this->jobs[$same->id]);
        }

        $this->jobs[$job->id] = new StoredJob($job->id, $job->name, $job->arguments, $job->key, $job->at);
    }

    #[Override]
    public function plan(NewJob $job): void
    {
        if ($this->waiting($job->name, $job->key) === null) {
            $this->add($job);
        }
    }

    #[Override]
    public function take(array $seconds, DateTimeImmutable $now): ?TakenJob
    {
        $first = null;
        $until = $now;

        foreach ($this->jobs as $job) {
            $length = $seconds[$job->name] ?? null;

            if ($length !== null && $job->failedAt === null && $job->at <= $now && ($first === null || $job->at < $first->at)) {
                $first = $job;
                $until = Moment::after($now, $length);
            }
        }

        if ($first === null) {
            return null;
        }

        $first->token = Jobs::id();
        $first->at = $until;

        ++$first->attempts;

        return new TakenJob($first->id, $first->token, $first->name, $first->arguments, $first->attempts);
    }

    #[Override]
    public function keep(TakenJob $job, DateTimeImmutable $until): bool
    {
        $own = $this->own($job);

        if ($own !== null) {
            $own->at = $until;
        }

        return $own !== null;
    }

    #[Override]
    public function done(TakenJob $job): bool
    {
        $isOwn = $this->own($job) !== null;

        if ($isOwn) {
            unset($this->jobs[$job->id]);
        }

        return $isOwn;
    }

    #[Override]
    public function again(TakenJob $job, DateTimeImmutable $at, string $error): bool
    {
        $own = $this->own($job);

        if ($own !== null) {
            $own->error = $error;
            $this->release($own, $at);
        }

        return $own !== null;
    }

    #[Override]
    public function fail(TakenJob $job, DateTimeImmutable $now, string $error): bool
    {
        $own = $this->own($job);

        if ($own !== null) {
            $own->token = null;
            $own->error = $error;
            $own->failedAt = $now;
        }

        return $own !== null;
    }

    #[Override]
    public function failed(int $limit): array
    {
        $failed = [];

        foreach ($this->jobs as $job) {
            if ($job->failedAt !== null) {
                $failed[] = new FailedJob($job->id, $job->name, $job->arguments, $job->key, $job->attempts, $job->error, $job->failedAt);
            }
        }

        usort($failed, static fn(FailedJob $one, FailedJob $another): int => $another->failedAt <=> $one->failedAt);

        return \array_slice($failed, 0, $limit);
    }

    #[Override]
    public function retry(string $id, DateTimeImmutable $now): bool
    {
        $job = $this->jobs[$id] ?? null;

        if ($job?->failedAt === null) {
            return false;
        }

        $job->failedAt = null;
        $job->attempts = 0;
        $this->release($job, $now);

        return true;
    }

    #[Override]
    public function forget(string $id): bool
    {
        $isFailed = ($this->jobs[$id] ?? null)?->failedAt !== null;

        if ($isFailed) {
            unset($this->jobs[$id]);
        }

        return $isFailed;
    }

    #[Override]
    public function waitsSince(array $names): ?DateTimeImmutable
    {
        $times = [];

        foreach ($this->jobs as $job) {
            if ($job->failedAt === null && \in_array($job->name, $names, true)) {
                $times[] = $job->at;
            }
        }

        return $times === [] ? null : min($times);
    }

    private function release(StoredJob $job, DateTimeImmutable $at): void
    {
        unset($this->jobs[$job->id]);

        if ($this->waiting($job->name, $job->key) === null) {
            $job->token = null;
            $job->at = $at;
            $this->jobs[$job->id] = $job;
        }
    }

    private function waiting(string $name, ?string $key): ?StoredJob
    {
        foreach ($this->jobs as $job) {
            if ($key !== null && $job->name === $name && $job->key === $key && $job->token === null && $job->failedAt === null) {
                return $job;
            }
        }

        return null;
    }

    private function own(TakenJob $taken): ?StoredJob
    {
        $job = $this->jobs[$taken->id] ?? null;

        return $job?->token === $taken->token ? $job : null;
    }
}
