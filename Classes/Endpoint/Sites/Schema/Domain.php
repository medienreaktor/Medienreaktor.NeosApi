<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Sites\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Neos\Domain\Model;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A domain a site is reachable with
 */
final readonly class Domain implements ProvidesSchema
{
    /**
     * @param string $hostname the host name as Neos stores it, for GET /sites/{siteNodeName}/domains/{hostname}: lowercase, unless written with capitals outside of this API (such a domain matches no request, and the path doesn't take it)
     * @param UriScheme|null $scheme null if the domain works with the scheme of the request, or if Neos stores a scheme that is neither http nor https
     * @param Port|null $port null if the domain works with the port of the request
     * @param bool $isPrimary whether it is the site's explicit primary domain
     * @param string $url the domain as Neos writes it, [scheme://]hostname[:port], e.g. https://www.example.com, or example.com:8080 for a domain without a scheme (it works with the scheme of the request): a URL only if the domain has a scheme
     */
    public function __construct(
        public string $hostname,
        public ?UriScheme $scheme,
        public ?Port $port,
        public bool $active,
        public bool $isPrimary,
        public string $url,
    ) {
    }

    public static function from(Model\Domain $domain): self
    {
        $site = $domain->getSite();
        return new self(
            // as stored: the backend's Sites module and the CLI also take capitals, which must not fail every listing of the site
            $domain->getHostname(),
            // Neos stores a domain without a scheme as null or as an empty string, the
            // backend's Sites module writes the latter. A scheme is case-insensitive
            // (RFC 3986), and one this API doesn't know must not fail every listing of
            // the site; the domain's url still shows it as stored.
            UriScheme::tryFrom(strtolower((string)$domain->getScheme())),
            $domain->getPort() !== null ? Port::fromInteger($domain->getPort()) : null,
            (bool)$domain->getActive(),
            $site->getPrimaryDomain(false) === $domain,
            (string)$domain,
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
