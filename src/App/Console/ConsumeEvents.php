<?php

declare(strict_types=1);

namespace App\Console;

use App\FindEventRouter;
use JardisAdapter\Messaging\Handler\CallbackHandler;
use JardisSupport\Contract\Kernel\DomainKernelInterface;
use JardisSupport\Response\Exception\NoDomainEventEnvelopeException;
use JardisSupport\Response\Handler\Event\PublishDomainEvents;
use JardisSupport\Response\Handler\Event\ReadDomainEventEnvelope;
use RuntimeException;

/**
 * `bin/console events:consume` — the event worker: picks the domain events of the
 * domain's topic off the queue and hands each one to the generated event router.
 *
 * Wiring only, every step is a package: the loop (`messaging()->consume()`, stop on
 * SIGTERM/SIGINT, failure counter of the database transport) is `jardisadapter/messaging`;
 * the envelope is read by `ReadDomainEventEnvelope` and its events are handed back by
 * `PublishDomainEvents` (both `jardissupport/response`); which handler an event name
 * reaches is the generated `{Domain}EventRouter`, found by {@see FindEventRouter}.
 *
 * The callback does exactly three things per message: read the envelope, call the
 * router, hand the events of the router's answer to the queue under the same topic
 * (tenant from the envelope). Its return value is `isSuccess()` of the answer. A
 * message that is no envelope and any exception of the router are not caught here.
 * What a failed attempt (`false` or exception) does is the transport's behaviour:
 * - database: counted (`attempts`, `last_error`), the loop goes on, after
 *   `MESSAGING_DB_MAX_ATTEMPTS` the row is no longer fetched; an exception counts too.
 * - rabbitmq: `false` requeues (nack) and ends the loop (exit 0, the restart gets the
 *   message again, no limit); an exception requeues and ends the loop with exit 1.
 * - redis: `false` ends the loop (exit 0); no ack, no consumer group, the position is
 *   in memory only, so the restart reads the stream again from the start; an exception
 *   ends the loop with exit 1.
 * There is no session: the tenant comes from the envelope and the domain checks no right.
 *
 * Exit codes: 0 after a stop signal, or (rabbitmq, redis) after `false` from the
 * callback; 1 when the loop itself fails (e.g. database down; rabbitmq/redis: an
 * exception of the router) — the container restarts; 2 for a setup error (no kernel,
 * no domain event, no messaging).
 */
final class ConsumeEvents
{
    /**
     * @param resource $out receives the start and stop line
     * @param resource $err receives every failure message
     */
    public function __construct(private $out = STDOUT, private $err = STDERR)
    {
    }

    /**
     * @param array<string, mixed> $bootstrapped the array returned by src/App/bootstrap.php
     */
    public function __invoke(array $bootstrapped): int
    {
        $kernel = $bootstrapped['kernel'] ?? null;
        if (!$kernel instanceof DomainKernelInterface) {
            return $this->fail('the bootstrap does not provide a kernel', 2);
        }

        try {
            $source = (new FindEventRouter())($bootstrapped);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), 2);
        }
        if ($source === null) {
            return $this->fail(
                'no domain event: no domain offers events() (the domain declares no domain event, or is not built yet)',
                2,
            );
        }

        $messaging = $kernel->messaging();
        if ($messaging === null) {
            return $this->fail(
                'no messaging: set MESSAGING_TRANSPORT (database, redis, rabbitmq) and install jardisadapter/messaging',
                2,
            );
        }

        $topic = $source['topic'];
        $router = $source['router'];
        $read = new ReadDomainEventEnvelope();
        $publish = new PublishDomainEvents($kernel->logger());

        $handler = new CallbackHandler(
            static function (string|array $message) use ($router, $read, $publish, $messaging, $topic): bool {
                if (!is_array($message)) {
                    throw new NoDomainEventEnvelopeException('the message is not a JSON object');
                }

                $envelope = $read($message);
                $answer = $router($envelope);
                $publish($answer, $messaging, $topic, $envelope->tenant());

                return $answer->isSuccess();
            },
        );

        fwrite($this->out, sprintf("events: consuming topic '%s'\n", $topic));

        try {
            $messaging->consume($topic, $handler);
        } catch (\Throwable $e) {
            return $this->fail(sprintf('%s: %s', $e::class, $e->getMessage()), 1);
        }

        fwrite($this->out, "events: stopped\n");

        return 0;
    }

    private function fail(string $message, int $code): int
    {
        fwrite($this->err, 'events:consume: ' . $message . "\n");

        return $code;
    }
}
