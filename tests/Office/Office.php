<?php

declare(strict_types=1);

namespace EugeneErg\Jobs\Tests\Office;

use Closure;
use EugeneErg\Jobs\Attributes\Every;
use EugeneErg\Jobs\Attributes\Job;
use EugeneErg\Jobs\Run;

/** Does what the test says, and remembers what it was asked for. */
final class Office
{
    /** @var list<string> */
    public array $done = [];

    /** @param null|Closure(Run): void $work */
    public function __construct(public ?Closure $work = null) {}

    #[Job('mail', attempts: 3, seconds: 60)]
    public function send(SendMail $mail, Run $run): void
    {
        $this->done[] = "{$mail->to} {$mail->times}, attempt {$run->attempt()}" . ($run->isLast() ? ', the last' : '');

        if ($this->work !== null) {
            ($this->work)($run);
        }
    }

    #[Job('stamps', queue: 'slow')]
    #[Every('0 3 * * *')]
    #[Every('@monthly')]
    public function count(CountStamps $stamps): void
    {
        $this->done[] = $stamps->drawer;
    }

    #[Job('tidy')]
    public function tidy(Tidy $tidy): void
    {
        $this->done[] = $tidy::class;
    }

    public function notAJob(): void {}
}
