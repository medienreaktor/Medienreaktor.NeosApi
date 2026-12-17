<?php

declare(strict_types=1);

namespace Neos\Api\Infrastructure\ContentRepository;

use Behat\Transliterator\Transliterator;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\NodeType\NodeType;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentSubgraphInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindChildNodesFilter;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\I18n\Exception\InvalidLocaleIdentifierException;
use Neos\Flow\I18n\Locale;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Service\TransliterationService;

/**
 * The uriPathSegment of a document, as the Neos backend gives it one: a text, usually its title, transliterated in the
 * language of its dimension space point. A new document without a title (or one with nothing to transliterate, like
 * "!!!") gets <node type suffix>-<random number> like blog-022
 *
 * Two documents below one parent with the same uriPathSegment have the same URI path, and Neos routes it to one of
 * them only, the other can't be reached (Neos doesn't check it, packages like Sandstorm.NodeTypes.Folder reject the
 * command). So a generated one is made free among the siblings (free()), with -1, -2, … as Neos' NodeDuplicationService
 * does for a copy, and a given one that a sibling has is found (takenBy()). Case doesn't matter, as in URI paths
 *
 * Neos UI's UriPathSegmentNodeCreationHandlerFactory does it there on creation, its "sync" button with
 * NodeUriPathSegmentGenerator, which takes the language of the node's origin instead of the requested point
 */
#[Flow\Scope('singleton')]
final readonly class UriPathSegments
{
    public function __construct(
        private TransliterationService $transliterationService,
    ) {
    }

    /**
     * Whether nodes of the node type have a uriPathSegment: documents with the property
     */
    public static function appliesTo(NodeType $nodeType): bool
    {
        return $nodeType->isOfType(NodeTypeNameFactory::NAME_DOCUMENT) && $nodeType->hasProperty('uriPathSegment');
    }

    public function forNewDocument(NodeTypeName $nodeTypeName, ?string $title, DimensionSpacePoint $dimensionSpacePoint): string
    {
        $fromTitle = $title !== null ? $this->fromText($title, $dimensionSpacePoint) : '';
        if ($fromTitle !== '') {
            return $fromTitle;
        }
        $nodeTypeSuffix = explode(':', $nodeTypeName->value)[1] ?? '';
        return Transliterator::urlize(sprintf('%s-%03d', $nodeTypeSuffix, random_int(0, 999)));
    }

    public function fromText(string $text, DimensionSpacePoint $dimensionSpacePoint): string
    {
        return Transliterator::urlize($this->transliterationService->transliterate($text, $this->language($dimensionSpacePoint)));
    }

    /**
     * The uriPathSegment, else the first of uriPathSegment-1, -2, … that none of the other child nodes of the parent has
     *
     * @param NodeAggregateId|null $nodeAggregateId the document itself, which doesn't count, null for a new one
     */
    public function free(string $uriPathSegment, ContentSubgraphInterface $subgraph, NodeAggregateId $parentNodeAggregateId, ?NodeAggregateId $nodeAggregateId): string
    {
        $taken = [];
        foreach ($this->siblings($subgraph, $parentNodeAggregateId, $nodeAggregateId) as $segment => $sibling) {
            $taken[$segment] = true;
        }
        $free = $uriPathSegment;
        for ($suffix = 1; isset($taken[mb_strtolower($free)]); $suffix++) {
            $free = $uriPathSegment . '-' . $suffix;
        }
        return $free;
    }

    /**
     * The other child node of the parent that has the uriPathSegment already, null if none has
     *
     * @param NodeAggregateId|null $nodeAggregateId the document itself, which doesn't count, null for a new one
     */
    public function takenBy(string $uriPathSegment, ContentSubgraphInterface $subgraph, NodeAggregateId $parentNodeAggregateId, ?NodeAggregateId $nodeAggregateId): ?Node
    {
        foreach ($this->siblings($subgraph, $parentNodeAggregateId, $nodeAggregateId) as $segment => $sibling) {
            if ($segment === mb_strtolower($uriPathSegment)) {
                return $sibling;
            }
        }
        return null;
    }

    /**
     * The other child nodes of the parent with a uriPathSegment, by it in lowercase
     *
     * @return \Generator<string, Node>
     */
    private function siblings(ContentSubgraphInterface $subgraph, NodeAggregateId $parentNodeAggregateId, ?NodeAggregateId $nodeAggregateId): \Generator
    {
        foreach ($subgraph->findChildNodes($parentNodeAggregateId, FindChildNodesFilter::create()) as $sibling) {
            $segment = $sibling->getProperty('uriPathSegment');
            if (is_string($segment) && $segment !== '' && ($nodeAggregateId === null || !$sibling->aggregateId->equals($nodeAggregateId))) {
                yield mb_strtolower($segment) => $sibling;
            }
        }
    }

    private function language(DimensionSpacePoint $dimensionSpacePoint): ?string
    {
        $languageDimensionValue = $dimensionSpacePoint->coordinates['language'] ?? null;
        if ($languageDimensionValue === null) {
            return null;
        }
        try {
            return (new Locale($languageDimensionValue))->getLanguage();
        } catch (InvalidLocaleIdentifierException) {
            return null;
        }
    }
}
