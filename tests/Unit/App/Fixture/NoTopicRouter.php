<?php

declare(strict_types=1);

namespace Tests\Unit\App\Fixture;

/** A router without the TOPIC constant: not what the Builder generates. */
final class NoTopicRouter
{
    public function __invoke(): void
    {
    }
}
