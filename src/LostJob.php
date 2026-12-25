<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use RuntimeException;

/** The job has taken longer than it may, and another worker has begun it. */
final class LostJob extends RuntimeException {}
