# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- **Breaking: only `GET /api/sites/{siteNodeName}` gives a site's `nodeAggregateId`.**
  `GET /api/sites`, `POST` and `PATCH /api/sites/{siteNodeName}` answer from the sites and
  domains alone, without reading the content repository, so `nodeAggregateId` is `null`
  there. `getSite` reads the site node's aggregate in `live` as Neos' Sites module does, the
  same in every dimension space point: `null` only if live has no site node (or doesn't
  exist yet), no longer for site nodes the account may not read in the default dimension
  space point.
- **Breaking: domains are addressed by their host name.** `GET`, `PATCH` and `DELETE
  /api/sites/{siteNodeName}/domains/{hostname}` replace `…/domains/{domainId}`, `Domain` no
  longer has `id`, `PATCH /api/sites/{siteNodeName}` takes `primaryDomain` (a host name)
  instead of `primaryDomainId`, and `createDomain`'s `Location` is `domains/{hostname}`. The
  host name is unique across all sites in Neos.
- **Breaking: host names are lowercase.** A host name with capitals, in a path or a body, is a
  400: Neos matches the request's host, which is lowercase, exactly, so such a domain would
  never match.
- **Breaking: user IDs are lowercase.** A `userId` with capitals in the path is a 400, no
  longer the user: Neos' user IDs are lowercase UUIDs, and its `UserId` takes nothing else.
- **Breaking: nodes are addressed in a workspace of the path.** All node operations moved
  from `/api/cr/{contentRepositoryId}/nodes…` to
  `/api/cr/{contentRepositoryId}/workspaces/{workspaceName}/nodes…`, the `workspaceName` query
  parameter is gone (reads no longer default to `live`). The `Location` of a new node has only
  `?dimensionSpacePoint=…`.
- **Breaking: `dimensionSpacePoint` no longer defaults to the content repository's only point
  or the default site's.** Omitted, it is the point without dimensions (`{}`), as for a
  content repository without dimensions: one with dimensions answers a 400.
- **Breaking: `include` is gone from nodes, what is related to a node has operations of its
  own.** `GET …/nodes/{nodeAggregateId}/children`, `/descendants`, `/ancestors`, `/references`
  and `/backreferences` (`listNodeChildren`, `listNodeDescendants`, `listNodeAncestors`,
  `listNodeReferences`, `listNodeBackReferences`), paged, with `filterByNodeType`,
  `filterByProperty`, `search` and `sort` where the content repository supports them. They
  replace `include=children|variants|ancestors|references|references.node` and listNodes'
  `filterByHierarchy` and `filterByReference`. References are listed as `NodeReference`
  `{name, properties, node}`. `Node` has no `references`, `children`, `variants` or
  `ancestors` any more, and no `hasChildren` (`include=hasChildren`, `children.hasChildren` and
  `hasChildrenOfNodeType` are gone): `listNodeChildren` with `limit=1` tells whether there are any.
  `updateNodeReferences` returns the plain node. `listNodeVariants` takes no `include`.
  `listNodeAncestors` isn't paged: it lists all ancestors, `links` is null. Unlike
  `include=ancestors` it ends with the content repository's root node `Neos.Neos:Sites`.
- **Breaking: `updateNodeProperties` and `updateNodeReferences` take the map in a field.**
  `PATCH …/nodes/{nodeAggregateId}/properties` takes `{"properties": {"title": "Home"}}`,
  `…/references` takes `{"references": {"relatedPages": […]}}`, as `createNode` does, no longer
  the bare map. The bare map is a 400.
- **Property values are checked by the content repository.** An undeclared property or a value
  that doesn't fit its type, an undeclared reference or one the content repository doesn't allow
  is still a 422 in `createNode`, `updateNodeProperties` and `updateNodeReferences`, its `detail`
  is now the content repository's message. Internal properties
  (`_hidden`, …), dates that aren't RFC 3339 and unknown assets stay the API's 422s.
- **Breaking: `createNode` takes no `references`.** Set them afterwards with
  `updateNodeReferences`, which the content repository checks (`CreateNodeAggregateWithNode`
  takes references unchecked). A body with `references` is a 400.
- **Breaking: a malformed reference is a 400, no longer a 422.** In
  `updateNodeReferences` the body's schema describes each reference
  (`{"nodeAggregateId": "…", "properties": {…}}`, `properties` optional, nothing else): no list, no or
  an invalid `nodeAggregateId` or another field is a 400 with its pointer. Unknown references,
  targets and properties stay a 422.
- **Breaking: `listNodes` without `nodeAggregateIds` lists the whole workspace**, below
  the root node `Neos.Neos:Sites`, no longer below the default site's node.
- **Breaking: `listNodes` takes `nodeAggregateIds` instead of `filterByNodeAggregateId`.** It reads
  these nodes, it doesn't filter the listing: all of them on one page, in no particular order (no longer in
  the order of the ids), without `links`; the filters, `search`, `sort`, `offset` and `limit` don't apply
  (no 400 for combining them any more). `listWorkspaceEvents` keeps `filterByNodeAggregateId`, a filter of
  the events.
- **The node listings no longer answer unknown node types in `filterByNodeType` with a 400**: they are left
  to the content repository. `listWorkspaceChanges` still does.
- **Breaking: the node operations no longer answer a `dimensionSpacePoint` the content repository doesn't have
  with a 400**, also not an omitted one in a content repository with dimensions: reads find nothing in it (a
  404 for a node), until the content repository rejects such a point itself.
- The node operations' 404 for an unknown content repository has the content repository registry's message
  (`A content repository with id "…" is not configured`).
- **Breaking: `include` is gone from `listWorkspaceChanges` and `listWorkspaceEvents`.** What a
  change does is `GET …/workspaces/{workspaceName}/changes/{nodeAggregateId}/diff` with the
  change's `originDimensionSpacePoint` (omitted for a change to the whole aggregate,
  `getWorkspaceChangeDiff`), what an event changed `GET
  …/workspaces/{workspaceName}/events/{sequenceNumber}/diff` (`getWorkspaceEventDiff`). `Change`
  and `Event` have no `diff`, `node` or `document` any more: `getNode` with
  `includeRemoved=true` reads the node and the document, `listNodeAncestors` their ancestors. A
  page of events no longer ends early for its diffs (`workspaceEvents.maxRead` limits the
  events read only).
- **Breaking: `Workspace` has `workspaceName` and `ownerUserId`** instead of `name` and
  `ownerId`, as Neos and `Node` name them. `createWorkspace` takes `workspaceName` instead of
  `name` in its body, `name` is a 400.
- **Breaking: `WorkspaceConflictProblem` has no `completedDocumentAggregateIds` and
  `numberOfCompletedChanges` any more.** They were always empty and 0: a publish or discard of
  selected documents is one command, nothing is done before a conflict.
- **`createNode` sets the references with the node, in one command.** References that can't be
  set (an unknown target, a node type the reference doesn't allow, more than its `maxItems`)
  are a 422 before anything is created, no longer a 422 after the node was created without
  them.
- **Breaking: node listings are `NodeListingResponse` and `NodeVariantListingResponse`**
  instead of `PaginatedNodeListing` and `NodeVariantListing`, the JSON bodies are unchanged.
- **Breaking: workspace listings are `WorkspaceListingResponse`,
  `WorkspaceRoleAssignmentListingResponse`, `ChangeListingResponse` and `EventListingResponse`**
  instead of `WorkspaceListing`, `WorkspaceRoleAssignmentListing`, `PaginatedChangeListing` and
  `PaginatedEventListing`, the JSON bodies are unchanged.
- **Node reads go through Neos' own security**, the content repository's subgraph of the
  token's account, as the Neos backend reads them. The URI path segments of
  `generateNodeUriPathSegment` and `getNodeUriPathSegment` come from Neos'
  `NodeUriPathSegmentGenerator`: from the label if no text is given, in the language of the
  node's origin.
- **Descendants are found by the content repository's tree walk again**, as Neos does: the
  faster lookup of 2.0.7 is gone with its direct database queries, large sites are slower
  until the content repository is.

## [2.0.7] - 2026-11-26

### Fixed

- **Listing the descendants of a node no longer takes seconds on large sites.** `GET
  /api/cr/{id}/nodes` with `filterByHierarchy` of type `descendantOf`, or without
  `filterByHierarchy`, found its nodes with the content repository's tree walk, which
  carries the properties of every node below the entry point along and filters only at
  the end. Below a site with 25,000 nodes and large properties that took 4–5 seconds a
  request, however few nodes matched, e.g. for Neos Studio's document search. The API now
  finds the matching nodes of the subgraph first and keeps the ones below the entry
  point: about 0.1 seconds for the same request. On MariaDB a string comparison in
  `filterByProperty` is checked against the property alone first. Nodes, total and order
  are the same as before: by `sort`, then by level and position below the entry point,
  ties now in the order of the node aggregate ids. A content repository that doesn't use
  the Doctrine DBAL adapter still gets the tree walk.

## [2.0.6] - 2026-11-21

### Fixed

- **Content repositories without dimensions work again.** The dimension space point of a
  site, node or change was written as `[]` there, which isn't the JSON object the schema
  asks for. `GET /api/sites` and every operation returning a node or a change answered with
  a 500, so Neos Studio could not load its sites. Such a point is now `{}`.

## [2.0.5] - 2026-11-18

### Fixed

- **A domain without a scheme no longer breaks the sites endpoints.** The backend's Sites
  module saves such a domain with the scheme `''` instead of `null`. The API answered
  every request for its site with a 500, `GET /api/sites` included, so Neos Studio could
  not load its sites. An empty scheme is now `scheme: null`, like a missing one. A scheme
  written to the database directly is read case-insensitively (`HTTPS` is `https`), and
  one that is neither http nor https is `scheme: null` too; the domain's `url` still shows
  it as stored.

## [2.0.4] - 2026-11-17

### Security

- **Deleting a user revokes its OAuth tokens.** A deleted user's refresh token kept
  working and authenticated as a new user that was later given the same username.
- **Changing a password revokes the OAuth tokens in every case.** Only `changePassword`
  and `setUserPassword` of this API did, changes in the Neos backend or with
  `./flow user:setpassword` left them valid. The access token of the request that changes
  the password still stays valid.

### Changed

- **Deactivating a user revokes its OAuth tokens for good.** They used to work again once
  the user was activated; now its clients have to authorize again.
- Requires medienreaktor/neos-oauth 0.1.2, which revokes the tokens (run its migration).

## [2.0.3] - 2026-11-16

### Fixed

- **Publishing or discarding several documents no longer fails when their changes depend
  on each other.** `documentAggregateIds` were published one document after the other,
  ordered only parents before children. A page moved before another page that was moved
  as well, e.g. pages moved into a new folder, failed with a 409 (`partial`, "Node
  aggregate … is no child of node aggregate …"), even though everything was selected,
  and the documents before it stayed published. The changes of the selected documents
  are now published or discarded together in one command, in the order they were made:
  all of them or none.
- **Documents without changes no longer make publishing or discarding fail with a 500.**
  A selected document whose changes were published already, e.g. by a partial publish
  before, made Neos reject the empty command. It now counts 0.

### Changed

- `completedDocumentAggregateIds` and `numberOfCompletedChanges` of a 409 from
  `publishWorkspace` and `discardWorkspace` are always empty and 0, as nothing is
  published or discarded before a conflict anymore. They stay in the schema for 2.0
  clients.

## [2.0.2] - 2026-11-11

### Fixed

- **Node types without a package prefix no longer break the node type list.** The
  content repository accepts any node type name that isn't empty, the API accepted only
  `Vendor:Name`. A single node type configured without a prefix, such as `unstructured`
  from packages written for Neos 8, made `GET /cr/{contentRepositoryId}/nodetypes` fail
  with a 500 for every client. Node type names are now valid wherever the content
  repository takes them, in paths, filters and bodies alike.

### Changed

- `neos/openapi`, `neos/openapi-flowadapter`, `neos/schematic` and `neos/jsonschema` are
  no longer required on their own: `medienreaktor/neos-openapi-bundle`, which replaces
  them, already is.

## [2.0.1] - 2026-11-10

### Fixed

- `./flow neosapi:generatekeys` is back, deprecated, for deploy scripts written for 1.x.
  It succeeds when the OAuth keys exist and generates them otherwise.

## [2.0.0] - 2026-11-09

### Changed

- **Rewritten on neos/openapi**, described as OpenAPI at `/api/openapi.json`. Every
  operation is below `/api`, errors are RFC 9457 problem documents, lists come as
  `{data, meta, links}`.
- **Tokens are issued by Neos.OAuth**, with keys of its own. Clients and tokens of 1.x
  don't carry over.
- Requires Neos 9.2 and PHP 8.4.
- Licensed under MIT instead of GPL-3.0.

## [1.18.0] - 2026-10-30

### Added

- Upload links for clients that can only send JSON.

## [1.17.7] - 2026-10-12

### Added

- Confidential clients can register dynamically.

## [1.17.6] - 2026-10-07

### Fixed

- Publishing selected documents goes ancestors first, discarding them descendants first.

## [1.17.5] - 2026-09-28

Same code as [1.17.4].

## [1.17.4] - 2026-09-28

No changes to the API; the branch alias moves to 1.17.x-dev.

## [1.14.4] - 2026-09-25

### Fixed

- Workspace changes work with Neos 9.2.
- Creating a node keeps the ids given for its tethered child nodes.

## [1.14.3] - 2026-08-27

Same code as [1.14.1].

## [1.14.1] - 2026-08-27

No changes to the API; the branch alias moves to 1.14.x-dev.

## [1.13.0] - 2026-08-25

### Added

- Node read filters: packages can narrow the node listings the API serves.

## [1.12.1] - 2026-08-24

Same code as [1.12.0].

## [1.12.0] - 2026-08-24

No changes to the API; the branch alias moves to 1.12.x-dev.

## [1.11.2] - 2026-08-19

Same code as [1.11.0].

## [1.11.1] - 2026-08-19

Same code as [1.11.0].

## [1.11.0] - 2026-08-19

No changes to the API; the branch alias moves to 1.11.x-dev.

## [1.10.0] - 2026-08-19

### Added

- Creating a node runs its node type's `nodeCreationHandlers`, as the Neos UI does: node
  templates, promoted elements and the `uriPathSegment` work for every API client.

## [1.9.10] - 2026-08-18

Same code as [1.9.8].

## [1.9.9] - 2026-08-18

Same code as [1.9.8].

## [1.9.8] - 2026-08-18

### Fixed

- Out-of-band rendering re-enters at the last `ContentCase`, so a deep `fusionPath` no
  longer renders a stale resolution.

## [1.9.7] - 2026-08-18

Same code as [1.9.6].

## [1.9.6] - 2026-08-18

### Added

- The whole API is described as OpenAPI 3.1, at `/api/openapi.json` and `/api/docs`.

### Fixed

- The render endpoint answers `private, no-store`: Safari served `no-cache` fragments from
  its cache without revalidating.

## [1.9.5] - 2026-08-06

Same code as [1.9.0].

## [1.9.4] - 2026-08-06

Same code as [1.9.0].

## [1.9.3] - 2026-08-06

Same code as [1.9.0].

## [1.9.2] - 2026-08-06

Same code as [1.9.0].

## [1.9.1] - 2026-08-06

Same code as [1.9.0].

## [1.9.0] - 2026-08-06

### Added

- Free-form per-user preferences on `/me/profile`, merged on update.

## [1.8.0] - 2026-08-06

No changes to the API; the branch alias moves to 1.8.x-dev.

## [1.7.6] - 2026-07-29

Same code as [1.7].

## [1.7.5] - 2026-07-29

Same code as [1.7].

## [1.7.4] - 2026-07-29

Same code as [1.7].

## [1.7.3] - 2026-07-29

Same code as [1.7].

## [1.7] - 2026-07-29

### Added

- Packages can enrich the workspace JSON through registered enrichers.

## [1.6] - 2026-07-28

### Added

- Replacing an asset's resource takes options and checks what it is given.
- The trash bin can be asked for the deleted pages alone.

## [1.5] - 2026-07-27

### Added

- The workspace trash bin: what was deleted, and how to get it back.
- Changes tell a created node from a created dimension variant of an existing one.

### Fixed

- Soft-removed nodes are resolved in the workspace change resources.

## [1.4] - 2026-07-24

### Changed

- **Breaking: one convention per concern across the API.**
  - Single-object reads are wrapped like the rest: `{workspace}`, `{node}`, `{variants}`.
  - Deletes answer `{success: true}`; updates are `PATCH` only.
  - 400 means the request is invalid, 422 that the domain rejected a valid command.
  - No request bodies on `DELETE`: role unassignment, tag and collection membership
    are addressed as sub-resources.
  - Assets are written at the same two-segment address they are read at.
  - Paths are kebab-case: `/api/node-types`, `/api/data-sources`.
  - Failed batches report what ran and which command failed.
  - Every response is `Cache-Control: private, no-store` with `Vary: Authorization`.
- Dynamic client registration is off by default.
- Server bugs surface as 500 and are logged instead of being caught.

### Added

- CLI commands `prunetokens`, `revoketokens` and `policycoverage`.

## [1.3] - 2026-07-23

### Added

- The pending events of a workspace since it branched off, with their stream versions and
  a diff per event.
- The net document diff: what publishing a document would actually apply.

### Fixed

- Document changes count distinct nodes, not projection rows.

## [1.2.1] - 2026-07-22

### Added

- The node types listing can include properties and references.

## [1.2] - 2026-07-22

### Added

- Workspace management: create, update, delete, role assignments.
- Site administration: create, update, delete, domains, options.
- User administration: create, update, delete, the roles catalog.

### Fixed

- The workspaces permission flag, and the uniqueness check for subdomains.

## [1.1] - 2026-07-22

### Added

- Collaboration: the workspace event feed and a presence heartbeat.

## [1.0.2] - 2026-07-21

### Added

- Doctrine migrations for the OAuth tables, MySQL and PostgreSQL: `doctrine:migrate`
  instead of `doctrine:update` on a fresh install.

## [1.0.1] - 2026-07-21

Same code as [1.0].

## [1.0] - 2026-07-21

### Added

- The first release: an OAuth 2.1 authorization server (authorization code with PKCE,
  client credentials, consent, first-party clients) and a REST API below `/api` for
  nodes (read, search, descendants, breadcrumbs, rendering), commands (including a
  recursive copy), workspaces and their changes, node types, dimensions, sites, media,
  users, the user's own profile and password, and data sources. Every endpoint has a
  privilege of its own. Licensed under GPL-3.0.

[Unreleased]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.7...HEAD
[2.0.7]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.6...2.0.7
[2.0.6]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.5...2.0.6
[2.0.5]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.4...2.0.5
[2.0.4]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.3...2.0.4
[2.0.3]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.2...2.0.3
[2.0.2]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.1...2.0.2
[2.0.1]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.0...2.0.1
[2.0.0]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.18.0...2.0.0
[1.18.0]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.17.7...1.18.0
[1.17.7]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.17.6...1.17.7
[1.17.6]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.17.5...1.17.6
[1.17.5]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.17.4...1.17.5
[1.17.4]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.14.4...1.17.4
[1.14.4]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.14.3...1.14.4
[1.14.3]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.14.1...1.14.3
[1.14.1]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.13.0...1.14.1
[1.13.0]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.12.1...1.13.0
[1.12.1]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.12.0...1.12.1
[1.12.0]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.11.2...1.12.0
[1.11.2]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.11.1...1.11.2
[1.11.1]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.11.0...1.11.1
[1.11.0]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.10.0...1.11.0
[1.10.0]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.10...1.10.0
[1.9.10]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.9...1.9.10
[1.9.9]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.8...1.9.9
[1.9.8]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.7...1.9.8
[1.9.7]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.6...1.9.7
[1.9.6]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.5...1.9.6
[1.9.5]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.4...1.9.5
[1.9.4]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.3...1.9.4
[1.9.3]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.2...1.9.3
[1.9.2]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.1...1.9.2
[1.9.1]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.9.0...1.9.1
[1.9.0]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.8.0...1.9.0
[1.8.0]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.7.6...1.8.0
[1.7.6]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.7.5...1.7.6
[1.7.5]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.7.4...1.7.5
[1.7.4]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.7.3...1.7.4
[1.7.3]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.7...1.7.3
[1.7]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.6...1.7
[1.6]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.5...1.6
[1.5]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.4...1.5
[1.4]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.3...1.4
[1.3]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.2.1...1.3
[1.2.1]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.2...1.2.1
[1.2]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.1...1.2
[1.1]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.0.2...1.1
[1.0.2]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.0.1...1.0.2
[1.0.1]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/1.0...1.0.1
[1.0]: https://github.com/medienreaktor/Medienreaktor.NeosApi/releases/tag/1.0
