<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use DomainException;
use EugeneErg\Jobs\GiveUp;
use EugeneErg\Jobs\Testing\GivenServices;
use EugeneErg\Jobs\Testing\JobQueue;
use EugeneErg\Jobs\Tests\Office\CountStamps;
use EugeneErg\Jobs\Tests\Office\Office;
use EugeneErg\Jobs\Tests\Office\SendMail;
use EugeneErg\Jobs\Tests\Office\Tidy;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use ReflectionException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Jobs')]
final class JobQueueTest extends TestCase
{
    private Clock $clock;
    private JobQueue $queue;
    private Office $office;

    /** @throws ReflectionException */
    #[Override]
    protected function setUp(): void
    {
        $this->clock = new Clock();
        $this->queue = new JobQueue($this->clock, [Office::class]);
        $this->office = new Office();
    }

    /** @throws ReflectionException */
    public function testDoesWhatWasGivenAndWhatThatGives(): void
    {
        $this->office->work = function (): void {
            $this->queue->jobs->add(new Tidy());
        };
        $this->queue->jobs->add(new SendMail('anna'));
        $this->queue->jobs->add(new CountStamps(), at: $this->clock->now()->modify('+1 second'));

        self::assertSame(2, $this->queue->work($this->clock, $this->office));
        self::assertSame(['anna 1, attempt 1', Tidy::class], $this->office->done);
        self::assertSame(0, $this->queue->work($this->office));
        self::assertSame([], $this->queue->exceptions());
        self::assertSame([], $this->queue->failed());
    }

    /** @throws ReflectionException */
    public function testAFailureIsSeen(): void
    {
        $first = new DomainException('No connection.');
        $second = new GiveUp('No such address.');
        $exceptions = [$first, $second];
        $this->office->work = static function () use (&$exceptions): void {
            throw array_shift($exceptions) ?? new LogicException('It was given up.');
        };
        $this->queue->jobs->add(new SendMail('anna'));

        self::assertSame(1, $this->queue->work($this->office));
        self::assertSame([$first], $this->queue->exceptions());
        self::assertSame([], $this->queue->failed());

        $this->clock->pass(60);

        self::assertSame(1, $this->queue->work($this->office));
        self::assertSame([$first, $second], $this->queue->exceptions());
        self::assertCount(1, $this->queue->failed());
    }

    /** @throws ReflectionException */
    public function testAForgottenServiceIsNotAFailureOfTheJob(): void
    {
        $this->queue->jobs->add(new Tidy());

        try {
            $this->queue->work($this->clock);
            self::fail('There is no office.');
        } catch (LogicException $exception) {
            self::assertSame('Give the ' . Office::class . ': its methods do jobs.', $exception->getMessage());
        }

        self::assertSame(1, $this->queue->work($this->office));
        self::assertSame([], $this->queue->exceptions());
    }

    /** What a worker says without an exception is not one. */
    public function testALostJobIsNotAnException(): void
    {
        $this->office->work = function (): void {
            $this->clock->pass(61);
            $this->office->work = null;
            $this->queue->work($this->office);
        };
        $this->queue->jobs->add(new SendMail('anna'));

        self::assertSame(1, $this->queue->work($this->office));
        self::assertSame(['anna 1, attempt 1', 'anna 1, attempt 2'], $this->office->done);
        self::assertSame([], $this->queue->exceptions());
    }

    public function testTheContainerSaysWhatItHas(): void
    {
        $services = new GivenServices([$this->clock, $this->office]);

        self::assertTrue($services->has(Office::class));
        self::assertFalse($services->has(Tidy::class));
    }
}
