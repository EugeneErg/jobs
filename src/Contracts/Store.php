<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Contracts;

use DateTimeImmutable;
use EugeneErg\Jobs\FailedJob;
use EugeneErg\Jobs\NewJob;
use EugeneErg\Jobs\TakenJob;

/**
 * Where the jobs are kept. The one in the database of the project gives the main thing: what is added in a transaction
 * is there only if the transaction is.
 *
 * A job waits, is taken or has failed. Among the waiting ones a name and a key are met once. The key of a taken job is
 * free: what has changed since it began needs a new one.
 */
interface Store
{
    /**
     * Takes the place of the waiting job with the same name and key. Until the transaction ends nobody may take that
     * job: he would not see the data the new one is about.
     */
    public function add(NewJob $job): void;

    /** Adds the job, unless one with the same name and key waits already. */
    public function plan(NewJob $job): void;

    /**
     * Takes the job whose time came first, and counts the attempt. One that was taken and has not ended in its time is
     * taken again. Two workers never get the same one, and neither waits for the other.
     *
     * @param array<string, positive-int> $seconds the names to choose from, and for how long each is taken
     */
    public function take(array $seconds, DateTimeImmutable $now): ?TakenJob;

    /**
     * The worker needs more time.
     *
     * @return bool false when the job was taken by another one
     */
    public function keep(TakenJob $job, DateTimeImmutable $until): bool;

    /**
     * Removes the job. In a transaction together with the data it makes the job done exactly once.
     *
     * @return bool false when the job was taken by another one
     */
    public function done(TakenJob $job): bool;

    /**
     * The job waits for the next attempt. If another one with its name and key waits already, that is enough, and this
     * one is removed.
     *
     * @return bool false when the job was taken by another one
     */
    public function again(TakenJob $job, DateTimeImmutable $at, string $error): bool;

    /**
     * There will be no more attempts by themselves.
     *
     * @return bool false when the job was taken by another one
     */
    public function fail(TakenJob $job, DateTimeImmutable $now, string $error): bool;

    /**
     * The failed jobs, the last ones first.
     *
     * @param positive-int $limit
     *
     * @return list<FailedJob>
     */
    public function failed(int $limit): array;

    /**
     * A failed job waits again, with all its attempts. As in {@see again()}, one with the same name and key is enough.
     *
     * @return bool false when there is no such failed job
     */
    public function retry(string $id, DateTimeImmutable $now): bool;

    /**
     * Removes a failed job.
     *
     * @return bool false when there is no such failed job
     */
    public function forget(string $id): bool;

    /**
     * Since when the first of the jobs could be taken, and nobody has: the time of a waiting one, or the end of the time of
     * a taken one, whose worker is dead then. It may be in the future. By it one sees whether the workers keep up.
     *
     * @param list<string> $names the jobs to look at
     *
     * @return null|DateTimeImmutable null when there are none
     */
    public function waitsSince(array $names): ?DateTimeImmutable;
}
