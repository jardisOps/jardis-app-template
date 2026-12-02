<?php

declare(strict_types=1);

namespace Tests\Unit\App\Fixture;

use DateTimeImmutable;
use JardisSupport\Contract\Kernel\DomainEventInterface;

/** A domain event as a handler's door announces it. */
final readonly class StandInEvent implements DomainEventInterface
{
    public function eventName(): string
    {
        return 'shop.order.shipped';
    }

    public function eventId(): string
    {
        return 'evt-chained';
    }

    public function occurredAt(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-01-15T10:30:00+00:00');
    }

    public function payload(): array
    {
        return ['orderId' => 7];
    }
}
