<?php

declare(strict_types=1);

namespace SFC\Staticfilecache\Cache\Listener;

use SFC\Staticfilecache\Event\CacheRuleEventInterface;
use SFC\Staticfilecache\Service\ConfigurationService;

/**
 * Check if the authentication header exists
 */
class NoAuthorizationListener
{
    public function __construct(protected readonly ConfigurationService $configurationService) {}

    public function __invoke(CacheRuleEventInterface $event): void
    {
        if ($this->configurationService->isBool('cacheAuthorizedRequests')) {
            return;
        }

        if ($event->getRequest()->getHeaderLine('Authorization') !== '') {
            $event->addExplanation(__CLASS__, 'Auth request');
            $event->setSkipProcessing(true);
        }
    }
}
