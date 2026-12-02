<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\ContentRepositories\Schema;

use Neos\Api\Infrastructure\I18n\Label;
use Neos\ContentRepository\Core\Dimension;
use Neos\JsonSchema\ProvidesSchema;
use Neos\JsonSchema\Schema;
use Neos\Schematic\Discovery\AutoDiscoveringSchema;

/**
 * A content dimension of a content repository, e.g. the language
 */
final readonly class ContentDimension implements ProvidesSchema
{
    /**
     * @param string $id the dimension's key in the contentDimensions settings, e.g. language
     * @param string|null $label the label of the configuration in the requested language, null if it has none
     * @param string|null $icon the icon of the configuration (ui.icon, else icon) as configured, e.g. "language" or "fas fa-language", null if it has none
     * @param ContentDimensionValueList $values in the order of the configuration, generalizations before their specializations
     */
    public function __construct(
        public string $id,
        public ?string $label,
        public ?string $icon,
        public ContentDimensionValueList $values,
    ) {
    }

    public static function from(Dimension\ContentDimension $dimension): self
    {
        $icon = $dimension->getConfigurationValue('ui.icon') ?? $dimension->getConfigurationValue('icon');
        return new self(
            $dimension->id->value,
            Label::translate($dimension->getConfigurationValue('label')),
            is_string($icon) && $icon !== '' ? $icon : null,
            ContentDimensionValueList::from($dimension),
        );
    }

    public static function schema(): Schema
    {
        static $schema = null;
        return $schema ??= AutoDiscoveringSchema::analyze(self::class);
    }
}
