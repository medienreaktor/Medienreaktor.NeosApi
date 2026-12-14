<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Workspaces\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * What a publish did: how many changes went to the base workspace, and the workspace afterwards
 */
final readonly class PublishingResult implements ProvidesSchema
{
    /**
     * @param int $numberOfPublishedChanges as Neos counts them (Neos' PublishingResult, for documents the nodes with changes in them), 0 if there was nothing to publish
     * @param Workspace $workspace the published workspace as it is now, as getWorkspace returns it
     */
    private function __construct(
        public int $numberOfPublishedChanges,
        public Workspace $workspace,
    ) {
    }

    /**
     * @param int $numberOfPublishedChanges as Neos counts them
     * @param Workspace $workspace the workspace as it is now
     */
    public static function from(int $numberOfPublishedChanges, Workspace $workspace): self
    {
        return new self($numberOfPublishedChanges, $workspace);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
