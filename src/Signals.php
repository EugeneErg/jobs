<?php

declare(strict_types=1);

namespace EugeneErg\Jobs;

use Closure;

/**
 * SIGTERM and SIGINT, by which a process is asked to end. Without ext-pcntl it just dies, and its job is taken again later.
 *
 * @internal
 */
final readonly class Signals
{
    /** @param array<int, (callable(): mixed)|int> $before */
    private function __construct(private array $before, private bool $wasAsync) {}

    /**
     * @param Closure(): void $asked
     * @param bool            $isPossible whether there is ext-pcntl
     */
    public static function listen(Closure $asked, bool $isPossible): self
    {
        if (!$isPossible) {
            return new self([], $isPossible);
        }

        $wasAsync = pcntl_async_signals(true);
        $before = [];

        foreach ([SIGTERM, SIGINT] as $signal) {
            $before[$signal] = pcntl_signal_get_handler($signal);
            pcntl_signal($signal, static function () use ($asked): void {
                $asked();
            });
        }

        return new self($before, $wasAsync);
    }

    public function restore(): void
    {
        foreach ($this->before as $signal => $handler) {
            pcntl_signal($signal, $handler);
        }

        if ($this->before !== []) {
            pcntl_async_signals($this->wasAsync);
        }
    }
}
