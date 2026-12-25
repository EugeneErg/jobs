<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests;

use EugeneErg\Jobs\Attributes\Every;
use EugeneErg\Jobs\Attributes\Job;
use EugeneErg\Jobs\Tests\Office\Tidy;

final class Impossible
{
    #[Job('never')]
    #[Every('0 0 30 2 *')]
    public function work(Tidy $tidy): void {}
}
