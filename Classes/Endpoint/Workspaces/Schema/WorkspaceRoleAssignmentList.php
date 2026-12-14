<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Workspaces\Schema;

use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Neos\Domain\Model;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A list of workspace role assignments
 *
 * @implements \IteratorAggregate<WorkspaceRoleAssignment>
 */
final readonly class WorkspaceRoleAssignmentList implements ProvidesSchema, \IteratorAggregate
{
    /**
     * @var list<WorkspaceRoleAssignment>
     */
    public array $assignments;

    private function __construct(WorkspaceRoleAssignment ...$assignments)
    {
        $this->assignments = array_values($assignments);
    }

    /**
     * The assignments sorted by subject type, then subject: the repository sorts by its own (uppercase) values, the
     * order is the API's to keep
     *
     * @param iterable<Model\WorkspaceRoleAssignment> $assignments
     */
    public static function from(iterable $assignments): self
    {
        $items = [];
        foreach ($assignments as $assignment) {
            $items[] = WorkspaceRoleAssignment::from($assignment);
        }
        usort($items, static fn (WorkspaceRoleAssignment $a, WorkspaceRoleAssignment $b) => [$a->subject->type->value, $a->subject->id->value] <=> [$b->subject->type->value, $b->subject->id->value]);
        return new self(...$items);
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }

    public function getIterator(): \Traversable
    {
        yield from $this->assignments;
    }
}
