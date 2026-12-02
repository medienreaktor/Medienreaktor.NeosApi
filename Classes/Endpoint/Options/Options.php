<?php

declare(strict_types=1);

namespace Neos\Api\Endpoint\Options;

use Neos\Api\Infrastructure\I18n\LabelTranslator;
use Neos\Api\Security\AccountPrivileges;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Security\ApiCaller;
use Neos\Api\Security\ApiScopes;
use Neos\Api\Shared\Schema\AcceptLanguage;
use Neos\Api\Shared\Schema\PackageKey;
use Neos\ContentRepository\Core\NodeType\NodeType;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Package\PackageManager;
use Neos\Flow\Security\Policy\Role;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\OpenApi\Attributes\AuthContext;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\Parameter;

/**
 * What resources can be created or changed with: the choices a form needs, one path per resource
 *
 * Each one needs the scope of the create or change it is for (sites.create, users.create, me.update), not one of its
 * own. Their schemas are in Schema/, the ones of a list's values (a role identifier, a node type name) are the
 * resources' own
 */
final readonly class Options
{
    private ContentRepositoryId $contentRepositoryForNewSites;

    /**
     * @var array<string, string> the interface languages of Neos, locale identifier => label
     */
    private array $availableLanguages;

    private string $defaultLanguage;

    /**
     * Flow refuses configuration injection on private properties, so the settings are no promoted properties
     *
     * @param array<string, string> $availableLanguages
     */
    public function __construct(
        private PackageManager $packageManager,
        private ContentRepositoryRegistry $contentRepositoryRegistry,
        private LabelTranslator $labelTranslator,
        private AccountPrivileges $accountPrivileges,
        #[Flow\InjectConfiguration(path: 'sitePresets.default.contentRepository', package: 'Neos.Neos')]
        string $defaultContentRepository,
        #[Flow\InjectConfiguration(path: 'userInterface.availableLanguages', package: 'Neos.Neos')]
        array $availableLanguages,
        #[Flow\InjectConfiguration(path: 'userInterface.defaultLanguage', package: 'Neos.Neos')]
        string $defaultLanguage,
    ) {
        $this->availableLanguages = $availableLanguages;
        $this->defaultLanguage = $defaultLanguage;
        // the one the Neos sites module offers the node types of, sites without settings of their own use it as well
        $this->contentRepositoryForNewSites = ContentRepositoryId::fromString($defaultContentRepository);
    }

    #[Operation(
        path: '/options/sites',
        method: 'GET',
        summary: 'Get the site creation options',
        description: 'The site packages and site node types a site can be created with (POST /sites). The labels are translated to the Accept-Language.',
        operationId: 'getSiteCreationOptions',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::SITES_CREATE],
        ],
    )]
    public function sites(
        #[Parameter(in: 'header', name: 'Accept-Language')] ?AcceptLanguage $acceptLanguage = null,
    ): Schema\SiteCreationOptions {
        $nodeTypeManager = $this->contentRepositoryRegistry->get($this->contentRepositoryForNewSites)->getNodeTypeManager();
        $labels = $this->labelTranslator->forAcceptLanguage($acceptLanguage);
        return new Schema\SiteCreationOptions(
            new Schema\PackageKeyList(...array_map(
                PackageKey::fromString(...),
                array_keys($this->packageManager->getFilteredPackages('available', 'neos-site')),
            )),
            new Schema\SiteNodeTypeList(...array_map(
                static fn (NodeType $nodeType) => Schema\SiteNodeType::from($nodeType, $labels),
                array_values($nodeTypeManager->getSubNodeTypes(NodeTypeNameFactory::forSite(), false)),
            )),
        );
    }

    #[Operation(
        path: '/options/users',
        method: 'GET',
        summary: 'Get the user options',
        description: 'The roles you can give a user when you create or change it (POST /users, PATCH /users/{userId}), ordered by label: for administrators all roles that aren\'t abstract, for others the ones they have themselves, as in Neos\' user module.',
        operationId: 'getUserOptions',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::USERS_CREATE],
        ],
    )]
    public function users(#[AuthContext] ApiCaller $caller): Schema\UserOptions
    {
        $roles = array_values($this->accountPrivileges->assignableRoles($caller->account));
        usort($roles, static fn (Role $a, Role $b) => strcasecmp($a->getLabel(), $b->getLabel()) ?: strcmp($a->getIdentifier(), $b->getIdentifier()));
        return new Schema\UserOptions(new Schema\AccountRoleList(...array_map(Schema\AccountRole::from(...), $roles)));
    }

    #[Operation(
        path: '/options/profile',
        method: 'GET',
        summary: 'Get the profile options',
        description: 'The interface languages you can set in your profile (PATCH /me/profile), in the order Neos.Neos.userInterface.availableLanguages lists them with the labels Neos gives them, and the default language a profile has if you set none.',
        operationId: 'getProfileOptions',
        security: [
            ApiAuthContextProvider::SCOPES => [ApiScopes::ME_UPDATE],
        ],
    )]
    public function profile(): Schema\ProfileOptions
    {
        return Schema\ProfileOptions::from($this->availableLanguages, $this->defaultLanguage);
    }
}
