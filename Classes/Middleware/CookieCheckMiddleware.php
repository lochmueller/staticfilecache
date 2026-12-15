<?php

declare(strict_types=1);

namespace SFC\Staticfilecache\Middleware;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SFC\Staticfilecache\Service\CookieService;
use TYPO3\CMS\Core\Context\Context;

class CookieCheckMiddleware implements MiddlewareInterface
{
    public function __construct(
        protected Context $context,
        protected CookieService $cookieService,
        protected EventDispatcherInterface $eventDispatcher
    ) {}

    /**
     * Check for the sfc cookie and remove it when there is no valid user session.
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $removeCookie = $this->cookieService->hasCookie() && !$this->context->getAspect('frontend.user')->isLoggedIn() && !$this->context->getAspect('backend.user')->isLoggedIn();

        $response = $handler->handle($request);
        if ($removeCookie) {
            // Remove staticfilecache cookie when no backend or frontend user is logged in
            $response = $this->cookieService->unsetCookie($response);
        }

        return $response;
    }
}
