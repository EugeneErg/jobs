<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use DateTimeImmutable;
use DateTimeInterface;
use EugeneErg\Jobs\Contracts\Store;
use EugeneErg\Jobs\NewJob;
use EugeneErg\Jobs\TakenJob;
use LogicException;
use Override;

/** Has nothing, and counts what is planned. */
final class CountingStore implements Store
{
    public ?TakenJob $job = null;

    /** @var array<string, int> */
    public array $planned = [];

    /** @var array<string, string> */
    public array $times = [];

    #[Override]
    public function add(NewJob $job): void
    {
        throw new LogicException('It is never asked.');
    }

    #[Override]
    public function plan(NewJob $job): void
    {
        $this->planned[(string) $job->key] = ($this->planned[(string) $job->key] ?? 0) + 1;
        $this->times[(string) $job->key] = $job->at->format(DateTimeInterface::ATOM);
    }

    #[Override]
    public function take(array $seconds, DateTimeImmutable $now): ?TakenJob
    {
        return $this->job;
    }

    #[Override]
    public function keep(TakenJob $job, DateTimeImmutable $until): bool
    {
        return false;
    }

    #[Override]
    public function done(TakenJob $job): bool
    {
        return false;
    }

    #[Override]
    public function again(TakenJob $job, DateTimeImmutable $at, string $error): bool
    {
        return false;
    }

    #[Override]
    public function fail(TakenJob $job, DateTimeImmutable $now, string $error): bool
    {
        return false;
    }

    #[Override]
    public function failed(int $limit): array
    {
        return [];
    }

    #[Override]
    public function retry(string $id, DateTimeImmutable $now): bool
    {
        return false;
    }

    #[Override]
    public function forget(string $id): bool
    {
        return false;
    }

    #[Override]
    public function waitsSince(array $names): ?DateTimeImmutable
    {
        return null;
    }
}
