<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use EugeneErg\Jobs\Attributes\Every;
use EugeneErg\Jobs\Attributes\Job;
use EugeneErg\Jobs\InvalidJobs;
use EugeneErg\Jobs\JobMethod;
use EugeneErg\Jobs\JobMethods;
use EugeneErg\Jobs\Run;
use EugeneErg\Jobs\Signals;
use EugeneErg\Jobs\Tests\Office\CountStamps;
use EugeneErg\Jobs\Tests\Office\Office;
use EugeneErg\Jobs\Tests\Office\SendMail;
use EugeneErg\Jobs\Tests\Office\Tidy;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Jobs')]
final class JobMethodsTest extends TestCase
{
    /** @throws ReflectionException */
    public function testFindsTheJobs(): void
    {
        $mail = new JobMethod('mail', Office::class, 'send', SendMail::class, 3, 60, 'default', [], true);
        $stamps = new JobMethod('stamps', Office::class, 'count', CountStamps::class, 5, 300, 'slow', ['0 3 * * *', '@monthly'], false);
        $tidy = new JobMethod('tidy', Office::class, 'tidy', Tidy::class, 5, 300, 'default', [], false);
        $jobs = JobMethods::of([Tidy::class, Office::class]);

        self::assertEquals(['mail' => $mail, 'stamps' => $stamps, 'tidy' => $tidy], $jobs->in());
        self::assertEquals(['stamps' => $stamps], $jobs->in('slow', 'other'));
        self::assertSame([], $jobs->in('other'));
        self::assertEquals($stamps, $jobs->taking(CountStamps::class));
    }

    /** @throws ReflectionException */
    #[DataProvider('provideTellsWhatIsWrongCases')]
    public function testTellsWhatIsWrong(object $service, string $message): void
    {
        $this->expectExceptionObject(new InvalidJobs(str_replace('{service}', $service::class, $message)));
        JobMethods::of([$service::class]);
    }

    /** @return iterable<array{object, string}> */
    public static function provideTellsWhatIsWrongCases(): iterable
    {
        $takes = ' must take an object of its arguments, and may take ' . Run::class . ' after it.';

        yield [new class {
            #[Job('a')]
            public function nothing(): void {}
        }, '{service}::nothing()' . $takes];

        yield [new class {
            #[Job('a')]
            public function text(string $text): void {}
        }, '{service}::text()' . $takes];

        yield [new class {
            #[Job('a')]
            public function onlyRun(Run $run): void {}
        }, '{service}::onlyRun()' . $takes];

        yield [new class {
            #[Job('a')]
            public function two(Tidy $tidy, SendMail $mail): void {}
        }, '{service}::two()' . $takes];

        yield [new class {
            #[Job('a')]
            public function three(Tidy $tidy, Run $run, Run $again): void {}
        }, '{service}::three()' . $takes];

        yield [new class {
            #[Job('a')]
            public function either(SendMail|Tidy $tidy): void {}
        }, '{service}::either()' . $takes];

        foreach (['', 'a b', "a\n", str_repeat('a', 101)] as $name) {
            yield [match ($name) {
                '' => new class {
                    #[Job('')]
                    public function name(Tidy $tidy): void {}
                },
                'a b' => new class {
                    #[Job('a b')]
                    public function name(Tidy $tidy): void {}
                },
                "a\n" => new class {
                    #[Job("a\n")]
                    public function name(Tidy $tidy): void {}
                },
                default => new class {
                    #[Job('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa')]
                    public function name(Tidy $tidy): void {}
                },
            }, "{service}::name(): the job '{$name}' must be named with up to 100 letters, digits and _ . : -"];
        }

        yield [new class {
            // @phpstan-ignore argument.type
            #[Job('a', attempts: 0)]
            public function never(Tidy $tidy): void {}
        }, '{service}::never(): there must be at least one attempt and one second.'];

        yield [new class {
            // @phpstan-ignore argument.type
            #[Job('a', seconds: 0)]
            public function never(Tidy $tidy): void {}
        }, '{service}::never(): there must be at least one attempt and one second.'];

        yield [new class {
            #[Every('@daily')]
            public function forgotten(Tidy $tidy): void {}
        }, '{service}::forgotten() has #[Every], so it must have #[Job] too.'];

        yield [new class {
            #[Job('a')]
            #[Every('at night')]
            public function vague(Tidy $tidy): void {}
        }, "{service}::vague(): 'at night' is not a time of cron."];

        yield [new class {
            #[Job('a')]
            #[Every('@daily')]
            public function whom(SendMail $mail): void {}
        }, '{service}::whom() is done by a schedule, so everything in ' . SendMail::class . ' must have a default.'];

        yield [new class {
            #[Job('a')]
            public function one(Tidy $tidy): void {}

            #[Job('a')]
            public function another(SendMail $mail): void {}
        }, "{service}::another(): the job 'a' is already taken by {service}::one()."];

        yield [new class {
            #[Job('a')]
            public function one(Tidy $tidy): void {}

            #[Job('b')]
            public function another(Tidy $tidy): void {}
        }, '{service}::another(): ' . Tidy::class . ' is already taken by {service}::one().'];
    }

    /** @throws ReflectionException */
    public function testTheShortestAndTheLongest(): void
    {
        $service = new class {
            // 100 letters
            #[Job('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', attempts: 1, seconds: 1)]
            public function name(Tidy $tidy): void {}
        };

        self::assertCount(1, JobMethods::of([$service::class])->in());
    }

    public function testWithoutSignals(): void
    {
        $handler = pcntl_signal_get_handler(SIGTERM);
        $signals = Signals::listen(static function (): void {}, false);

        self::assertSame($handler, pcntl_signal_get_handler(SIGTERM));
        pcntl_async_signals(true);
        $signals->restore();
        self::assertTrue(pcntl_async_signals(false));
    }
}
