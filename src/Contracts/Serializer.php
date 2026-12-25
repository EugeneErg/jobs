<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Contracts;

use EugeneErg\Jobs\InvalidArguments;
use LogicException;

/** Makes values of JSON from the arguments of a job, and back. */
interface Serializer
{
    /**
     * @return array<string, mixed>
     *
     * @throws LogicException when the object has what cannot be read back
     */
    public function write(object $arguments): array;

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     * @param array<mixed>    $values may be written by an older version of the class
     *
     * @return T
     *
     * @throws InvalidArguments
     */
    public function read(string $class, array $values): object;
}
