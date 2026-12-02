<?php

declare(strict_types=1);

namespace Tests\Unit\App;

use App\BuildHttpApp;
use JardisSupport\Contract\Kernel\DomainKernelInterface;
use JardisSupport\Contract\Kernel\EventScope;
use JardisSupport\Contract\Kernel\ResponseStatus;
use JardisSupport\Response\Data\Response\DomainResponse;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Tests\Unit\App\Fixture\FakeMessaging;
use Tests\Unit\App\Fixture\StandInDomain;
use Tests\Unit\App\Fixture\StandInEvent;

/**
 * The topic of the domain events reaches the application through BuildHttpApp (one place for
 * the front door, `bin/console system` and the worker): a domain whose facade offers `events()`
 * hands the events of a successful door answer to the queue under the topic of its router;
 * without a domain event nothing is handed over and the application starts as before.
 */
final class BuildHttpAppEventTopicTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/buildhttpapp-events-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/src/App', 0777, true);
        mkdir($this->root . '/src/Api/Shop', 0777, true);
        file_put_contents($this->root . '/src/App/bootstrap.php', <<<'PHP'
<?php

return ['kernel' => $GLOBALS['__eventTopicKernel']] + $GLOBALS['__eventTopicDomains'];
PHP);
        file_put_contents($this->root . '/src/Api/Shop/routes.php', <<<'PHP'
<?php

return function (JardisCore\App\Routes $routes, object $domain): void {
    $routes->anonymous()->get('/ping', static fn () => $GLOBALS['__eventTopicAnswer']);
};
PHP);
        $GLOBALS['__eventTopicAnswer'] = new DomainResponse(
            ResponseStatus::Success,
            [],
            [],
            [],
            [],
            [EventScope::Domain->value => ['order' => [new StandInEvent()]]],
        );
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__eventTopicKernel'], $GLOBALS['__eventTopicDomains'], $GLOBALS['__eventTopicAnswer']);
        foreach (['src/App/bootstrap.php', 'src/Api/Shop/routes.php'] as $file) {
            @unlink($this->root . '/' . $file);
        }
        foreach (['src/App', 'src/Api/Shop', 'src/Api', 'src'] as $dir) {
            @rmdir($this->root . '/' . $dir);
        }
        @rmdir($this->root);
    }

    /**
     * @param array<string, object> $domains
     */
    private function build(FakeMessaging $messaging, array $domains): int
    {
        $kernel = $this->createStub(DomainKernelInterface::class);
        $kernel->method('messaging')->willReturn($messaging);
        $GLOBALS['__eventTopicKernel'] = $kernel;
        $GLOBALS['__eventTopicDomains'] = $domains;

        $built = (new BuildHttpApp())($this->root);

        return $built['app']->handle((new Psr17Factory())->createServerRequest('GET', '/ping'))->getStatusCode();
    }

    public function testADomainWithAnEventRouterHandsTheEventsOfASuccessfulAnswerToItsTopic(): void
    {
        $messaging = new FakeMessaging();

        $status = $this->build($messaging, ['shop' => new StandInDomain()]);

        self::assertSame(200, $status);
        self::assertCount(1, $messaging->published);
        self::assertSame('shop.events', $messaging->published[0]['topic']);
    }

    public function testWithoutADomainEventNothingIsHandedOverAndTheApplicationStarts(): void
    {
        $messaging = new FakeMessaging();

        $status = $this->build($messaging, ['shop' => new stdClass()]);

        self::assertSame(200, $status);
        self::assertSame([], $messaging->published);
    }

    public function testTwoDomainsWithAnEventRouterAreAStartupError(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('More than one domain');

        $this->build(new FakeMessaging(), ['shop' => new StandInDomain(), 'billing' => new StandInDomain()]);
    }
}
