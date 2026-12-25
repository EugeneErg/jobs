<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Testing;

use LogicException;
use Override;
use Psr\Container\ContainerInterface;

/** @internal */
final readonly class GivenServices implements ContainerInterface
{
    /** @param array<object> $services */
    public function __construct(private array $services) {}

    /** @throws LogicException */
    #[Override]
    public function get(string $id): object
    {
        return $this->find($id) ?? throw new LogicException("Give the {$id}: its methods do jobs.");
    }

    #[Override]
    public function has(string $id): bool
    {
        return $this->find($id) !== null;
    }

    private function find(string $class): ?object
    {
        foreach ($this->services as $service) {
            if ($service instanceof $class) {
                return $service;
            }
        }

        return null;
    }
}
