<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use Override;
use Psr\Container\ContainerInterface;

final readonly class Services implements ContainerInterface
{
    public function __construct(private object $service) {}

    #[Override]
    public function get(string $id): object
    {
        return $this->service;
    }

    #[Override]
    public function has(string $id): bool
    {
        return true;
    }
}
