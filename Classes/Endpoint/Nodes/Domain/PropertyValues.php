<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Domain;

use Neos\ContentRepository\Core\Feature\NodeModification\Dto\PropertyValuesToWrite;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\NodeReferencesForName;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\NodeReferencesToWrite;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\NodeReferenceToWrite;
use Neos\ContentRepository\Core\NodeType\NodeType;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\ReferenceName;
use Neos\Flow\Annotations as Flow;
use Neos\Media\Domain\Model\AssetInterface;
use Neos\Media\Domain\Model\ImageInterface;
use Neos\Media\Domain\Repository\AssetRepository;

/**
 * The counterpart of Nodes\Schema\Node::serializedProperties() and its references: property values in the form the API
 * reads them, converted to what the content repository writes where JSON can't carry it, by the type the node type
 * declares: dates from RFC 3339 strings, assets (also in a list) from {"id": "…"}, integers to floats. Everything else
 * is handed on as it is
 *
 * Whether a property is declared and its value fits the type is the content repository's to check (PropertyCannotBeSet,
 * ReferenceCannotBeSet), except for the internal properties of Neos, which it accepts
 */
#[Flow\Scope('singleton')]
final readonly class PropertyValues
{
    private const array DATE_TYPES = ['DateTime', '\DateTime', 'DateTimeImmutable', '\DateTimeImmutable', 'DateTimeInterface', '\DateTimeInterface'];

    public function __construct(
        private AssetRepository $assetRepository,
    ) {
    }

    /**
     * Null unsets a property
     *
     * @param array<string, mixed> $values
     * @throws InvalidPropertyValue
     */
    public function toWrite(NodeType $nodeType, array $values): PropertyValuesToWrite
    {
        $converted = [];
        foreach ($values as $name => $value) {
            $name = (string)$name;
            // the internal properties of Neos 8 (_hidden, …): Neos still declares _hidden, which the Neos UI turns into
            // the tag disabled, the content repository would store it as a property that hides nothing
            if (str_starts_with($name, '_')) {
                throw new InvalidPropertyValue(sprintf('The property %s is internal to Neos, not one to write: a node is hidden with its tag disabled (tagNode)', $name));
            }
            $converted[$name] = $nodeType->hasProperty($name) ? $this->convert($name, $nodeType->getPropertyType($name), $value) : $value;
        }
        return PropertyValuesToWrite::fromArray($converted);
    }

    /**
     * References by name as Node has them, each name replaced by its list, an empty list removes them:
     * {"relatedPages": [{"nodeAggregateId": "…", "properties": {…}}]}, properties optional and converted by the types
     * the reference declares. Their form is NodeReferencesUpdate::referenceList(), the body's schema checked it
     *
     * @param array<string, list<array{nodeAggregateId: string, properties?: array<string, mixed>}>> $values
     * @throws InvalidPropertyValue
     */
    public function referencesToWrite(NodeType $nodeType, array $values): NodeReferencesToWrite
    {
        $referencesForNames = [];
        foreach ($values as $name => $references) {
            $name = (string)$name;
            /** @var array<string, array{type?: string}> $declaredProperties */
            $declaredProperties = $nodeType->getReferences()[$name]['properties'] ?? [];
            $referencesForNames[] = NodeReferencesForName::fromReferences(
                ReferenceName::fromString($name),
                array_map(fn (array $reference) => $this->reference($declaredProperties, $reference), $references),
            );
        }
        return NodeReferencesToWrite::create(...$referencesForNames);
    }

    /**
     * @param array<string, array{type?: string}> $declaredProperties
     * @param array{nodeAggregateId: string, properties?: array<string, mixed>} $reference
     */
    private function reference(array $declaredProperties, array $reference): NodeReferenceToWrite
    {
        $target = NodeAggregateId::fromString($reference['nodeAggregateId']);
        $converted = [];
        foreach ($reference['properties'] ?? [] as $propertyName => $value) {
            $propertyName = (string)$propertyName;
            $type = $declaredProperties[$propertyName]['type'] ?? null;
            $converted[$propertyName] = $type !== null ? $this->convert($propertyName, $type, $value) : $value;
        }
        return $converted === []
            ? NodeReferenceToWrite::fromTarget($target)
            : NodeReferenceToWrite::fromTargetAndProperties($target, PropertyValuesToWrite::fromArray($converted));
    }

    /**
     * What JSON can't carry, a value that isn't in the form of its type (e.g. a number for a date) is handed on for
     * the content repository to reject
     *
     * @throws InvalidPropertyValue for a date that isn't one or an asset that doesn't exist
     */
    private function convert(string $name, string $type, mixed $value): mixed
    {
        return match (true) {
            ($type === 'float' || $type === 'double') && is_int($value) => (float)$value,
            in_array($type, self::DATE_TYPES, true) && is_string($value) => self::date($value)
                ?? throw new InvalidPropertyValue(sprintf('The value of the property %s is no RFC 3339 date', $name)),
            self::isAssetType($type) && self::isAssetId($value) => $this->asset($name, $value),
            self::isAssetListType($type) && is_array($value) && array_is_list($value) => array_map(
                fn (mixed $item) => self::isAssetId($item) ? $this->asset($name, $item) : $item,
                $value,
            ),
            default => $value,
        };
    }

    /**
     * As the content repository serializes dates (RFC 3339), with or without milliseconds. Impossible dates are null,
     * PHP would roll them over (2026-02-31 becomes 2026-03-03) with only a warning
     */
    private static function date(string $value): ?\DateTimeImmutable
    {
        foreach ([\DATE_RFC3339, \DATE_RFC3339_EXTENDED] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || $errors['warning_count'] === 0)) {
                return $date;
            }
        }
        return null;
    }

    /**
     * The asset {"id": "…"} as Nodes\Schema\Node gives it (its url is ignored). Whether it is of the declared type is
     * the content repository's to check
     *
     * @param array{id: string} $value
     * @throws InvalidPropertyValue if there is no asset with the id
     */
    private function asset(string $name, array $value): AssetInterface
    {
        $asset = $this->assetRepository->findByIdentifier($value['id']);
        if (!$asset instanceof AssetInterface) {
            throw new InvalidPropertyValue(sprintf('There is no asset with the ID %s for the property %s', $value['id'], $name));
        }
        return $asset;
    }

    /**
     * @phpstan-assert-if-true array{id: string} $value
     */
    private static function isAssetId(mixed $value): bool
    {
        return is_array($value) && is_string($value['id'] ?? null);
    }

    /**
     * ImageInterface is no AssetInterface (image variants implement it as well), the assets it declares are
     */
    private static function isAssetType(string $type): bool
    {
        $type = ltrim($type, '\\');
        return is_a($type, AssetInterface::class, true) || is_a($type, ImageInterface::class, true);
    }

    private static function isAssetListType(string $type): bool
    {
        return preg_match('/^array<[^>]+>$/', $type) === 1 && self::isAssetType(substr($type, 6, -1));
    }
}
