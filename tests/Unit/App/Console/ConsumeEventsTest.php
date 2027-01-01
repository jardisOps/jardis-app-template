<?php

declare(strict_types=1);

namespace Tests\Unit\App\Console;

use App\Console\ConsumeEvents;
use App\Console\WatchLoadedFiles;
use JardisAdapter\Messaging\Config\DatabaseTransportOptions;
use JardisAdapter\Messaging\Factory\ConnectionFactory;
use JardisAdapter\Messaging\Factory\ConsumerFactory;
use JardisAdapter\Messaging\Factory\PublisherFactory;
use JardisAdapter\Messaging\MessageConsumer;
use JardisAdapter\Messaging\MessagePublisher;
use JardisAdapter\Messaging\MessagingService;
use JardisSupport\Contract\Kernel\DomainKernelInterface;
use JardisSupport\Contract\Kernel\DomainResponseInterface;
use JardisSupport\Contract\Kernel\EventScope;
use JardisSupport\Contract\Kernel\ResponseStatus;
use JardisSupport\Contract\Messaging\MessagingServiceInterface;
use JardisSupport\Response\Data\DomainEventEnvelope;
use JardisSupport\Response\Data\Response\DomainResponse;
use JardisSupport\Response\Exception\NoDomainEventEnvelopeException;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Unit\App\Fixture\FakeMessaging;
use Tests\Unit\App\Fixture\NoTopicRouter;
use Tests\Unit\App\Fixture\StandInDomain;
use Tests\Unit\App\Fixture\StandInEvent;
use Tests\Unit\App\Fixture\StandInEventRouter;

/**
 * The worker command wires packages: the loop and the failure counter are
 * jardisadapter/messaging, the envelope and the hand-over are jardissupport/response,
 * the router is generated. Held here: the three steps of the callback, what is a failed
 * attempt (against the real database transport, not a mock of it), and the setup errors.
 * The domain is a stand-in with the shape of a generated facade (`events()` → router with TOPIC).
 */
final class ConsumeEventsTest extends TestCase
{
    private const SQLITE_SCHEMA = __DIR__ . '/../../../../vendor/jardisadapter/messaging/resources/sql/sqlite.sql';

    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    protected function setUp(): void
    {
        $this->out = fopen('php://memory', 'w+') ?: throw new \RuntimeException('no stream');
        $this->err = fopen('php://memory', 'w+') ?: throw new \RuntimeException('no stream');
        StandInEventRouter::$behaviour = null;
        StandInEventRouter::$seen = [];
    }

    protected function tearDown(): void
    {
        StandInEventRouter::$behaviour = null;
        StandInEventRouter::$seen = [];
    }

    /**
     * @param resource $stream
     */
    private function text($stream): string
    {
        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    private function kernel(?MessagingServiceInterface $messaging): DomainKernelInterface
    {
        $kernel = $this->createStub(DomainKernelInterface::class);
        $kernel->method('messaging')->willReturn($messaging);

        return $kernel;
    }

    /**
     * @param array<string, mixed> $bootstrapped
     */
    private function runWorker(array $bootstrapped): int
    {
        return (new ConsumeEvents($this->out, $this->err))($bootstrapped);
    }

    /**
     * @return array<string, mixed>
     */
    private function envelope(string $name = 'shop.order.placed', ?string $tenant = 'acme'): array
    {
        return [
            'event' => $name,
            'eventId' => 'evt-1',
            'occurredAt' => '2026-01-15T10:30:00+00:00',
            'tenant' => $tenant,
            'data' => ['orderId' => 7],
        ];
    }

    private function answer(ResponseStatus $status, object ...$events): DomainResponseInterface
    {
        return new DomainResponse(
            $status,
            [],
            [],
            [],
            [],
            $events === [] ? [] : [EventScope::Domain->value => ['order' => array_values($events)]],
        );
    }

    /**
     * Starts the command against a fake messaging port and returns the handler it registered.
     */
    private function startedHandler(FakeMessaging $messaging): \JardisSupport\Contract\Messaging\MessageHandlerInterface
    {
        $exit = $this->runWorker(['kernel' => $this->kernel($messaging), 'shop' => new StandInDomain()]);

        self::assertSame(0, $exit, $this->text($this->err));
        self::assertNotNull($messaging->handler);

        return $messaging->handler;
    }

    public function testItConsumesTheTopicOfTheRouterAndExitsZeroWhenTheLoopReturns(): void
    {
        $messaging = new FakeMessaging();

        $exit = $this->runWorker(['kernel' => $this->kernel($messaging), 'shop' => new StandInDomain()]);

        self::assertSame(0, $exit);
        self::assertSame('shop.events', $messaging->consumedTopic);
        self::assertSame("events: consuming topic 'shop.events'\nevents: stopped\n", $this->text($this->out));
        self::assertSame('', $this->text($this->err));
    }

    public function testASuccessfulAnswerHandsItsEventsBackUnderTheSameTopicWithTheTenantOfTheEnvelope(): void
    {
        StandInEventRouter::$behaviour = fn (DomainEventEnvelope $e): DomainResponseInterface
            => $this->answer(ResponseStatus::Success, new StandInEvent());
        $messaging = new FakeMessaging();
        $handler = $this->startedHandler($messaging);

        $handled = $handler->handle($this->envelope(), []);

        self::assertTrue($handled);
        self::assertCount(1, StandInEventRouter::$seen);
        self::assertSame('shop.order.placed', StandInEventRouter::$seen[0]->eventName());
        self::assertSame(['orderId' => 7], StandInEventRouter::$seen[0]->data());
        self::assertCount(1, $messaging->published);
        self::assertSame('shop.events', $messaging->published[0]['topic']);
        $message = $messaging->published[0]['message'];
        self::assertIsArray($message);
        self::assertSame('shop.order.shipped', $message['event']);
        self::assertSame('acme', $message['tenant'], 'the tenant of the envelope travels on');
    }

    public function testAFailedAnswerIsAFailedAttemptAndHandsNothingBack(): void
    {
        StandInEventRouter::$behaviour = fn (DomainEventEnvelope $e): DomainResponseInterface
            => $this->answer(ResponseStatus::NotFound, new StandInEvent());
        $messaging = new FakeMessaging();
        $handler = $this->startedHandler($messaging);

        self::assertFalse($handler->handle($this->envelope('unknown.event'), []));
        self::assertSame([], $messaging->published);
    }

    public function testAMessageThatIsNoEnvelopeIsNotCaughtHere(): void
    {
        $handler = $this->startedHandler(new FakeMessaging());

        try {
            $handler->handle(['event' => 'x'], []);
            self::fail('an array without the envelope keys must not be handled');
        } catch (NoDomainEventEnvelopeException) {
            self::assertSame([], StandInEventRouter::$seen, 'the router is not reached');
        }

        $this->expectException(NoDomainEventEnvelopeException::class);
        $handler->handle('plain text, no JSON object', []);
    }

    public function testAnExceptionOfTheRouterPropagates(): void
    {
        StandInEventRouter::$behaviour = static fn (DomainEventEnvelope $e): DomainResponseInterface
            => throw new RuntimeException('handler broke');
        $handler = $this->startedHandler(new FakeMessaging());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('handler broke');
        $handler->handle($this->envelope(), []);
    }

    /**
     * The failed attempt is the transport's: against the real database transport (SQLite, the
     * schema file of jardisadapter/messaging) a broken message and a throwing handler are each
     * counted with their error, and the loop goes on to the next event.
     */
    public function testTheDatabaseTransportCountsBrokenMessagesAndThrowingHandlersAndGoesOn(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec((string) file_get_contents(
            dirname(__DIR__, 4) . '/vendor/jardisadapter/messaging/resources/sql/sqlite.sql',
        ));
        $connection = (new ConnectionFactory())->fromPdo($pdo);
        $options = new DatabaseTransportOptions(pollingIntervalMs: 0);
        $consumer = new MessageConsumer((new ConsumerFactory())->database($connection, $options));
        $messaging = new MessagingService(
            publisherFactory: static fn () => new MessagePublisher((new PublisherFactory())->database($connection, $options)),
            consumerFactory: static fn () => $consumer,
        );

        $messaging->publish('shop.events', ['event' => 'x']);
        $messaging->publish('shop.events', $this->envelope('shop.order.placed'));
        $messaging->publish('shop.events', $this->envelope('shop.order.shipped'));

        $calls = 0;
        StandInEventRouter::$behaviour = function (DomainEventEnvelope $e) use (&$calls, $consumer): DomainResponseInterface {
            if (++$calls === 1) {
                throw new RuntimeException('handler broke');
            }
            $consumer->stop(); // the last event of the test ends the loop (a signal does it in operation)

            return $this->answer(ResponseStatus::Success);
        };

        $exit = $this->runWorker(['kernel' => $this->kernel($messaging), 'shop' => new StandInDomain()]);

        self::assertSame(0, $exit, $this->text($this->err));
        $statement = $pdo->query('SELECT id, attempts, last_error, processed_at FROM domain_events ORDER BY id');
        self::assertNotFalse($statement);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        self::assertCount(3, $rows);
        self::assertSame(1, (int) $rows[0]['attempts'], 'the broken message is one failed attempt');
        self::assertStringContainsString('envelope', strtolower((string) $rows[0]['last_error']));
        self::assertNull($rows[0]['processed_at']);
        self::assertSame(1, (int) $rows[1]['attempts'], 'the throwing handler is one failed attempt, the loop went on');
        self::assertSame('handler broke', $rows[1]['last_error']);
        self::assertNull($rows[1]['processed_at']);
        self::assertNotNull($rows[2]['processed_at'], 'the next event was processed');
        self::assertSame(2, $calls);
    }

    public function testWithoutAKernelItIsASetupError(): void
    {
        self::assertSame(2, $this->runWorker(['shop' => new StandInDomain()]));
        self::assertStringContainsString('does not provide a kernel', $this->text($this->err));
    }

    /** A new project: nothing to consume yet is no error; the domain that declares an event comes with new code. */
    public function testWithoutADomainEventItWaitsUntilTheCodeChanges(): void
    {
        $messaging = new FakeMessaging();
        $bootstrap = sys_get_temp_dir() . '/consume-events-' . bin2hex(random_bytes(6));
        $watch = new WatchLoadedFiles([$bootstrap]);
        $this->inBackground('touch ' . escapeshellarg($bootstrap));

        try {
            $exit = (new ConsumeEvents($this->out, $this->err, $watch))(
                ['kernel' => $this->kernel($messaging), 'shop' => new \stdClass()],
            );
        } finally {
            @unlink($bootstrap);
        }

        self::assertSame(0, $exit);
        self::assertSame('', $this->text($this->err));
        self::assertSame(
            "events: no domain event yet, waiting until the domain is built and declares one\n"
            . "events: code or settings changed, ending for a restart\n",
            $this->text($this->out),
        );
        self::assertNull($messaging->consumedTopic);
    }

    /** PHP is process 1 in the container: without a handler of its own the stop would take the 10 seconds to the kill. */
    public function testAStopSignalEndsTheWaitAtOnce(): void
    {
        $this->inBackground('kill -TERM ' . getmypid());
        $start = microtime(true);

        $exit = $this->runWorker(['kernel' => $this->kernel(new FakeMessaging()), 'shop' => new \stdClass()]);

        self::assertSame(0, $exit);
        self::assertStringEndsWith("events: stopped\n", $this->text($this->out));
        self::assertLessThan(2.0, microtime(true) - $start);
    }

    /** Against the real database transport: its error text is what the command recognises. */
    public function testWithoutTheEventTableItWaitsAndThenHandlesTheFirstEvent(): void
    {
        $file = sys_get_temp_dir() . '/consume-events-' . bin2hex(random_bytes(6)) . '.sqlite';
        $consumer = $this->databaseConsumer(new PDO('sqlite:' . $file));
        StandInEventRouter::$behaviour = function (DomainEventEnvelope $e) use ($consumer): DomainResponseInterface {
            $consumer->stop();

            return $this->answer(ResponseStatus::Success);
        };
        $migrateAndPublish = sprintf(
            '$pdo = new PDO(%s); $pdo->exec(file_get_contents(%s));'
            . '$pdo->prepare("INSERT INTO domain_events (topic, payload, created_at) VALUES (?, ?, 0)")->execute([%s, %s]);',
            var_export('sqlite:' . $file, true),
            var_export(self::SQLITE_SCHEMA, true),
            var_export('shop.events', true),
            var_export(json_encode($this->envelope(), JSON_THROW_ON_ERROR), true),
        );
        $this->inBackground(PHP_BINARY . ' -r ' . escapeshellarg($migrateAndPublish));

        try {
            $exit = $this->runWorker([
                'kernel' => $this->kernel(new MessagingService(
                    publisherFactory: static fn () => throw new \LogicException('not used'),
                    consumerFactory: static fn () => $consumer,
                )),
                'shop' => new StandInDomain(),
            ]);
        } finally {
            @unlink($file);
        }

        self::assertSame(0, $exit, $this->text($this->err));
        self::assertCount(1, StandInEventRouter::$seen);
        self::assertSame(1, substr_count($this->text($this->out), 'make db-migrate'), 'said once, not every second');
    }

    /** New code after a build: the running loop ends by itself, the container starts the command again. */
    public function testARunningLoopEndsWhenAWatchedFileChanges(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec((string) file_get_contents(self::SQLITE_SCHEMA));
        $consumer = $this->databaseConsumer($pdo);
        $file = (string) tempnam(sys_get_temp_dir(), 'consume-events-');
        $watch = new WatchLoadedFiles([$file]);
        $this->inBackground('touch -t 203001010000 ' . escapeshellarg($file));

        try {
            $exit = (new ConsumeEvents($this->out, $this->err, $watch))([
                'kernel' => $this->kernel(new MessagingService(
                    publisherFactory: static fn () => throw new \LogicException('not used'),
                    consumerFactory: static fn () => $consumer,
                )),
                'shop' => new StandInDomain(),
            ]);
        } finally {
            unlink($file);
        }

        self::assertSame(0, $exit, $this->text($this->err));
        self::assertStringEndsWith("code or settings changed, ending for a restart\n", $this->text($this->out));
    }

    private function databaseConsumer(PDO $pdo): MessageConsumer
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return new MessageConsumer((new ConsumerFactory())->database(
            (new ConnectionFactory())->fromPdo($pdo),
            new DatabaseTransportOptions(pollingIntervalMs: 50),
        ));
    }

    /** Runs a shell command shortly after the command under test has started to wait. */
    private function inBackground(string $command): void
    {
        exec('(sleep 0.5; ' . $command . ') > /dev/null 2>&1 &');
    }

    public function testWithoutMessagingItIsASetupError(): void
    {
        $exit = $this->runWorker(['kernel' => $this->kernel(null), 'shop' => new \stdClass()]);

        self::assertSame(2, $exit);
        self::assertStringContainsString('no messaging', $this->text($this->err));
        self::assertStringContainsString('MESSAGING_TRANSPORT', $this->text($this->err));
    }

    public function testTwoDomainsWithAnEventRouterAreASetupError(): void
    {
        $exit = $this->runWorker([
            'kernel' => $this->kernel(new FakeMessaging()),
            'shop' => new StandInDomain(),
            'billing' => new StandInDomain(),
        ]);

        self::assertSame(2, $exit);
        self::assertStringContainsString('More than one domain', $this->text($this->err));
    }

    public function testARouterWithoutATopicIsASetupError(): void
    {
        $exit = $this->runWorker([
            'kernel' => $this->kernel(new FakeMessaging()),
            'shop' => new StandInDomain(new NoTopicRouter()),
        ]);

        self::assertSame(2, $exit);
        self::assertStringContainsString('TOPIC', $this->text($this->err));
    }

    public function testAFailingLoopIsExitOneWithTheMessage(): void
    {
        $messaging = new FakeMessaging();
        $messaging->consumeFailure = new RuntimeException('database is gone');

        $exit = $this->runWorker(['kernel' => $this->kernel($messaging), 'shop' => new StandInDomain()]);

        self::assertSame(1, $exit);
        self::assertStringContainsString('database is gone', $this->text($this->err));
        self::assertStringNotContainsString('stopped', $this->text($this->out));
    }
}
