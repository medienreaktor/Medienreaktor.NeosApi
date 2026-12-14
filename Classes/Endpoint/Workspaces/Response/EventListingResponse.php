<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Workspaces\Response;

use Neos\Api\Endpoint\Workspaces\Schema\Event;
use Neos\Api\Endpoint\Workspaces\Schema\EventList;
use Neos\Api\Endpoint\Workspaces\Schema\EventListingMeta;
use Neos\Api\Shared\Response\SuccessfulTrait;
use Neos\Api\Shared\Schema\CursorListingLinks;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\OpenApi\Response\ApiResponse;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A page of events, as JSON:API's top level: the events in data, their content stream in meta, the next page in links
 */
final readonly class EventListingResponse implements ApiResponse, ProvidesSchema
{
    use SuccessfulTrait;

    private function __construct(
        public EventList $data,
        public EventListingMeta $meta,
        public CursorListingLinks $links,
    ) {
    }

    /**
     * @param iterable<Event> $events the events of this page
     */
    public static function from(iterable $events, EventListingMeta $meta, CursorListingLinks $links): self
    {
        return new self(EventList::from($events), $meta, $links);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
