<?php

declare(strict_types=1);

namespace Tests\Unit\App\Fixture;

use JardisSupport\Contract\Messaging\MessageConsumerInterface;
use JardisSupport\Contract\Messaging\MessageHandlerInterface;
use JardisSupport\Contract\Messaging\MessagePublisherInterface;
use JardisSupport\Contract\Messaging\MessagingServiceInterface;
use LogicException;
use Throwable;

/**
 * Fake of the messaging port: records what is published and which handler `consume()` got.
 * `consume()` returns at once (a stop signal) or throws `$consumeFailure`.
 */
final class FakeMessaging implements MessagingServiceInterface
{
    /** @var list<array{topic: string, message: string|object|array<mixed>}> */
    public array $published = [];

    public ?string $consumedTopic = null;

    public ?MessageHandlerInterface $handler = null;

    public ?Throwable $consumeFailure = null;

    public function publish(string $topic, string|object|array $message, array $options = []): bool
    {
        $this->published[] = ['topic' => $topic, 'message' => $message];

        return true;
    }

    public function consume(string $topic, MessageHandlerInterface $handler, array $options = []): void
    {
        $this->consumedTopic = $topic;
        $this->handler = $handler;
        if ($this->consumeFailure !== null) {
            throw $this->consumeFailure;
        }
    }

    public function getPublisher(): MessagePublisherInterface
    {
        throw new LogicException('not used');
    }

    public function getConsumer(): MessageConsumerInterface
    {
        throw new LogicException('not used');
    }
}
