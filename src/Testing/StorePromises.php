<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Testing;

use DateTimeImmutable;
use DateTimeZone;
use EugeneErg\Jobs\Contracts\Store;
use EugeneErg\Jobs\FailedJob;
use EugeneErg\Jobs\NewJob;
use EugeneErg\Jobs\TakenJob;

/**
 * The promises of a Store, for a PHPUnit test of any implementation. Every test begins with an empty one.
 *
 * It does not check what two processes do at the same moment: an implementation must try that by itself.
 */
trait StorePromises
{
    private const int NOON = 1_767_268_800;

    public function testAJobIsTakenAsItWasGiven(): void
    {
        $arguments = "{\"a\":\"\u{44F} '\\\"\\\\\"}";
        $this->store()->add(new NewJob(self::id('a'), 'mail', $arguments, 'key', self::at(0)));
        $job = $this->take(0);

        self::assertNotNull($job);
        self::assertSame([self::id('a'), 'mail', $arguments, 1], [$job->id, $job->name, $job->arguments, $job->attempt]);
        self::assertNull($this->take(59), 'it is taken');
        self::assertTrue($this->store()->done($job));
        self::assertFalse($this->store()->done($job));
        self::assertNull($this->take(10_000));
        self::assertSame([], $this->store()->failed(10));
    }

    public function testTheFirstWhoseTimeHasComeIsTaken(): void
    {
        $this->add('late', 20);
        $this->add('early', 10);
        $this->add('another', 5, name: 'other');

        self::assertNull($this->take(9));
        self::assertNull($this->store()->take([], self::at(100)));
        self::assertSame(self::id('early'), $this->take(100)?->id);
        self::assertSame(self::id('late'), $this->take(100)?->id);
        self::assertNull($this->take(100));
        self::assertSame(self::id('another'), $this->store()->take(['mail' => 60, 'other' => 60], self::at(100))?->id);
    }

    public function testAJobWhoseWorkerDiedIsTakenAgain(): void
    {
        $this->add('a', 0);
        $first = $this->take(0);
        self::assertNotNull($first);
        self::assertNull($this->take(59));
        $second = $this->take(60);
        self::assertNotNull($second);
        self::assertSame([$first->id, 2], [$second->id, $second->attempt]);
        self::assertNotSame($first->token, $second->token);

        self::assertFalse($this->store()->keep($first, self::at(500)));
        self::assertFalse($this->store()->again($first, self::at(500), 'a'));
        self::assertFalse($this->store()->fail($first, self::at(61), 'a'));
        self::assertFalse($this->store()->done($first));
        self::assertTrue($this->store()->keep($second, self::at(500)));
        self::assertNull($this->take(499));
        self::assertTrue($this->store()->done($second));
    }

    public function testAnotherAttempt(): void
    {
        $this->add('a', 0, 'key');
        $job = $this->take(0);
        self::assertNotNull($job);
        self::assertTrue($this->store()->again($job, self::at(30), 'It has failed.'));
        self::assertFalse($this->store()->done($job), 'it is not taken any more');
        self::assertNull($this->take(29));
        self::assertSame(2, $this->take(30)?->attempt);
    }

    public function testAWaitingJobGivesItsPlace(): void
    {
        $this->add('old', 0, 'key');
        $this->add('other key', 1, 'another');
        $this->add('other name', 1, 'key', 'other');
        $this->add('no key', 2);
        $this->add('no key either', 3);
        $this->add('new', 4, 'key');

        self::assertSame(['other key', 'no key', 'no key either', 'new'], $this->taken());
    }

    public function testATakenJobKeepsItsPlaceAndTheNextOneWaits(): void
    {
        $this->add('a', 0, 'key');
        $first = $this->take(0);
        self::assertNotNull($first);
        $this->add('b', 1, 'key');
        self::assertSame(self::id('b'), $this->take(1)?->id);
        self::assertTrue($this->store()->done($first));
    }

    public function testAFailedAttemptGivesItsPlaceToTheNextOne(): void
    {
        $this->add('a', 0, 'key');
        $first = $this->take(0);
        self::assertNotNull($first);
        $this->add('b', 1, 'key');
        self::assertTrue($this->store()->again($first, self::at(1), 'It has failed.'));

        self::assertSame(['b'], $this->taken());
    }

    public function testAPlannedJobGivesNoPlace(): void
    {
        $this->plan('a', 10, 'key');
        $this->plan('b', 0, 'key');
        $this->plan('c', 20, 'another');
        self::assertNull($this->take(9));
        $job = $this->take(10);
        self::assertNotNull($job);
        self::assertSame(self::id('a'), $job->id);
        $this->plan('d', 30, 'key');
        self::assertTrue($this->store()->done($job));

        self::assertSame(['c', 'd'], $this->taken());
    }

    public function testAFailedJobWaitsForAPerson(): void
    {
        $error = "It has failed: \u{44F} '\"";
        $this->store()->add(new NewJob(self::id('a'), 'mail', '{"a":1}', 'key', self::at(0)));
        $this->add('b', 1);
        $this->failNext(5, $error);
        $this->failNext(6);
        self::assertNull($this->take(10_000));

        self::assertEquals([new FailedJob(self::id('a'), 'mail', '{"a":1}', 'key', 1, $error, self::at(5))], \array_slice($this->store()->failed(10), 1));
        self::assertSame([self::id('b')], array_column($this->store()->failed(1), 'id'));

        self::assertTrue($this->store()->retry(self::id('a'), self::at(100)));
        self::assertFalse($this->store()->retry(self::id('a'), self::at(100)));
        self::assertFalse($this->store()->forget(self::id('a')), 'it waits');
        self::assertNull($this->take(99));
        self::assertSame(1, $this->take(100)?->attempt);
        self::assertFalse($this->store()->retry(self::id('a'), self::at(100)), 'it is taken');

        self::assertTrue($this->store()->forget(self::id('b')));
        self::assertFalse($this->store()->forget(self::id('b')));
        self::assertFalse($this->store()->retry(self::id('b'), self::at(100)));
        self::assertSame([], $this->store()->failed(10));
    }

    public function testAFailedJobTakesNoPlace(): void
    {
        $this->add('a', 0, 'key');
        $this->failNext(0);
        $this->add('b', 1, 'key');
        self::assertTrue($this->store()->retry(self::id('a'), self::at(1)));

        self::assertSame(['b'], $this->taken());
        self::assertSame([], $this->store()->failed(10));
    }

    public function testItTellsSinceWhenTheJobsWait(): void
    {
        $since = fn(string ...$names): ?int => $this->store()->waitsSince(array_values($names))?->getTimestamp();

        self::assertNull($since('mail'));
        $this->add('later', 20);
        $this->add('first', 10);
        $this->add('last', 30);
        $this->add('another', 5, name: 'other');

        self::assertSame(self::NOON + 10, $since('mail'));
        self::assertSame(self::NOON + 5, $since('mail', 'other'));
        self::assertNull($since('unknown'));
        self::assertNull($since());

        $this->failNext(10);
        self::assertSame(self::NOON + 20, $since('mail'), 'a failed one waits for a person');
        self::assertSame(self::id('later'), $this->take(20)?->id);
        self::assertSame(self::NOON + 30, $since('mail'));
        self::assertSame(self::id('last'), $this->take(100)?->id);
        self::assertSame(self::NOON + 80, $since('mail'), 'a taken one waits when its time is over');
    }

    abstract private function store(): Store;

    private function add(string $id, int $seconds, ?string $key = null, string $name = 'mail'): void
    {
        $this->store()->add(new NewJob(self::id($id), $name, '{}', $key, self::at($seconds)));
    }

    private function plan(string $id, int $seconds, string $key): void
    {
        $this->store()->plan(new NewJob(self::id($id), 'mail', '{}', $key, self::at($seconds)));
    }

    private function take(int $seconds): ?TakenJob
    {
        return $this->store()->take(['mail' => 60], self::at($seconds));
    }

    private function failNext(int $seconds, string $error = 'It has failed.'): void
    {
        $job = $this->take($seconds);
        self::assertNotNull($job);
        self::assertTrue($this->store()->fail($job, self::at($seconds), $error));
    }

    /** @return list<string> everything that waits under the usual name, in its order */
    private function taken(): array
    {
        $names = [];

        while (($job = $this->take(1000)) !== null) {
            $names[] = rtrim(str_replace('-', ' ', substr($job->id, 0, 16)));
        }

        return $names;
    }

    private static function at(int $seconds): DateTimeImmutable
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTimestamp(self::NOON + $seconds);
    }

    /** As long as the real ones. */
    private static function id(string $name): string
    {
        return str_pad(str_replace(' ', '-', $name), 32, '-');
    }
}
