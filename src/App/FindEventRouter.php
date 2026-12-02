<?php

declare(strict_types=1);

namespace App;

use Closure;
use JardisSupport\Contract\Kernel\DomainResponseInterface;
use JardisSupport\Response\Data\DomainEventEnvelope;
use RuntimeException;

/**
 * Finds the event router of the domain in the bootstrap array — the ONE place that
 * knows how the messaging topic of the domain events is derived. The front door
 * (`BuildHttpApp` → `AppConfig::$domainEventTopic`), `bin/console system` and the
 * worker (`bin/console events:consume`) all read the topic from here.
 *
 * A domain facade offers `events()` only when the domain declares a domain event;
 * what it returns is the generated `{Domain}EventRouter`, callable with a
 * {@see DomainEventEnvelope}, carrying the constant `TOPIC`. Delivery only: no
 * mapping of event names, no business logic.
 *
 * Exactly one domain is expected (a project is one domain); a second router would
 * make "the topic" ambiguous — that, or a router without `TOPIC`, is a startup error.
 */
final class FindEventRouter
{
    /**
     * @param array<string, mixed> $bootstrapped the array returned by src/App/bootstrap.php
     * @return array{topic: string, router: Closure(DomainEventEnvelope): DomainResponseInterface}|null
     *         null when no domain declares a domain event
     * @throws RuntimeException when more than one domain has an event router, or a router has no topic
     */
    public function __invoke(array $bootstrapped): ?array
    {
        $found = [];

        foreach ($bootstrapped as $key => $facade) {
            if ($key === 'kernel' || !is_object($facade) || !method_exists($facade, 'events')) {
                continue;
            }

            $router = $facade->events();
            if (!is_object($router) || !is_callable($router)) {
                throw new RuntimeException(sprintf(
                    'events() of "%s" did not return a callable event router.',
                    $key,
                ));
            }

            $topicConstant = $router::class . '::TOPIC';
            $topic = defined($topicConstant) ? constant($topicConstant) : null;
            if (!is_string($topic) || $topic === '') {
                throw new RuntimeException(sprintf(
                    'The event router %s has no non-empty TOPIC constant.',
                    $router::class,
                ));
            }

            $found[] = ['topic' => $topic, 'router' => $router, 'domain' => (string) $key];
        }

        if (count($found) > 1) {
            throw new RuntimeException(sprintf(
                'More than one domain has an event router (%s); a project is one domain, '
                . 'the topic of its domain events must be unambiguous.',
                implode(', ', array_column($found, 'domain')),
            ));
        }

        if ($found === []) {
            return null;
        }

        $router = $found[0]['router'];

        // Only the type of the answer is pinned here; what the router does stays the router's.
        $route = static function (DomainEventEnvelope $envelope) use ($router): DomainResponseInterface {
            $answer = $router($envelope);
            if (!$answer instanceof DomainResponseInterface) {
                throw new RuntimeException(sprintf(
                    '%s did not answer with a DomainResponseInterface.',
                    $router::class,
                ));
            }

            return $answer;
        };

        return ['topic' => $found[0]['topic'], 'router' => $route];
    }
}
