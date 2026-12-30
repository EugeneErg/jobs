# jobs

Background jobs for PHP, kept beside your data: a job added in a transaction is there only if the transaction is. Failed ones are repeated, a schedule adds its own, and any number of workers share the work.

```sh
composer require eugene-erg/jobs
```

PHP 8.3+. No framework: it takes a PSR-11 container, a PSR-20 clock and a PSR-3 log.

> **It is the core, without a table.** Where the jobs are kept is a [`Store`](src/Contracts/Store.php). One for PostgreSQL and MySQL is in [the framework](https://github.com/EugeneErg/framework#jobs); `MemoryStore` here is for tests.

## A job

```php
final readonly class TranslateEntry
{
    public function __construct(public string $entry, public string $language) {}
}

final readonly class Translator
{
    #[Job('translateEntry', attempts: 5, seconds: 60)]
    public function translate(TranslateEntry $job): void { /* … */ }
}
```

```php
$jobs->add(new TranslateEntry($id, 'en'));
$jobs->add(new TranslateEntry($id, 'en'), key: "{$id}:en");
$jobs->add(new TranslateEntry($id, 'en'), at: $tomorrow);
```

- **Add it in the transaction of the data it is about.** Then there is no job without the data, and no data without the job.
- **`key`: one is enough.** A waiting job with the same name and key gives its place to the new one. A job that has begun does not count: it may have read the old data.
- **The arguments are written as JSON** under the name of the job, not of the class. So a class may be renamed, a new argument with a default may be added, and an old one removed, while jobs wait.

| `#[Job]` | |
|---|---|
| `name` | must not change while jobs may wait under it |
| `attempts` | 5: how many times it is begun before it waits for a person |
| `seconds` | 300: when it has not ended by then, its worker is thought dead, and another one begins it |
| `queue` | `default`: a worker may do the jobs of chosen queues only |

## A worker

```php
$methods = JobMethods::of([Translator::class]);
$jobs = new Jobs($methods, $store, new SimpleSerializer(), $clock);

$worker = new Worker($methods, $store, new SimpleSerializer(), $container, $clock, $log);
$worker->work();                                  // until a signal
$worker->work(new Limits(untilEmpty: true));      // from cron
$worker->work(new Limits(seconds: 3600), ['mail']);
```

- **SIGTERM and SIGINT** let the job end first. This needs `ext-pcntl`; without it the process just dies, and the job is begun again when its `seconds` are over.
- **A failure of the store** goes out of `work()`: let Supervisor or systemd begin the process anew.
- **It ends by itself at 128 megabytes** and at the other `Limits`, for the same reason.
- **A job of an unknown name** is left alone: it may have been added by a newer version of the application.

## When it fails

Any exception is a failure. The next attempts are after 10 and 40 seconds, 3, 11 and 43 minutes, 3 hours, and then every 6, each up to a half later by chance. After the last one the job waits for a person: `$store->failed()`, `retry()`, `forget()`.

`throw new GiveUp('…')` says that another attempt would change nothing. The same is with arguments the class does not take any more, and with a job that has killed its worker as many times as it has attempts.

## Once or twice

**A job may be done twice**: when a worker dies after the work and before it has said so, or when the job takes longer than its `seconds`. So it is with every queue. There are two ways to live with that:

```php
#[Job('chargeOrder', seconds: 30)]
public function charge(ChargeOrder $job, Run $run): void
{
    $this->transactions->do(function () use ($job, $run): void {
        $this->orders->charge($job->order);
        $run->finish();                           // together with the data: exactly once
    });
}
```

- **What is done in the same database is done once** with `$run->finish()` in its transaction. If another worker has begun the job meanwhile, it throws, and the transaction is undone.
- **For the world outside**, a letter or a payment, give the other side a key of the request, or check first.

`$run->keep()` begins the seconds anew, for a long job that goes on; `$run->attempt()` and `$run->isLast()` tell which attempt it is.

## By a schedule

```php
#[Job('forgetOldSessions')]
#[Every('0 3 * * *')]
public function forget(ForgetOldSessions $job): void { /* … */ }
```

- The time is as in cron, in the time zone of the clock. All the arguments must have defaults.
- The next time waits in the store as any other job. So it is one for all the workers, and when none of them worked at three, it is done when the first one comes, once.

## The arguments

`SimpleSerializer` knows classes whose constructor takes everything into public properties: scalars, `null`, enums with values, `DateTimeImmutable`, arrays of what is in JSON, and other such classes. What it could not read back it refuses when the job is added. For anything more there is the interface `Serializer`.

## Do the workers keep up

`$store->waitsSince(['translateEntry'])` tells since when the first of these jobs could be taken and is not done. When that is long ago, no worker runs, or there are too few of them.

## In your tests

`JobQueue` is the same `Jobs` and the same `Worker`, with the jobs in memory.

```php
$queue = new JobQueue($clock, [Translator::class]);
$dictionary = new Dictionary($queue->jobs);

$dictionary->show($entry, 'fr');                            // orders a translation

self::assertSame(1, $queue->work(new Translator($backend))); // how many jobs were begun
self::assertSame([], $queue->exceptions());
```

- **An exception of a job does not come out of `work()`**, as in life: it is in `exceptions()`, and what will not be attempted any more is in `failed()`.
- **The clock is yours.** To see the next attempt or a job by a schedule, move it and call `work()` again.
- `work()` takes a service for each class you have named, and says which one is missing.

## A store of your own

`EugeneErg\Jobs\Testing\StorePromises` is a set of PHPUnit tests that any store must pass. What two processes do at one moment it does not check: that is for you to try.

## What is promised

Only a major version changes the classes without `@internal`: their methods and the names of the parameters, what a job is written as, and when a failed one is begun again. `Store` and `Serializer` are for you to implement, so they get no new methods in a minor version; `StorePromises` may get new tests of what is promised already. The texts of the errors and of the log may change.

## License

MIT
