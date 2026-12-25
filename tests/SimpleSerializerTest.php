<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use ArrayObject;
use DateTimeImmutable;
use EugeneErg\Jobs\InvalidArguments;
use EugeneErg\Jobs\SimpleSerializer;
use EugeneErg\Jobs\Tests\Office\SendMail;
use EugeneErg\Jobs\Tests\Office\Tidy;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use stdClass;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Jobs')]
final class SimpleSerializerTest extends TestCase
{
    /**
     * @throws InvalidArguments
     * @throws ReflectionException
     */
    public function testEverythingComesBack(): void
    {
        $all = new Everything('a', 1, 1.0, true, null, Color::Red, Size::Big, new DateTimeImmutable('2026-01-01 12:00:00.123456 +02:00'), ['a' => [1, null], 'b' => ['c' => 'd']], new SendMail('anna'), null, 5, ['any' => 1.5]);
        $written = (new SimpleSerializer())->write($all);

        self::assertSame([
            'text' => 'a', 'number' => 1, 'fraction' => 1.0, 'flag' => true, 'nothing' => null, 'color' => 'red', 'size' => 2,
            'moment' => '2026-01-01T12:00:00.123456+02:00', 'list' => ['a' => [1, null], 'b' => ['c' => 'd']], 'mail' => ['to' => 'anna', 'times' => 1],
            'noMail' => null, 'either' => 5, 'any' => ['any' => 1.5],
        ], $written);
        self::assertEquals($all, (new SimpleSerializer())->read(Everything::class, self::sent($written)));
        self::assertSame(1.0, (new SimpleSerializer())->read(Everything::class, self::sent(['fraction' => 1] + $written))->fraction);
        self::assertSame('b', (new SimpleSerializer())->read(Everything::class, self::sent(['either' => 'b'] + $written))->either);
    }

    /**
     * @throws InvalidArguments
     * @throws ReflectionException
     */
    public function testWhatAnOlderVersionHasWritten(): void
    {
        self::assertEquals(new SendMail('anna', 1), (new SimpleSerializer())->read(SendMail::class, ['to' => 'anna', 'copy' => 'boris']));
        self::assertEquals(new Tidy(), (new SimpleSerializer())->read(Tidy::class, ['to' => 'anna']));
    }

    /**
     * @param array<string, mixed> $wrong
     *
     * @throws InvalidArguments
     * @throws ReflectionException
     */
    #[DataProvider('provideWhatIsNotTakenNowCases')]
    public function testWhatIsNotTakenNow(array $wrong, string $message): void
    {
        $values = ['text' => 'a', 'number' => 1, 'fraction' => 1.5, 'flag' => true, 'nothing' => null, 'color' => 'red', 'size' => 2, 'moment' => '2026-01-01T12:00:00.123456+02:00', 'list' => [], 'mail' => ['to' => 'anna'], 'noMail' => null, 'either' => 1, 'any' => 1];
        $this->expectExceptionObject(new InvalidArguments($message));
        (new SimpleSerializer())->read(Everything::class, self::sent($wrong + $values));
    }

    /** @return iterable<array{array<string, mixed>, string}> */
    public static function provideWhatIsNotTakenNowCases(): iterable
    {
        yield [['text' => 1], Everything::class . '::$text is string now, and int was written: 1.'];

        yield [['text' => null], Everything::class . '::$text is string now, and null was written: null.'];

        yield [['number' => 1.5], Everything::class . '::$number is int now, and float was written: 1.5.'];

        yield [['number' => str_repeat("\u{44F}", 100)], Everything::class . '::$number is int now, and string was written: "' . str_repeat("\u{44F}", 98) . '….'];

        yield [['fraction' => '1'], Everything::class . '::$fraction is float now, and string was written: "1".'];

        yield [['color' => 'blue'], Everything::class . '::$color is ' . Color::class . ' now, and string was written: "blue".'];

        yield [['color' => ['a']], Everything::class . '::$color is ' . Color::class . ' now, and array was written: ["a"].'];

        yield [['color' => ['a' => 1]], Everything::class . '::$color is ' . Color::class . ' now, and stdClass was written: {"a":1}.'];

        yield [['size' => '2'], Everything::class . '::$size is ' . Size::class . ' now, and string was written: "2".'];

        yield [['moment' => 'tomorrow'], Everything::class . '::$moment is DateTimeImmutable now, and string was written: "tomorrow".'];

        yield [['moment' => 5], Everything::class . '::$moment is DateTimeImmutable now, and int was written: 5.'];

        yield [['list' => 'a'], Everything::class . '::$list is array now, and string was written: "a".'];

        yield [['mail' => 'anna'], Everything::class . '::$mail is ' . SendMail::class . ' now, and string was written: "anna".'];

        yield [['mail' => ['times' => 1]], SendMail::class . '::$to was not written and has no default.'];

        yield [['noMail' => ['to' => 5]], SendMail::class . '::$to is string now, and int was written: 5.'];

        yield [['either' => true], Everything::class . '::$either is string|int now, and bool was written: true.'];
    }

    /** @throws ReflectionException */
    #[DataProvider('provideWhatCannotBeReadBackCases')]
    public function testWhatCannotBeReadBack(object $arguments, string $message): void
    {
        $this->expectExceptionObject(new LogicException($message));
        (new SimpleSerializer())->write($arguments);
    }

    /** @return iterable<array{object, string}> */
    public static function provideWhatCannotBeReadBackCases(): iterable
    {
        yield [new Secret('a'), Secret::class . '::$word must be a public property written in the constructor, or it cannot be read back.'];

        yield [new NotKept('a'), NotKept::class . '::$word must be a public property written in the constructor, or it cannot be read back.'];

        yield [new Growing('a'), Growing::class . ' holds more than its constructor takes, so it cannot be read back.'];

        yield [(object) ['a' => 1], 'stdClass holds more than its constructor takes, so it cannot be read back.'];

        yield [new Anything(new Tidy()), Anything::class . '::$value holds ' . Tidy::class . ': its type must name this very class, or it cannot be read back.'];

        yield [new Anything([[Color::Red]]), 'an element of an element of ' . Anything::class . '::$value holds ' . Color::class . ': its type must name this very class, or it cannot be read back.'];

        yield [new Anything(STDERR), Anything::class . '::$value is not a value of JSON.'];

        yield [new WithCase(Side::Left), WithCase::class . '::$side: the cases of ' . Side::class . ' must have values to be written.'];

        yield [new WithObject(new ArrayObject([1])), WithObject::class . '::$value holds ArrayObject: its type must name this very class, or it cannot be read back.'];
    }

    /**
     * @throws InvalidArguments
     * @throws ReflectionException
     */
    public function testWithoutATypeAnythingIsTaken(): void
    {
        foreach ([null, 5, ['a' => 1]] as $value) {
            self::assertSame($value, (new SimpleSerializer())->read(Untyped::class, self::sent(['value' => $value]))->value);
        }
    }

    /**
     * As it comes from JSON.
     *
     * @param array<string, mixed> $values
     *
     * @return array<mixed>
     */
    private static function sent(array $values): array
    {
        $sent = json_decode((string) json_encode($values, JSON_PRESERVE_ZERO_FRACTION));

        return $sent instanceof stdClass ? get_object_vars($sent) : [];
    }
}

enum Color: string
{
    case Red = 'red';
}

enum Size: int
{
    case Small = 1;
    case Big = 2;
}

enum Side
{
    case Left;
}

final readonly class Everything
{
    /** @param array<mixed> $list */
    public function __construct(
        public string $text,
        public int $number,
        public float $fraction,
        public bool $flag,
        public ?string $nothing,
        public Color $color,
        public Size $size,
        public DateTimeImmutable $moment,
        public array $list,
        public SendMail $mail,
        public ?SendMail $noMail,
        public int|string $either,
        public mixed $any,
    ) {}
}

final readonly class Secret
{
    public function __construct(private string $word) {}

    public function word(): string
    {
        return $this->word;
    }
}

final readonly class NotKept
{
    public string $other;

    public function __construct(string $word)
    {
        $this->other = $word;
    }
}

final class Growing
{
    public int $more = 1;

    public function __construct(public string $word) {}
}

final readonly class Anything
{
    public function __construct(public mixed $value) {}
}

final readonly class WithCase
{
    public function __construct(public Side $side) {}
}

final readonly class WithObject
{
    public function __construct(public ?object $value) {}
}

final class Untyped
{
    // @phpstan-ignore missingType.parameter
    public function __construct(public $value) {}
}
