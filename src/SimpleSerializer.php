<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use BackedEnum;
use DateTimeImmutable;
use EugeneErg\Jobs\Contracts\Serializer;
use LogicException;
use Override;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use stdClass;
use UnitEnum;

/**
 * Knows the classes whose constructor takes everything into public properties: scalars, null, enums with values,
 * DateTimeImmutable, arrays of what is in JSON, and other such classes.
 */
final readonly class SimpleSerializer implements Serializer
{
    private const string MOMENT = 'Y-m-d\TH:i:s.uP';

    /** @throws ReflectionException */
    #[Override]
    public function write(object $arguments): array
    {
        $values = [];

        foreach (self::parameters($arguments::class) as $parameter) {
            $place = $arguments::class . "::\${$parameter->name}";

            $property = $parameter->isPromoted() ? new ReflectionProperty($arguments, $parameter->name) : null;

            if ($property?->isPublic() !== true) {
                throw new LogicException("{$place} must be a public property written in the constructor, or it cannot be read back.");
            }

            $values[$parameter->name] = $this->written($property->getValue($arguments), $parameter->getType(), $place);
        }

        if (\count((array) $arguments) !== \count($values)) {
            throw new LogicException($arguments::class . ' holds more than its constructor takes, so it cannot be read back.');
        }

        return $values;
    }

    /**
     * @throws InvalidArguments
     * @throws ReflectionException
     */
    #[Override]
    public function read(string $class, array $values): object
    {
        $given = [];

        foreach (self::parameters($class) as $parameter) {
            $place = "{$class}::\${$parameter->name}";

            if (\array_key_exists($parameter->name, $values)) {
                $given[$parameter->name] = $this->taken($values[$parameter->name], $parameter->getType(), $place);
            } elseif (!$parameter->isDefaultValueAvailable()) {
                throw new InvalidArguments("{$place} was not written and has no default.");
            }
        }

        return new $class(...$given);
    }

    /** @throws ReflectionException */
    private function written(mixed $value, ?ReflectionType $type, string $place): mixed
    {
        $class = \is_object($value) ? $value::class : null;

        if (\is_object($value) && !($type instanceof ReflectionNamedType && $type->getName() === $class)) {
            throw new LogicException("{$place} holds {$class}: its type must name this very class, or it cannot be read back.");
        }

        return match (true) {
            $value === null || \is_scalar($value) => $value,
            \is_array($value) => array_map(fn(mixed $one): mixed => $this->written($one, null, "an element of {$place}"), $value),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => throw new LogicException("{$place}: the cases of {$class} must have values to be written."),
            $value instanceof DateTimeImmutable => $value->format(self::MOMENT),
            \is_object($value) => $this->write($value),
            default => throw new LogicException("{$place} is not a value of JSON."),
        };
    }

    /**
     * @throws InvalidArguments
     * @throws ReflectionException
     */
    private function taken(mixed $value, ?ReflectionType $type, string $place): mixed
    {
        if ($value === null) {
            return $type?->allowsNull() ?? true ? null : throw self::wrong($value, $type, $place);
        }

        $names = match (true) {
            $type instanceof ReflectionNamedType => [$type->getName()],
            $type instanceof ReflectionUnionType => array_map(static fn(ReflectionType $one): string => (string) $one, $type->getTypes()),
            default => ['mixed'],
        };
        $class = $names[0] ?? '';

        if (\in_array($value instanceof stdClass ? 'array' : get_debug_type($value), $names, true) || $names === ['mixed']) {
            return self::plain($value);
        }

        return match (true) {
            \is_int($value) && \in_array('float', $names, true) => $value,
            is_subclass_of($class, BackedEnum::class) && (\is_int($value) || \is_string($value)) => self::enum($class, $value) ?? throw self::wrong($value, $type, $place),
            $class === DateTimeImmutable::class && \is_string($value) => self::moment($value) ?? throw self::wrong($value, $type, $place),
            class_exists($class) && !enum_exists($class) && $value instanceof stdClass => $this->read($class, get_object_vars($value)),
            default => throw self::wrong($value, $type, $place),
        };
    }

    private static function moment(string $value): ?DateTimeImmutable
    {
        $moment = DateTimeImmutable::createFromFormat(self::MOMENT, $value);

        return $moment === false ? null : $moment;
    }

    /** The objects of JSON are arrays with names in PHP. */
    private static function plain(mixed $value): mixed
    {
        $value = $value instanceof stdClass ? get_object_vars($value) : $value;

        return \is_array($value) ? array_map(self::plain(...), $value) : $value;
    }

    /** @param class-string<BackedEnum> $class */
    private static function enum(string $class, int|string $value): ?BackedEnum
    {
        foreach ($class::cases() as $case) {
            if ($case->value === $value) {
                return $case;
            }
        }

        return null;
    }

    private static function wrong(mixed $value, ?ReflectionType $type, string $place): InvalidArguments
    {
        return new InvalidArguments("{$place} is {$type} now, and " . get_debug_type($value) . ' was written: ' . mb_strimwidth((string) json_encode($value, JSON_UNESCAPED_UNICODE), 0, 100, '…') . '.');
    }

    /**
     * @param class-string $class
     *
     * @return list<ReflectionParameter>
     *
     * @throws ReflectionException
     */
    private static function parameters(string $class): array
    {
        return (new ReflectionClass($class))->getConstructor()?->getParameters() ?? [];
    }
}
