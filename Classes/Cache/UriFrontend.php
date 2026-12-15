<?php

declare(strict_types=1);

namespace SFC\Staticfilecache\Cache;

use TYPO3\CMS\Core\Cache\Backend\TaggableBackendInterface;
use TYPO3\CMS\Core\Cache\Backend\TransientBackendInterface;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Cache frontend for StaticFileCache.
 */
class UriFrontend extends VariableFrontend
{
    /**
     * Check if the identifier is a valid URI incl. host and path.
     *
     * Note: The parameter is intentionally untyped to stay compatible with TYPO3 v13
     * (AbstractFrontend::isValidEntryIdentifier($identifier)) and v14 (string $identifier).
     *
     * @param string $identifier
     */
    public function isValidEntryIdentifier($identifier): bool
    {
        if (!\is_string($identifier)) {
            return false;
        }
        try {
            $identifierBuilder = GeneralUtility::makeInstance(IdentifierBuilder::class);

            return $identifierBuilder->isValidEntryIdentifier($identifier);
        } catch (\Exception $exception) {
            return false;
        }
    }

    /**
     * Finds and returns all cache entries which are tagged by the specified tag.
     *
     * @param string $tag The tag to search for
     *
     * @throws \InvalidArgumentException if the tag is not valid
     *
     * @return array An array with the content of all matching entries. An empty array if no entries matched
     *
     * @api
     */
    public function getByTag($tag)
    {
        if (!$this->isValidTag($tag)) {
            throw new \InvalidArgumentException('"' . $tag . '" is not a valid tag for a cache entry.', 1233058312);
        }
        $this->backend instanceof TaggableBackendInterface or throw new \InvalidArgumentException('Backend is not taggable', 12389123);
        $entries = [];
        $identifiers = $this->backend->findIdentifiersByTag($tag);
        foreach ($identifiers as $identifier) {
            $rawResult = $this->backend->get($identifier);
            if (false !== $rawResult) {
                $entries[$identifier] = $this->backend instanceof TransientBackendInterface ? $rawResult : unserialize($rawResult);
            }
        }

        return $entries;
    }
}
