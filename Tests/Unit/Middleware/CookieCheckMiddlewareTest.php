<?php

declare(strict_types=1);

namespace SFC\Staticfilecache\Tests\Unit\Middleware;

use SFC\Staticfilecache\Middleware\CookieCheckMiddleware;
use SFC\Staticfilecache\Service\CookieService;
use SFC\Staticfilecache\Service\DateTimeService;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * CookieCheckMiddlewareTest.
 *
 * @internal
 * @coversNothing
 */
final class CookieCheckMiddlewareTest extends AbstractMiddlewareTest
{
    /**
     * @return array<string, array{bool, bool, bool, bool}>
     */
    public static function cookieDataProvider(): array
    {
        return [
            'no cookie' => [false, false, false, false],
            'cookie without login' => [true, false, false, true],
            'cookie with frontend login' => [true, true, false, false],
            'cookie with backend login' => [true, false, true, false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cookieDataProvider')]
    public function testUnsetCookieWithoutValidSession(bool $hasCookie, bool $frontendLogin, bool $backendLogin, bool $expectUnset): void
    {
        $context = new Context();
        if ($frontendLogin) {
            $context->setAspect('frontend.user', new UserAspect($this->getUser(FrontendUserAuthentication::class)));
        }
        if ($backendLogin) {
            $context->setAspect('backend.user', new UserAspect($this->getUser(BackendUserAuthentication::class)));
        }

        $cookieService = $this->createMock(CookieService::class);
        $cookieService->method('hasCookie')->willReturn($hasCookie);
        $cookieService->expects($expectUnset ? self::once() : self::never())->method('unsetCookie')->willReturnArgument(0);

        $response = new HtmlResponse('content');
        $handler = $this->getHandler($response);
        $request = new ServerRequest('https://example.com/');

        $result = (new CookieCheckMiddleware($context, $cookieService, $this->getEventDispatcher()))->process($request, $handler);

        self::assertSame($response, $result);
        self::assertSame($request, $handler->handledRequest);
    }

    public function testResponseCarriesCookieRemovalWithoutValidSession(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['cookieDomain'] = '';
        $GLOBALS['TYPO3_CONF_VARS']['FE']['cookieDomain'] = '';
        $_COOKIE[CookieService::FE_COOKIE_NAME] = 'typo_user_logged_in';
        $middleware = new CookieCheckMiddleware(new Context(), new CookieService(new DateTimeService()), $this->getEventDispatcher());

        $result = $middleware->process(new ServerRequest('https://example.com/'), $this->getHandler(new HtmlResponse('content')));

        self::assertCount(1, $result->getHeader('Set-Cookie'));
        self::assertStringStartsWith(CookieService::FE_COOKIE_NAME . '=deleted;', $result->getHeaderLine('Set-Cookie'));
        self::assertStringContainsString('Max-Age=0', $result->getHeaderLine('Set-Cookie'));
    }

    /**
     * @param class-string<FrontendUserAuthentication|BackendUserAuthentication> $className
     */
    protected function getUser(string $className): FrontendUserAuthentication|BackendUserAuthentication
    {
        $user = (new \ReflectionClass($className))->newInstanceWithoutConstructor();
        $user->userid_column = 'uid';
        $user->user = ['uid' => 1];

        return $user;
    }
}
