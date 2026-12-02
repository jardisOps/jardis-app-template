<?php

declare(strict_types=1);

namespace Tests\Unit\App\Console;

use App\Console\ConsumeEvents;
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

    public function testWithoutADomainEventItIsASetupError(): void
    {
        $messaging = new FakeMessaging();

        $exit = $this->runWorker(['kernel' => $this->kernel($messaging), 'shop' => new \stdClass()]);

        self::assertSame(2, $exit);
        self::assertStringContainsString('no domain event', $this->text($this->err));
        self::assertNull($messaging->consumedTopic);
    }

    public function testWithoutMessagingItIsASetupError(): void
    {
        $exit = $this->runWorker(['kernel' => $this->kernel(null), 'shop' => new StandInDomain()]);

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
