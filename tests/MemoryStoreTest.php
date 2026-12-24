<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use EugeneErg\Jobs\Contracts\Store;
use EugeneErg\Jobs\MemoryStore;
use EugeneErg\Jobs\Testing\StorePromises;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Jobs')]
final class MemoryStoreTest extends TestCase
{
    use StorePromises;

    private MemoryStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new MemoryStore();
    }

    #[Override]
    private function store(): Store
    {
        return $this->store;
    }
}
