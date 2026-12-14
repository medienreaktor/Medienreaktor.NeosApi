<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Assets\Domain;

use Neos\Api\Endpoint\AssetCollections\Schema\AssetCollectionId;
use Neos\Api\Endpoint\Assets\Schema\AssetType;
use Neos\Api\Endpoint\AssetTags\Schema\AssetTagId;
use Neos\Api\Shared\Parameter\Sort;
use Neos\Media\Domain\Model;
use Neos\Media\Domain\Model\AssetSource\AssetProxyQueryResultInterface;
use Neos\Media\Domain\Model\AssetSource\AssetProxyRepositoryInterface;
use Neos\Media\Domain\Model\AssetSource\SupportsCollectionsInterface;
use Neos\Media\Domain\Model\AssetSource\SupportsSortingInterface;
use Neos\Media\Domain\Model\AssetSource\SupportsTaggingInterface;

/**
 * The query of listAssets in the asset sources' terms: the filters, search and sort of the request as the filters,
 * finder and orderings of the source's asset proxy repository. The repositories have one finder each (all, search
 * term, tag, untagged), so only one of search, filterByTag and filterByUntagged can be given (combinesFinders())
 *
 * What is wrong with the request it tells as data, the endpoint answers it
 */
final readonly class AssetQuery
{
    /**
     * The sort fields → the properties the asset sources sort by, as the Neos media browser does
     */
    public const array SORT_FIELDS = [
        'name' => 'resource.filename',
        'lastModified' => 'lastModified',
    ];

    private function __construct(
        private ?AssetType $assetType,
        private ?AssetCollectionId $collectionId,
        private ?AssetTagId $tagId,
        private bool $untagged,
        private ?string $search,
        private ?Sort $sort,
    ) {
    }

    public static function create(
        ?AssetType $assetType,
        ?AssetCollectionId $collectionId,
        ?AssetTagId $tagId,
        bool $untagged,
        ?string $search,
        ?Sort $sort,
    ): self {
        return new self($assetType, $collectionId, $tagId, $untagged, $search !== null && trim($search) !== '' ? $search : null, $sort);
    }

    /**
     * Whether more than one of search, filterByTag and filterByUntagged are given
     */
    public function combinesFinders(): bool
    {
        return count(array_filter([$this->search !== null, $this->tagId !== null, $this->untagged])) > 1;
    }

    /**
     * The fields of sort the assets can't be sorted by, see SORT_FIELDS
     *
     * @return list<string>
     */
    public function unsupportedSortFields(): array
    {
        return array_values(array_diff(array_column($this->sort?->fields() ?? [], 'field'), array_keys(self::SORT_FIELDS)));
    }

    /**
     * What the source's repository doesn't support of the query: tags, collections or sorting, null if nothing
     */
    public function unsupportedBy(AssetProxyRepositoryInterface $repository): ?string
    {
        return match (true) {
            ($this->tagId !== null || $this->untagged) && !$repository instanceof SupportsTaggingInterface => 'tags',
            $this->collectionId !== null && !$repository instanceof SupportsCollectionsInterface => 'collections',
            $this->sort !== null && !$repository instanceof SupportsSortingInterface => 'sorting',
            default => null,
        };
    }

    /**
     * The matching assets of the source's repository, with the tag and collection the endpoint looked up. Sets every
     * filter of the repository, which the source keeps with them: the endpoint resets them after reading
     */
    public function find(AssetProxyRepositoryInterface $repository, ?Model\Tag $tag, ?Model\AssetCollection $collection): AssetProxyQueryResultInterface
    {
        $repository->filterByType($this->assetType?->toAssetTypeFilter());
        if ($repository instanceof SupportsCollectionsInterface) {
            $repository->filterByCollection($collection);
        }
        if ($repository instanceof SupportsSortingInterface) {
            $orderings = [];
            foreach ($this->sort?->fields() ?? [] as ['field' => $field, 'descending' => $descending]) {
                $orderings[self::SORT_FIELDS[$field]] = $descending ? SupportsSortingInterface::ORDER_DESCENDING : SupportsSortingInterface::ORDER_ASCENDING;
            }
            $repository->orderBy($orderings ?: [self::SORT_FIELDS['lastModified'] => SupportsSortingInterface::ORDER_DESCENDING]);
        }
        return match (true) {
            $tag !== null => $repository->findByTag($tag),
            $this->untagged => $repository->findUntagged(),
            $this->search !== null => $repository->findBySearchTerm($this->search),
            default => $repository->findAll(),
        };
    }
}
