<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Caches;

use Neos\Api\Endpoint\Caches\Response\CacheListingResponse;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Shared\Response\NotFoundResponse;
use Neos\Api\Shared\Response\UnprocessableContentResponse;
use Neos\Flow\Cache\CacheManager;
use Neos\OpenApi\Attributes\Operation;

/**
 * The caches of Flow and its packages, configured in Caches.yaml
 */
final readonly class Caches
{
    public function __construct(
        private CacheManager $cacheManager,
    ) {
    }

    #[Operation(
        path: '/caches',
        method: 'GET',
        summary: 'List all caches',
        description: 'The caches configured in Caches.yaml, sorted by their ID.',
        operationId: 'listCaches',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::CACHES_READ],
        ],
    )]
    public function list(): CacheListingResponse
    {
        $configurations = $this->cacheManager->getCacheConfigurations();
        // Default is the configuration the others are merged with, not a cache itself
        $default = $configurations['Default'] ?? [];
        unset($configurations['Default']);
        ksort($configurations, SORT_STRING);
        $configurations = array_map(static fn (array $configuration) => $configuration + $default, $configurations);
        return CacheListingResponse::from($configurations);
    }

    #[Operation(
        path: '/caches/flush',
        method: 'POST',
        summary: 'Flush all caches',
        description: 'Removes all entries of all caches but the persistent ones (encryption keys, sessions), as flow:cache:flush without --force does, the compiled configuration included. The next requests rebuild Flow\'s own caches (proxy classes, reflection, configuration), which takes a while.',
        operationId: 'flushCaches',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::CACHES_FLUSH],
        ],
    )]
    public function flushAll(): null
    {
        $this->cacheManager->flushCaches(false);
        return null;
    }

    #[Operation(
        path: '/caches/{cacheId}/flush',
        method: 'POST',
        summary: 'Flush a cache',
        description: 'Removes all entries of the cache, as flow:cache:flushone does. A persistent cache (encryption keys, sessions) is a 422: flushing it would invalidate signed data or log everybody out, flow:cache:flush leaves it alone as well. Flushing one of Flow\'s own caches (Flow_Object_Classes, Flow_Reflection_*, …) makes the next request rebuild it, which takes a while.',
        operationId: 'flushCache',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::CACHES_FLUSH],
        ],
    )]
    public function flush(Schema\CacheId $cacheId): NotFoundResponse|UnprocessableContentResponse|null
    {
        // Default is the configuration the others inherit, not a cache: hasCache() would still say yes
        if ($cacheId->value === 'Default' || !$this->cacheManager->hasCache($cacheId->value)) {
            return NotFoundResponse::because(sprintf('There is no cache with the ID %s', $cacheId->value));
        }
        // isCachePersistent() only knows caches that have been created, getCache() creates it
        $cache = $this->cacheManager->getCache($cacheId->value);
        if ($this->cacheManager->isCachePersistent($cacheId->value)) {
            return UnprocessableContentResponse::because(sprintf('The cache %s is persistent, it isn\'t flushed', $cacheId->value));
        }
        $cache->flush();
        return null;
    }
}
