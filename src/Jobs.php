<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use DateTimeImmutable;
use EugeneErg\Jobs\Contracts\Serializer;
use EugeneErg\Jobs\Contracts\Store;
use JsonException;
use LogicException;
use Psr\Clock\ClockInterface;
use Random\Randomizer;

/** Gives work to be done later, by another process. */
final readonly class Jobs
{
    /** The longest key a store must keep. */
    private const int LONGEST_KEY = 200;

    public function __construct(private JobMethods $methods, private Store $store, private Serializer $serializer, private ClockInterface $clock) {}

    /**
     * Writes a job down. Do it in the transaction of the data it is about.
     *
     * @param object                 $arguments what the method with #[Job] takes: by its class the job is found
     * @param null|string            $key       a waiting job with the same key gives its place to this one
     * @param null|DateTimeImmutable $at        not to be begun before; now, when it is not said
     *
     * @throws LogicException when no job takes such an object, or it cannot be written
     */
    public function add(object $arguments, ?string $key = null, ?DateTimeImmutable $at = null): void
    {
        if ($key !== null && \strlen($key) > self::LONGEST_KEY) {
            throw new LogicException('A key must be no longer than ' . self::LONGEST_KEY . " bytes: {$key}.");
        }

        $name = $this->methods->taking($arguments::class)->name;

        try {
            $json = json_encode((object) $this->serializer->write($arguments), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException $exception) {
            throw new LogicException("The arguments of '{$name}' are not JSON: {$exception->getMessage()}.", 0, $exception);
        }

        $this->store->add(new NewJob(self::id(), $name, $json, $key, $at ?? $this->clock->now()));
    }

    /**
     * 128 random bits.
     *
     * @internal
     */
    public static function id(): string
    {
        return bin2hex((new Randomizer())->getBytes(16));
    }
}
