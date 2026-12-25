<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use Closure;
use DomainException;
use EugeneErg\Jobs\FailedJob;
use EugeneErg\Jobs\GiveUp;
use EugeneErg\Jobs\JobMethods;
use EugeneErg\Jobs\Jobs;
use EugeneErg\Jobs\Limits;
use EugeneErg\Jobs\LostJob;
use EugeneErg\Jobs\MemoryStore;
use EugeneErg\Jobs\NewJob;
use EugeneErg\Jobs\Run;
use EugeneErg\Jobs\SimpleSerializer;
use EugeneErg\Jobs\TakenJob;
use EugeneErg\Jobs\Tests\Office\CountStamps;
use EugeneErg\Jobs\Tests\Office\Office;
use EugeneErg\Jobs\Tests\Office\SendMail;
use EugeneErg\Jobs\Tests\Office\Tidy;
use EugeneErg\Jobs\Worker;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use ReflectionException;
use stdClass;
use LogicException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Jobs')]
final class WorkerTest extends TestCase
{
    private Office $office;
    private Clock $clock;
    private MemoryStore $store;
    private Log $log;
    private Jobs $jobs;

    /** @var list<int> */
    private array $pauses = [];

    /** @throws ReflectionException */
    #[Override]
    protected function setUp(): void
    {
        $this->office = new Office();
        $this->clock = new Clock();
        $this->store = new MemoryStore();
        $this->log = new Log();
        $this->jobs = new Jobs(JobMethods::of([Office::class]), $this->store, new SimpleSerializer(), $this->clock);
    }

    /** @throws ReflectionException */
    public function testDoesWhatWasAdded(): void
    {
        $this->jobs->add(new SendMail('anna', 2));
        $this->clock->pass(1);
        $this->jobs->add(new Tidy());
        $this->jobs->add(new CountStamps('lower'), at: $this->clock->now()->modify('+1 second'));

        self::assertSame(2, $this->work());
        self::assertSame(['anna 2, attempt 1', Tidy::class], $this->office->done);
        $this->clock->pass(1);
        self::assertSame(1, $this->work());
        self::assertSame('lower', $this->office->done[2] ?? null);
        self::assertSame(0, $this->work());
        self::assertSame([], $this->log->lines);
        self::assertSame([], $this->pauses);
    }

    /** @throws ReflectionException */
    public function testAWorkerOfAQueue(): void
    {
        $this->jobs->add(new CountStamps());
        $this->jobs->add(new Tidy());

        self::assertSame(0, $this->work(queues: ['nothing']));
        self::assertSame(1, $this->work(queues: ['slow']));
        self::assertSame(['upper'], $this->office->done);
        self::assertSame(1, $this->work(queues: ['slow', 'default']));
    }

    /** @throws ReflectionException */
    public function testAFailureIsRepeatedLaterAndLater(): void
    {
        $exception = new DomainException("No \xFFconnection.");
        $this->office->work = static fn(): never => throw $exception;
        $this->jobs->add(new SendMail('anna'), 'key');
        self::assertSame(1, $this->work());
        $this->clock->pass(9);
        self::assertSame(0, $this->work());
        $this->clock->pass(6);
        self::assertSame(1, $this->work());
        $this->clock->pass(39);
        self::assertSame(0, $this->work());
        $this->clock->pass(21);
        self::assertSame(1, $this->work());
        $this->clock->pass(100_000);
        self::assertSame(0, $this->work(queues: ['default']));

        self::assertSame(['anna 1, attempt 1', 'anna 1, attempt 2', 'anna 1, attempt 3, the last'], $this->office->done);
        [$failed] = $this->store->failed(10) + [null];
        self::assertInstanceOf(FailedJob::class, $failed);
        self::assertSame(['mail', '{"to":"anna","times":1}', 'key', 3, 'DomainException: No ?connection. in ' . __FILE__ . ":{$exception->getLine()}"], [$failed->name, $failed->arguments, $failed->key, $failed->attempts, $failed->error]);
        self::assertCount(3, $this->log->lines);
        self::assertMatchesRegularExpression("/^warning: The job 'mail' has failed, the next attempt is at 2026-01-01T12:00:1[0-5]\\+02:00\\.$/D", $this->log->lines[0]);
        self::assertSame("error: The job 'mail' has failed and waits for a person: {$failed->error}", $this->log->lines[2]);
        self::assertSame(['id' => $failed->id, 'attempt' => 1, 'exception' => $exception], $this->log->contexts[0] ?? null);
        self::assertSame(['id' => $failed->id, 'attempt' => 3, 'exception' => $exception], $this->log->contexts[2] ?? null);
    }

    /** @throws ReflectionException */
    public function testThePausesGrowToALimit(): void
    {
        $expected = new Randomizer(new Mt19937(5));
        $worker = new Worker(JobMethods::of([Stubborn::class]), $this->store, new SimpleSerializer(), new Services(new Stubborn()), $this->clock, random: new Randomizer(new Mt19937(5)));
        $this->store->add(new NewJob('a', 'stubborn', '{}', null, $this->clock->now()));

        foreach ([10, 40, 160, 640, 2560, 10_240, 21_600, 21_600] as $pause) {
            self::assertSame(1, $worker->work(new Limits(untilEmpty: true)));
            $chosen = $pause + $expected->getInt(0, intdiv($pause, 2));
            $this->clock->pass($chosen - 1);
            self::assertSame(0, $worker->work(new Limits(untilEmpty: true)));
            $this->clock->pass(1);
        }
    }

    /** @throws ReflectionException */
    public function testAStoreGivesWhatWasNotAskedFor(): void
    {
        $store = new CountingStore();
        $store->job = new TakenJob('a', 'b', 'other', '{}', 1);
        $this->expectExceptionMessage("The store has given the job 'other', which was not asked for.");
        (new Worker(JobMethods::of([Office::class]), $store, new SimpleSerializer(), new Services($this->office), $this->clock))->work();
    }

    /** @throws ReflectionException */
    public function testThereIsNoSenseInAnotherAttempt(): void
    {
        $this->office->work = static fn(): never => throw new GiveUp('There is no such address.');
        $this->jobs->add(new SendMail('anna'));
        $this->store->add(new NewJob('old', 'mail', '{"address":"anna"}', null, $this->clock->now()));
        $this->store->add(new NewJob('broken', 'mail', '{', null, $this->clock->now()));
        $this->store->add(new NewJob('list', 'mail', '[]', null, $this->clock->now()));
        $this->work();

        self::assertCount(1, $this->office->done);
        $errors = array_column($this->store->failed(10), 'error');
        self::assertCount(4, $errors);
        self::assertStringStartsWith(GiveUp::class . ': There is no such address. in ', $errors[0]);
        self::assertStringContainsString('SendMail::$to was not written and has no default.', $errors[1]);
        self::assertStringContainsString('They are not an object of JSON: {', $errors[2]);
        self::assertStringContainsString('They are not an object of JSON: []', $errors[3]);
    }

    /** @throws ReflectionException */
    public function testTheErrorIsNotEndless(): void
    {
        $this->office->work = static fn(): never => throw new GiveUp(str_repeat("\u{44F}", 5000));
        $this->jobs->add(new SendMail('anna'));
        $this->work();
        $error = $this->store->failed(1)[0]->error ?? '';

        self::assertTrue(mb_check_encoding($error, 'UTF-8'));
        self::assertGreaterThan(3998, \strlen($error));
        self::assertLessThanOrEqual(4000, \strlen($error));
    }

    /** @throws ReflectionException */
    public function testAJobThatKillsItsWorkerIsNotTakenForever(): void
    {
        $this->jobs->add(new SendMail('anna'));

        for ($number = 0; $number < 3; ++$number) {
            self::assertNotNull($this->store->take(['mail' => 60], $this->clock->now()));
            $this->clock->pass(60);
        }

        self::assertSame(1, $this->work());
        self::assertSame([], $this->office->done);
        self::assertSame('It has not ended 3 times: the process died, or 60 seconds are not enough.', $this->store->failed(1)[0]->error ?? null);
        self::assertSame(["error: The job 'mail' has failed and waits for a person: It has not ended 3 times: the process died, or 60 seconds are not enough."], $this->log->lines);
        self::assertArrayNotHasKey('exception', $this->log->contexts[0] ?? []);
    }

    /**
     * @param Closure(Run): void $end
     *
     * @throws ReflectionException
     */
    #[DataProvider('provideAJobThatTookTooLongIsLostCases')]
    public function testAJobThatTookTooLongIsLost(Closure $end, string $level): void
    {
        $this->office->work = function (Run $run) use ($end): void {
            $this->clock->pass(60);
            self::assertNotNull($this->store->take(['mail' => 60], $this->clock->now()));
            $end($run);
        };
        $this->jobs->add(new SendMail('anna'));
        self::assertSame(1, $this->work());

        self::assertSame(["{$level}: The job 'mail' has taken too long: another worker has begun it, and it may be done twice."], $this->log->lines);
        self::assertSame([], $this->store->failed(1));
    }

    /** @return iterable<string, array{Closure(Run): void, string}> */
    public static function provideAJobThatTookTooLongIsLostCases(): iterable
    {
        yield 'ended' => [static function (): void {}, 'warning'];

        yield 'failed' => [static function (): void {
            throw new DomainException('a');
        }, 'warning'];

        yield 'gave up' => [static function (): void {
            throw new GiveUp('a');
        }, 'error'];
    }

    /** @throws ReflectionException */
    public function testAJobLearnsThatItIsLost(): void
    {
        $learned = [];
        $this->office->work = function (Run $run) use (&$learned): void {
            $this->clock->pass(60);
            $this->store->take(['mail' => 60], $this->clock->now());

            foreach ([$run->keep(...), $run->finish(...)] as $ask) {
                try {
                    $ask();
                } catch (LostJob $exception) {
                    $learned[] = $exception->getMessage();
                }
            }
        };
        $this->jobs->add(new SendMail('anna'));
        $this->work();
        $message = "The job 'mail' has taken more than 60 seconds, and another worker has begun it.";

        self::assertSame([$message, $message], $learned);
        self::assertCount(1, $this->log->lines);
    }

    public function testWhenALimitIsReached(): void
    {
        $limits = new Limits(jobs: 2, seconds: 5, megabytes: 1);

        self::assertFalse($limits->areReached(1, 4, 1_048_575));
        self::assertTrue($limits->areReached(2, 0, 0));
        self::assertTrue($limits->areReached(0, 5, 0));
        self::assertTrue($limits->areReached(0, 0, 1_048_576));
        self::assertFalse((new Limits(megabytes: null))->areReached(PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX));
    }

    public function testTheUsualLimits(): void
    {
        $limits = new Limits();

        self::assertSame([false, null, null, 128, 1], [$limits->untilEmpty, $limits->jobs, $limits->seconds, $limits->megabytes, $limits->pause]);
    }

    /** @throws ReflectionException */
    public function testAJobMayAskForMoreTime(): void
    {
        $this->office->work = function (Run $run): void {
            $this->clock->pass(59);
            $run->keep();
            $this->clock->pass(59);
            self::assertNull($this->store->take(['mail' => 60], $this->clock->now()));
        };
        $this->jobs->add(new SendMail('anna'));
        $this->work();

        self::assertSame([], $this->log->lines);
    }

    /** @throws ReflectionException */
    public function testAJobMayEndItself(): void
    {
        $this->office->work = static function (Run $run): void {
            self::assertFalse($run->isFinished());
            $run->finish();
            self::assertTrue($run->isFinished());
        };
        $this->jobs->add(new SendMail('anna'));

        self::assertSame(1, $this->work());
        $this->clock->pass(1000);
        self::assertSame(0, $this->work());
        self::assertSame([], $this->log->lines);
    }

    /** @throws ReflectionException */
    public function testTheContainerIsWrong(): void
    {
        $this->jobs->add(new Tidy());
        $worker = new Worker(JobMethods::of([Office::class]), $this->store, new SimpleSerializer(), new Services(new stdClass()), $this->clock, $this->log);
        $worker->work(new Limits(untilEmpty: true));

        self::assertStringStartsWith("warning: The job 'tidy' has failed", $this->log->lines[0] ?? '');
        self::assertSame('The container gave for ' . Office::class . ' what has no tidy().', ($this->log->contexts[0]['exception'] ?? null) instanceof LogicException ? $this->log->contexts[0]['exception']->getMessage() : null);
    }

    /** @throws ReflectionException */
    public function testTheScheduleIsOneForAll(): void
    {
        self::assertSame(0, $this->work());
        self::assertSame(0, $this->work());
        $this->clock->pass(15 * 3600 - 1); // it is 02:59:59 in Riga
        self::assertSame(0, $this->work());
        $this->clock->pass(1);
        self::assertSame(1, $this->work());
        self::assertSame(['upper'], $this->office->done);
        self::assertSame(0, $this->work());
        $this->clock->pass(3 * 86_400); // nobody worked meanwhile: it is done once
        self::assertSame(1, $this->work());
        self::assertSame(0, $this->work());
        $this->clock->pass(86_400);
        self::assertSame(1, $this->work());
    }

    /** @throws ReflectionException */
    public function testTheScheduleGoesOnWhileAWorkerLives(): void
    {
        $worker = $this->worker(function () use (&$worker): void {
            $this->clock->pass(1);

            if (\count($this->office->done) === 2) {
                $worker?->stop();
            }
        });
        $this->clock->pass(15 * 3600 - 30);
        $worker->work(new Limits(jobs: 1));
        self::assertSame(['upper'], $this->office->done);
        $this->clock->pass(86_400 - 90);
        $worker->work();

        self::assertSame(['upper', 'upper'], $this->office->done);
    }

    /** @throws ReflectionException */
    public function testAScheduleIsPlannedOnceInAMinute(): void
    {
        $store = new CountingStore();
        $worker = new Worker(JobMethods::of([Office::class]), $store, new SimpleSerializer(), new Services($this->office), $this->clock, sleep: fn(int $seconds) => $this->clock->pass($seconds));
        $worker->work(new Limits(seconds: 121, pause: 1));

        self::assertSame(['every 0 3 * * *' => 3, 'every @monthly' => 3], $store->planned);
        self::assertSame('2026-01-02T03:00:00+02:00', $store->times['every 0 3 * * *'] ?? null);
        self::assertSame('2026-02-01T00:00:00+02:00', $store->times['every @monthly'] ?? null);
    }

    /** @throws ReflectionException */
    public function testAScheduleThatNeverComes(): void
    {
        $this->expectExceptionMessage("'0 0 30 2 *' never comes.");
        (new Worker(JobMethods::of([Impossible::class]), $this->store, new SimpleSerializer(), new Services(new Impossible()), $this->clock))->work(new Limits(untilEmpty: true));
    }

    /**
     * @throws ReflectionException
     */
    public function testTheLimits(): void
    {
        for ($number = 0; $number < 5; ++$number) {
            $this->jobs->add(new Tidy());
        }

        self::assertSame(2, $this->worker()->work(new Limits(jobs: 2)));
        self::assertSame(0, $this->worker()->work(new Limits(megabytes: 1)));
        self::assertSame(3, $this->worker()->work(new Limits(seconds: 5, megabytes: null, pause: 2)));
        self::assertSame([2, 2, 2], $this->pauses);
    }

    /** @throws ReflectionException */
    public function testASignalLetsTheJobEnd(): void
    {
        $before = pcntl_async_signals(false);
        $own = static function (): void {};
        pcntl_signal(SIGTERM, $own);
        $this->office->work = static function (): void {
            posix_kill((int) getmypid(), SIGTERM);
        };
        $this->jobs->add(new SendMail('anna'));
        $this->jobs->add(new Tidy());
        $worker = $this->worker();

        self::assertSame(1, $worker->work());
        self::assertSame(['anna 1, attempt 1'], $this->office->done);
        self::assertSame($own, pcntl_signal_get_handler(SIGTERM));
        self::assertSame(SIG_DFL, pcntl_signal_get_handler(SIGINT));
        self::assertFalse(pcntl_async_signals());

        $this->office->work = static function (): void {
            posix_kill((int) getmypid(), SIGINT);
        };
        $this->jobs->add(new SendMail('boris'));
        self::assertSame(2, $worker->work(), 'it works again after a stop');

        pcntl_signal(SIGTERM, SIG_DFL);
        pcntl_async_signals($before);
    }

    /**
     * @param list<string> $queues
     *
     * @throws ReflectionException
     */
    private function work(array $queues = []): int
    {
        return $this->worker()->work(new Limits(untilEmpty: true), $queues);
    }

    /**
     * @param null|Closure(positive-int): void $sleep
     *
     * @throws ReflectionException
     */
    private function worker(?Closure $sleep = null): Worker
    {
        return new Worker(JobMethods::of([Office::class]), $this->store, new SimpleSerializer(), new Services($this->office), $this->clock, $this->log, $sleep ?? function (int $seconds): void {
            $this->pauses[] = $seconds;
            $this->clock->pass($seconds);
        });
    }
}
