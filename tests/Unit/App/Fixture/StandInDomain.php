<?php

declare(strict_types=1);

namespace Tests\Unit\App\Fixture;

/** Stand-in of a generated domain facade: `events()` exists only for a domain with a domain event. */
final class StandInDomain
{
    public function __construct(private readonly object $router = new StandInEventRouter())
    {
    }

    public function events(): object
    {
        return $this->router;
    }
}
