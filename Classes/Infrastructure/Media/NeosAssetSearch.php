<?php

declare(strict_types=1);

namespace Neos\Api\Infrastructure\Media;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Configuration\Exception\InvalidConfigurationException;
use Neos\Flow\ObjectManagement\ObjectManagerInterface;
use Neos\Flow\Persistence\Doctrine\Query;
use Neos\Flow\Persistence\Repository;
use Neos\Flow\Reflection\ReflectionService;
use Neos\Media\Domain\Model\AssetCollection;
use Neos\Media\Domain\Model\AssetSource\AssetProxyQueryResultInterface;
use Neos\Media\Domain\Model\AssetSource\AssetTypeFilter;
use Neos\Media\Domain\Model\AssetSource\Neos\NeosAssetProxyQueryResult;
use Neos\Media\Domain\Model\AssetSource\Neos\NeosAssetSource;
use Neos\Media\Domain\Model\AssetVariantInterface;
use Neos\Media\Domain\Repository\AssetCollectionRepository;
use Neos\Media\Domain\Repository\AssetRepository;
use Neos\Media\Domain\Repository\AudioRepository;
use Neos\Media\Domain\Repository\DocumentRepository;
use Neos\Media\Domain\Repository\ImageRepository;
use Neos\Media\Domain\Repository\TagRepository;
use Neos\Media\Domain\Repository\VideoRepository;

/**
 * The search of listAssets in the Neos asset source: the term, case-insensitive, in the fields the setting
 * Neos.Api.assets.searchFields switches on - the asset's title, caption and filename, the labels of its tags and the
 * titles of the collections it's in. NeosAssetProxyRepository::findBySearchTerm() searches only the first three and
 * is final.
 *
 * The tags and collections that match are looked up first and the assets matched against them with MEMBER OF: no
 * join per asset, so an asset with several matching tags is listed and counted once, and the media library's tags
 * and collections are few compared to its assets. Otherwise the query is the one of NeosAssetProxyRepository: the
 * repository of the asset type, only the source's own assets, no variants, the collection filter and the orderings
 */
#[Flow\Scope('singleton')]
final readonly class NeosAssetSearch
{
    /**
     * The fields of the setting, each true or false
     */
    public const array FIELDS = ['title', 'caption', 'filename', 'tags', 'collections'];

    /**
     * The asset type filters → the repositories, as NeosAssetProxyRepository has them
     */
    private const array REPOSITORIES = [
        'All' => AssetRepository::class,
        'Image' => ImageRepository::class,
        'Document' => DocumentRepository::class,
        'Video' => VideoRepository::class,
        'Audio' => AudioRepository::class,
    ];

    /**
     * The fields the setting switches on
     *
     * @var non-empty-list<string>
     */
    private array $fields;

    /**
     * @param array<mixed> $searchFields field → true or false
     * @throws InvalidConfigurationException if the setting switches on no field or names an unknown one
     */
    public function __construct(
        private ObjectManagerInterface $objectManager,
        private ReflectionService $reflectionService,
        private TagRepository $tagRepository,
        private AssetCollectionRepository $assetCollectionRepository,
        #[Flow\InjectConfiguration(path: 'assets.searchFields')]
        array $searchFields,
    ) {
        $unknown = array_diff(array_map('strval', array_keys($searchFields)), self::FIELDS);
        if ($unknown !== []) {
            throw new InvalidConfigurationException(sprintf('Neos.Api.assets.searchFields knows only %s, not %s', implode(', ', self::FIELDS), implode(', ', $unknown)), 1765900801);
        }
        $fields = array_values(array_filter(self::FIELDS, static fn (string $field) => ($searchFields[$field] ?? false) === true));
        if ($fields === []) {
            throw new InvalidConfigurationException('Neos.Api.assets.searchFields switches on no field, so a search would never find anything', 1765900802);
        }
        $this->fields = $fields;
    }

    /**
     * The assets that match the term, of the type and in the collection if given, ordered by the orderings
     *
     * @param array<string, 'ASC'|'DESC'> $orderings property → SupportsSortingInterface::ORDER_*, [] for the repository's
     */
    public function find(
        NeosAssetSource $assetSource,
        string $term,
        ?AssetTypeFilter $assetType,
        ?AssetCollection $collection,
        array $orderings,
    ): AssetProxyQueryResultInterface {
        $fields = $this->fields;
        $pattern = '%' . $term . '%';

        $query = $this->objectManager->get(self::REPOSITORIES[(string)$assetType ?: 'All'])->createQuery();

        $matches = [];
        if (in_array('title', $fields, true)) {
            $matches[] = $query->like('title', $pattern, false);
        }
        if (in_array('caption', $fields, true)) {
            $matches[] = $query->like('caption', $pattern, false);
        }
        if (in_array('filename', $fields, true)) {
            $matches[] = $query->like('resource.filename', $pattern, false);
        }
        if (in_array('tags', $fields, true)) {
            foreach (self::matching($this->tagRepository, 'label', $pattern) as $tag) {
                $matches[] = $query->contains('tags', $tag);
            }
        }
        if (in_array('collections', $fields, true)) {
            foreach (self::matching($this->assetCollectionRepository, 'title', $pattern) as $matchingCollection) {
                $matches[] = $query->contains('assetCollections', $matchingCollection);
            }
        }

        $constraints = [
            // no field matched anything to compare with (only tags or collections switched on, none matches): a
            // condition no asset of the source meets
            $matches !== [] ? $query->logicalOr($matches) : $query->equals('assetSourceIdentifier', ''),
            $query->equals('assetSourceIdentifier', 'neos'),
        ];
        if ($collection !== null) {
            $constraints[] = $query->contains('assetCollections', $collection);
        }
        $query->matching($query->logicalAnd($constraints));
        assert($query instanceof Query);
        foreach ($this->variantClassNames() as $variantClassName) {
            $query->getQueryBuilder()->andWhere('e NOT INSTANCE OF ' . $variantClassName);
        }
        if ($orderings !== []) {
            $query->setOrderings($orderings);
        }

        return new NeosAssetProxyQueryResult($query->execute(), $assetSource);
    }

    /**
     * The entities of the repository whose property is like the pattern, case-insensitive - as the account may see
     * them (Neos' media privileges are Doctrine filters)
     *
     * @param Repository<object> $repository
     * @return list<object>
     */
    private static function matching(Repository $repository, string $property, string $pattern): array
    {
        $query = $repository->createQuery();
        /** @var list<object> $entities */
        $entities = $query->matching($query->like($property, $pattern, false))->execute()->toArray();
        return $entities;
    }

    /**
     * The entity classes of asset variants, which aren't listed (they belong to their asset), as AssetRepository
     * leaves them out
     *
     * @return list<class-string>
     */
    private function variantClassNames(): array
    {
        return array_values(array_filter(
            $this->reflectionService->getAllImplementationClassNamesForInterface(AssetVariantInterface::class),
            fn (string $className) => $this->reflectionService->isClassAnnotatedWith($className, Flow\Entity::class),
        ));
    }
}
