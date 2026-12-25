<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use RuntimeException;

/** Thrown by a job for which another attempt would change nothing: it waits for a person at once. */
final class GiveUp extends RuntimeException {}
