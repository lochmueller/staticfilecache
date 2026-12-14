<?php

declare(strict_types=1);

namespace SFC\Staticfilecache\Generator;

use SFC\Staticfilecache\Event\GeneratorContentManipulationEvent;
use SFC\Staticfilecache\Event\GeneratorCreate;
use SFC\Staticfilecache\Event\GeneratorRemove;
use SFC\Staticfilecache\Service\ConfigurationService;
use SFC\Staticfilecache\Service\DateTimeService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class PhpGenerator extends HtaccessGenerator
{
    public function generate(GeneratorCreate $generatorCreateEvent): void
    {
        if (!$this->getConfigurationService()->get('enableGeneratorPhp')) {
            return;
        }

        $configuration = GeneralUtility::makeInstance(ConfigurationService::class);
        $accessTimeout = (int) $configuration->get('htaccessTimeout');
        $lifetime = $accessTimeout ?: $generatorCreateEvent->getLifetime();

        $headers = $configuration->getValidHeaders($generatorCreateEvent->getResponse()->getHeaders(), 'validHtaccessHeaders');
        if ($configuration->isBool('debugHeaders')) {
            $headers['X-SFC-State'] = 'StaticFileCache - via PhpGenerator';
        }
        // Security: every dynamic value is passed as PHP string literal (var_export) to the template,
        // so request data, header values and page content can never break out of the PHP context.
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = var_export($name . ':' . $value, true);
        }

        /** @var GeneratorContentManipulationEvent  $contentManipulationEvent */
        $contentManipulationEvent = $this->eventDispatcher->dispatch(new GeneratorContentManipulationEvent((string) $generatorCreateEvent->getResponse()->getBody()));

        $variables = [
            'expires' => (new DateTimeService())->getCurrentTime() + $lifetime,
            'sendCacheControlHeaderRedirectAfterCacheTimeout' => $configuration->isBool('sendCacheControlHeaderRedirectAfterCacheTimeout'),
            'headers' => $headerLines,
            'requestUri' => var_export($this->getRequestUri(), true),
            'body' => var_export((string) $contentManipulationEvent->getContent(), true),
        ];

        $this->renderTemplateToFile($this->getTemplateName(), $variables, $generatorCreateEvent->getFileName() . '.php');
    }

    public function remove(GeneratorRemove $generatorRemoveEvent): void
    {
        if (!$this->getConfigurationService()->get('enableGeneratorPhp')) {
            return;
        }
        $this->removeFile($generatorRemoveEvent->getFileName() . '.php');
    }

    /**
     * Get the request URI without fragment (TYPO3 ignores the fragment, so it is not part of the cache entry).
     */
    protected function getRequestUri(): string
    {
        $requestUri = (string) GeneralUtility::getIndpEnv('REQUEST_URI');
        $fragmentPosition = strpos($requestUri, '#');

        return false === $fragmentPosition ? $requestUri : substr($requestUri, 0, $fragmentPosition);
    }

    /**
     * Get the template name.
     */
    protected function getTemplateName(): string
    {
        $configuration = GeneralUtility::makeInstance(ConfigurationService::class);
        $templateName = trim((string) $configuration->get('phpTemplateName'));
        if ('' === $templateName) {
            return 'EXT:staticfilecache/Resources/Private/Templates/Php.html';
        }

        return $templateName;
    }
}
