<?php

declare(strict_types=1);

namespace SFC\Staticfilecache\Service;

use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\HttpFoundation\Cookie;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Handle cookie related stuff.
 */
class CookieService implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const SESSION_LIFETIME = 0;

    /**
     * The name of the cookie.
     */
    public const FE_COOKIE_NAME = 'staticfilecache';

    public function __construct(private DateTimeService $dateTimeService) {}

    /**
     * Add the cookie to the response.
     *
     * The cookie is a header of the PSR-7 response, because TYPO3 sends the first Set-Cookie header of a
     * response with header(..., replace: true), which drops a cookie set by setcookie() beforehand.
     */
    public function setCookie(ResponseInterface $response, int $lifetime): ResponseInterface
    {
        if ($lifetime !== self::SESSION_LIFETIME) {
            $lifetime += $this->dateTimeService->getCurrentTime();
        }

        return $this->addCookie($response, 'typo_user_logged_in', $lifetime);
    }

    /**
     * Add the removal of the cookie to the response.
     */
    public function unsetCookie(ResponseInterface $response): ResponseInterface
    {
        return $this->addCookie($response, '', $this->dateTimeService->getCurrentTime() - 3600);
    }

    public function hasCookie(): bool
    {
        return isset($_COOKIE[self::FE_COOKIE_NAME]);
    }

    protected function addCookie(ResponseInterface $response, string $value, int $expire): ResponseInterface
    {
        $domain = $this->getCookieDomain();
        $cookie = Cookie::create(
            self::FE_COOKIE_NAME,
            $value,
            $expire,
            '/',
            '' !== $domain ? $domain : null,
            (bool) GeneralUtility::getIndpEnv('TYPO3_SSL'),
            true,
            false,
            Cookie::SAMESITE_LAX,
        );

        return $response->withAddedHeader('Set-Cookie', (string) $cookie);
    }

    /**
     * Gets the domain to be used on setting cookies.
     * The information is taken from the value in $GLOBALS['TYPO3_CONF_VARS']['SYS']['cookieDomain'].
     *
     * @return string The domain to be used on setting cookies or empty value
     *
     * @see AbstractUserAuthentication::getCookieDomain
     */
    protected function getCookieDomain(): string
    {
        $result = '';
        $cookieDomain = $GLOBALS['TYPO3_CONF_VARS']['SYS']['cookieDomain'];
        // If a specific cookie domain is defined; use that domain
        if (!empty($GLOBALS['TYPO3_CONF_VARS']['FE']['cookieDomain'])) {
            $cookieDomain = $GLOBALS['TYPO3_CONF_VARS']['FE']['cookieDomain'];
        }
        if ($cookieDomain) {
            if ('/' === $cookieDomain[0]) {
                $match = [];
                $matchCnt = preg_match($cookieDomain, GeneralUtility::getIndpEnv('TYPO3_HOST_ONLY'), $match);
                if (false === $matchCnt) {
                    $message = 'The regular expression for the cookie domain (' . $cookieDomain . ') contains errors.';
                    $message .= 'The session is not shared across sub-domains.';
                    $this->logger->warning($message);
                } elseif ($matchCnt) {
                    $result = trim((string) $match[0]);
                }
            } else {
                $result = trim((string) $cookieDomain);
            }
        }

        return $result;
    }
}
