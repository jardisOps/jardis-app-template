<?php

declare(strict_types=1);

namespace Tests\Unit\App\Fixture;

use Closure;
use JardisSupport\Contract\Kernel\DomainResponseInterface;
use JardisSupport\Response\Data\DomainEventEnvelope;

/** Stand-in of the generated `{Domain}EventRouter`: the same shape (TOPIC, invokable on an envelope). */
final class StandInEventRouter
{
    public const TOPIC = 'shop.events';

    /** @var Closure(DomainEventEnvelope): DomainResponseInterface|null */
    public static ?Closure $behaviour = null;

    /** @var list<DomainEventEnvelope> */
    public static array $seen = [];

    public function __invoke(DomainEventEnvelope $envelope): DomainResponseInterface
    {
        self::$seen[] = $envelope;

        return (self::$behaviour ?? throw new \LogicException('no behaviour set'))($envelope);
    }
}
