<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use DateTimeImmutable;
use EugeneErg\Jobs\JobMethods;
use EugeneErg\Jobs\Jobs;
use EugeneErg\Jobs\MemoryStore;
use EugeneErg\Jobs\SimpleSerializer;
use EugeneErg\Jobs\Tests\Office\Office;
use EugeneErg\Jobs\Tests\Office\SendMail;
use EugeneErg\Jobs\Tests\Office\Tidy;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use stdClass;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Jobs')]
final class JobsTest extends TestCase
{
    private Clock $clock;
    private MemoryStore $store;
    private Jobs $jobs;

    /** @throws ReflectionException */
    #[Override]
    protected function setUp(): void
    {
        $this->clock = new Clock();
        $this->store = new MemoryStore();
        $this->jobs = new Jobs(JobMethods::of([Office::class]), $this->store, new SimpleSerializer(), $this->clock);
    }

    public function testWritesReadableJson(): void
    {
        $this->jobs->add(new SendMail("\u{44F}/anna"));
        $job = $this->store->take(['mail' => 1], $this->clock->now());

        self::assertSame("{\"to\":\"\u{44F}/anna\",\"times\":1}", $job?->arguments);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $job->id);
    }

    public function testNothingIsAnObjectToo(): void
    {
        $this->jobs->add(new Tidy());

        self::assertSame('{}', $this->store->take(['tidy' => 1], $this->clock->now())?->arguments);
    }

    public function testAKeyAndATime(): void
    {
        $this->jobs->add(new SendMail('anna'), str_repeat('a', 200));
        $this->jobs->add(new SendMail('boris'), str_repeat('a', 200), new DateTimeImmutable('2026-01-02 00:00:00 UTC'));

        self::assertNull($this->store->take(['mail' => 1], new DateTimeImmutable('2026-01-01 23:59:59 UTC')));
        self::assertSame('{"to":"boris","times":1}', $this->store->take(['mail' => 1], new DateTimeImmutable('2026-01-02 00:00:00 UTC'))?->arguments);
    }

    public function testALongKey(): void
    {
        $this->expectExceptionObject(new LogicException('A key must be no longer than 200 bytes: ' . str_repeat("\u{44F}", 101) . '.'));
        $this->jobs->add(new SendMail('anna'), str_repeat("\u{44F}", 101));
    }

    public function testWhatNobodyTakes(): void
    {
        $this->expectExceptionObject(new LogicException('No method with #[Job] takes stdClass.'));
        $this->jobs->add(new stdClass());
    }

    public function testWhatIsNotJson(): void
    {
        $this->expectExceptionObject(new LogicException("The arguments of 'mail' are not JSON: Malformed UTF-8 characters, possibly incorrectly encoded."));
        $this->jobs->add(new SendMail("\xFF"));
    }
}
