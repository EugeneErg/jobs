<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use DomainException;
use EugeneErg\Jobs\Attributes\Job;
use EugeneErg\Jobs\Tests\Office\Tidy;

final class Stubborn
{
    #[Job('stubborn', attempts: 100)]
    public function work(Tidy $tidy): never
    {
        throw new DomainException('Not today.');
    }
}
