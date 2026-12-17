<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Nodes\Utility;

use Neos\Api\Endpoint\Nodes\Exception\InvalidPropertyValueException;
use Neos\ContentRepository\Core\Feature\NodeModification\Dto\PropertyValuesToWrite;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\NodeReferencesForName;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\NodeReferencesToWrite;
use Neos\ContentRepository\Core\Feature\NodeReferencing\Dto\NodeReferenceToWrite;
use Neos\ContentRepository\Core\NodeType\NodeType;
use Neos\ContentRepository\Core\Projection\ContentGraph\PropertyCollection;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\ReferenceName;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\ResourceManagement\ResourceManager;
use Neos\Media\Domain\Model\AssetInterface;
use Neos\Media\Domain\Model\ImageInterface;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Utility\ObjectAccess;

/**
 * Node property values between the content repository and the API, in both directions, so the form is defined once
 *
 * Read (toRead(), serializedToRead()): the values in their serialized form, as the content repository stores them,
 * so they are JSON-safe (e.g. a date as ISO 8601 string). Assets, also in a list, are {"id": "…", "url": "…"} instead,
 * null if the asset is gone.
 *
 * Write (toWrite(), referencesToWrite()): the values in that form, converted to what the content repository writes
 * where JSON can't carry it, by the type the node type declares: dates from RFC 3339 strings, assets (also in a list)
 * from {"id": "…"}, integers to floats. Everything else is handed on as it is. Whether a property is declared and its
 * value fits the type is the content repository's to check (PropertyCannotBeSet, ReferenceCannotBeSet), except for
 * the internal properties of Neos, which it accepts.
 *
 * Static: the services it needs are passed in
 */
final class NodePropertyValueConverter
{
    private const array DATE_TYPES = ['DateTime', '\DateTime', 'DateTimeImmutable', '\DateTimeImmutable', 'DateTimeInterface', '\DateTimeInterface'];

    private function __construct()
    {
    }

    /**
     * The properties of a node or reference as the API reads them
     *
     * @return array<string, mixed>
     */
    public static function toRead(PropertyCollection $properties, ResourceManager $resourceManager): array
    {
        $values = [];
        foreach ($properties->serialized()->getPlainValues() as $name => $value) {
            $deserialized = is_array($value) ? $properties[$name] : null;
            $values[$name] = match (true) {
                // only arrays can be serialized assets, the others need no deserializing
                !is_array($value) => $value,
                $deserialized instanceof AssetInterface => self::readAsset($deserialized, $resourceManager),
                is_array($deserialized) && $deserialized !== [] && array_is_list($deserialized) && array_filter($deserialized, static fn (mixed $item) => !$item instanceof AssetInterface) === [] => array_map(static fn (AssetInterface $asset) => self::readAsset($asset, $resourceManager), $deserialized),
                // a single asset that is gone deserializes to null
                $deserialized === null && self::isSerializedAsset($value) => null,
                default => $value,
            };
        }
        return $values;
    }

    /**
     * A plain property value as the content repository stores it, e.g. in an event's payload, as toRead() gives it:
     * assets, also in a list, by their identifier as {"id": "…", "url": "…"}, null if the asset is gone (left out of a
     * list)
     */
    public static function serializedToRead(mixed $value, ResourceManager $resourceManager, PersistenceManagerInterface $persistenceManager): mixed
    {
        if (!is_array($value) || $value === []) {
            return $value;
        }
        if (self::isSerializedAsset($value)) {
            return self::readSerializedAsset($value, $resourceManager, $persistenceManager);
        }
        if (array_is_list($value) && array_filter($value, static fn (mixed $item) => !self::isSerializedAsset($item)) === []) {
            return array_values(array_filter(array_map(static fn (array $item) => self::readSerializedAsset($item, $resourceManager, $persistenceManager), $value)));
        }
        return $value;
    }

    /**
     * Null unsets a property
     *
     * @param array<string, mixed> $values
     * @throws InvalidPropertyValueException
     */
    public static function toWrite(NodeType $nodeType, array $values, AssetRepository $assetRepository): PropertyValuesToWrite
    {
        $converted = [];
        foreach ($values as $name => $value) {
            $name = (string)$name;
            // the internal properties of Neos 8 (_hidden, …): Neos still declares _hidden, which the Neos UI turns into
            // the tag disabled, the content repository would store it as a property that hides nothing
            if (str_starts_with($name, '_')) {
                throw new InvalidPropertyValueException(sprintf('The property %s is internal to Neos, not one to write: a node is hidden with its tag disabled (tagNode)', $name));
            }
            $converted[$name] = $nodeType->hasProperty($name) ? self::convert($name, $nodeType->getPropertyType($name), $value, $assetRepository) : $value;
        }
        return PropertyValuesToWrite::fromArray($converted);
    }

    /**
     * References by name as Node has them, each name replaced by its list, an empty list removes them:
     * {"relatedPages": [{"nodeAggregateId": "…", "properties": {…}}]}, properties optional and converted by the types
     * the reference declares. Their form is NodeReferencesUpdate::referenceList(), the body's schema checked it
     *
     * @param array<string, list<array{nodeAggregateId: string, properties?: array<string, mixed>}>> $values
     * @throws InvalidPropertyValueException
     */
    public static function referencesToWrite(NodeType $nodeType, array $values, AssetRepository $assetRepository): NodeReferencesToWrite
    {
        $referencesForNames = [];
        foreach ($values as $name => $references) {
            $name = (string)$name;
            /** @var array<string, array{type?: string}> $declaredProperties */
            $declaredProperties = $nodeType->getReferences()[$name]['properties'] ?? [];
            $referencesForNames[] = NodeReferencesForName::fromReferences(
                ReferenceName::fromString($name),
                array_map(static fn (array $reference) => self::reference($declaredProperties, $reference, $assetRepository), $references),
            );
        }
        return NodeReferencesToWrite::create(...$referencesForNames);
    }

    /**
     * @param array<string, array{type?: string}> $declaredProperties
     * @param array{nodeAggregateId: string, properties?: array<string, mixed>} $reference
     */
    private static function reference(array $declaredProperties, array $reference, AssetRepository $assetRepository): NodeReferenceToWrite
    {
        $target = NodeAggregateId::fromString($reference['nodeAggregateId']);
        $converted = [];
        foreach ($reference['properties'] ?? [] as $propertyName => $value) {
            $propertyName = (string)$propertyName;
            $type = $declaredProperties[$propertyName]['type'] ?? null;
            $converted[$propertyName] = $type !== null ? self::convert($propertyName, $type, $value, $assetRepository) : $value;
        }
        return $converted === []
            ? NodeReferenceToWrite::fromTarget($target)
            : NodeReferenceToWrite::fromTargetAndProperties($target, PropertyValuesToWrite::fromArray($converted));
    }

    /**
     * What JSON can't carry, a value that isn't in the form of its type (e.g. a number for a date) is handed on for
     * the content repository to reject
     *
     * @throws InvalidPropertyValueException for a date that isn't one or an asset that doesn't exist
     */
    private static function convert(string $name, string $type, mixed $value, AssetRepository $assetRepository): mixed
    {
        return match (true) {
            ($type === 'float' || $type === 'double') && is_int($value) => (float)$value,
            in_array($type, self::DATE_TYPES, true) && is_string($value) => self::date($value)
                ?? throw new InvalidPropertyValueException(sprintf('The value of the property %s is no RFC 3339 date', $name)),
            self::isAssetType($type) && self::isAssetId($value) => self::asset($name, $value, $assetRepository),
            self::isAssetListType($type) && is_array($value) && array_is_list($value) => array_map(
                static fn (mixed $item) => self::isAssetId($item) ? self::asset($name, $item, $assetRepository) : $item,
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
     * @throws InvalidPropertyValueException if there is no asset with the id
     */
    private static function asset(string $name, array $value, AssetRepository $assetRepository): AssetInterface
    {
        $asset = $assetRepository->findByIdentifier($value['id']);
        if (!$asset instanceof AssetInterface) {
            throw new InvalidPropertyValueException(sprintf('There is no asset with the ID %s for the property %s', $value['id'], $name));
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

    /**
     * Whether the value is an asset as the content repository's property converter serializes persisted objects
     */
    private static function isSerializedAsset(mixed $value): bool
    {
        return is_array($value)
            && is_string($value['__flow_object_type'] ?? null)
            && is_string($value['__identifier'] ?? null)
            && is_a($value['__flow_object_type'], AssetInterface::class, true);
    }

    /**
     * @param array<mixed> $serialized
     * @return array{id: string, url: string|null}|null
     */
    private static function readSerializedAsset(array $serialized, ResourceManager $resourceManager, PersistenceManagerInterface $persistenceManager): ?array
    {
        $type = $serialized['__flow_object_type'];
        if (!is_string($type) || !class_exists($type) || !is_string($serialized['__identifier'] ?? null)) {
            return null;
        }
        $asset = $persistenceManager->getObjectByIdentifier($serialized['__identifier'], $type);
        return $asset instanceof AssetInterface ? self::readAsset($asset, $resourceManager) : null;
    }

    /**
     * @return array{id: string, url: string|null}
     */
    private static function readAsset(AssetInterface $asset, ResourceManager $resourceManager): array
    {
        $url = $resourceManager->getPublicPersistentResourceUri($asset->getResource());
        $id = ObjectAccess::getProperty($asset, 'Persistence_Object_Identifier', true);
        return [
            'id' => is_string($id) ? $id : '',
            'url' => is_string($url) ? $url : null,
        ];
    }
}
