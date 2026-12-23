<?php

declare(strict_types=1);

namespace SFC\Staticfilecache\Tests\Unit\Cache\Listener;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use SFC\Staticfilecache\Cache\Listener\NoAuthorizationListener;
use SFC\Staticfilecache\Event\CacheRuleEvent;
use SFC\Staticfilecache\Service\ConfigurationService;
use TYPO3\CMS\Core\Http\ServerRequest;

class NoAuthorizationListenerTest extends AbstractListenerTest
{
    public function testNoExplanation(): void
    {
        $listener = new NoAuthorizationListener($this->createConfigurationService(false));

        $event = $this->emptyCacheRuleEvent();
        $listener($event);

        self::assertEquals([], $event->getExplanation());
        self::assertEquals(false, $event->isSkipProcessing());
    }


    public function testAddExplanation(): void
    {
        $listener = new NoAuthorizationListener($this->createConfigurationService(false));

        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getHeaderLine')->willReturn('Content');

        $event = new CacheRuleEvent(
            $request,
            [],
            false,
            $this->createStub(ResponseInterface::class),
        );
        $listener($event);

        self::assertNotEquals([], $event->getExplanation());
        self::assertEquals(true, $event->isSkipProcessing());
    }

    public function testNoExplanationWithCacheAuthorizedRequests(): void
    {
        $listener = new NoAuthorizationListener($this->createConfigurationService(true));

        $event = $this->cacheRuleEvent(new ServerRequest(headers: ['Authorization' => 'Basic dXNlcjpwYXNz']));
        $listener($event);

        self::assertEquals([], $event->getExplanation());
        self::assertEquals(false, $event->isSkipProcessing());
    }

    protected function createConfigurationService(bool $cacheAuthorizedRequests): ConfigurationService
    {
        $configurationService = $this->createStub(ConfigurationService::class);
        $configurationService->method('isBool')->willReturnMap([
            ['cacheAuthorizedRequests', $cacheAuthorizedRequests],
        ]);

        return $configurationService;
    }
}
