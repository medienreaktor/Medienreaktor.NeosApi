# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.1.1] - 2026-12-17

### Fixed

- **A write that collides with another one to the same workspace is tried again, then a 409,
  no longer a 500.** Two requests that change one workspace at once, e.g. two overlapping
  writes of the Neos Studio during a move, or two editors publishing to live, made one of them
  fail with the content repository's `ConcurrencyException` ("Expected version … actual
  version …"). Neos.Api now sends the write again, up to three attempts, each after a random
  pause that grows (50 to 100 ms, then 100 to 200 ms), so the other request's changes are
  projected first and colliding requests don't meet again. If the third attempt collides as
  well, the answer is a 409 that says to try again; nothing was written. This applies to
  every node write (create, properties, references, URI path segment, delete, tag, untag,
  restore, node type, move, variant, copy) and to publishing, discarding, rebasing and
  changing a workspace's base. The 409 of publish, discard and rebase has the title
  `concurrent`. `deleteNode`, `tagNode` and `untagNode` document the 409 as well now.
- **A document gets a `uriPathSegment` none of its siblings has, and a taken one is a 409.**
  Two documents below one parent with the same segment have the same URI path: Neos routes it
  to one of them, the other can't be reached, and packages that check it (e.g.
  Sandstorm.NodeTypes.Folder) failed the write with a 500. The segment `createNode` derives
  from the title, `generateNodeUriPathSegment` (the "sync" button) and its preview
  `getNodeUriPathSegment` now append -1, -2, … if a sibling has it, as Neos does for a copy;
  the node's own segment doesn't count, so an unchanged title keeps it. A `uriPathSegment`
  given to `createNode` or `updateNodeProperties` that a sibling has (case doesn't matter) is
  a 409 that names the sibling, and nothing is written.

## [2.1.0] - 2026-12-16

### Added

- **`search` in `listAssets` also finds assets by their tags and collections** in the `neos` asset
  source: besides the title, caption and filename, it matches the labels of the asset's tags and
  the titles of the collections it's in, all case-insensitive. An asset that matches in several
  ways is listed and counted once. The setting `Neos.Api.assets.searchFields` switches each of
  the five fields on or off (all on by default), e.g. `tags: false` for the search as before.
  A setting that switches all of them off or names an unknown field is a configuration error.
  Other asset sources search as they do.

## [2.0.9] - 2026-12-16

### Fixed

- **The PHP interface of 2.0.7 works again**, after 2.0.8 broke it in a patch release.
  `WorkspaceResolver::userOf()` is back, and `WorkspaceResolver::resolve()` and
  `permissionsOf()` accept the `Account` again as well as the `ApiCaller`. Packages written
  against 2.0.7, such as Neos Studio up to 2.12, failed on 2.0.8 with "Call to undefined
  method WorkspaceResolver::userOf()".

### Deprecated

- `WorkspaceResolver::userOf()` and passing an `Account` to `WorkspaceResolver::resolve()` or
  `permissionsOf()`; pass the `ApiCaller`, which carries the account's Neos user
  (`ApiCaller::$user`). Both go away in 3.0.
- `ApiCaller::fromGrant()` is internal: Neos.Api builds the caller, an operation receives
  it as its `#[AuthContext]` argument.

## [2.0.8] - 2026-12-10

### Fixed

- **A content element inside a collection that renders its items without `Neos.Neos:ContentCase`
  is rendered again after a change.** `fusionPathHtml` rendered an element's path from the
  last `Neos.Neos:ContentCase` in it. Inside an element, a collection may render its items
  with a case of its own, e.g. the action previews of a Sitegeist.PaperTiger form: the last
  content case was then the form's, and it tried to render the action's node as a content
  element, which has no Fusion prototype (`Sitegeist.PaperTiger:Action.Email` cannot be
  rendered). The path is now rendered from its last collection item (`itemRenderer`, with
  or without its prototype), which is the content case where there is one.

### Changed

- The Composer package leaves out the tests, the configuration only they read, the
  CI and the tool configuration.
- The caller's Neos user is resolved once per request and carried by the `ApiCaller`
  (`ApiCaller::$user`, `ApiCaller::isUser()`); `Me` builds its response from it. Not
  announced at the time, and it broke the PHP interface: `WorkspaceResolver::userOf()` was
  removed, `WorkspaceResolver::resolve()` and `permissionsOf()` took only the `ApiCaller`,
  and `ApiCaller::fromGrant()` requires the user. Restored in 2.0.9.
- Changing one's own password checks the current password only against the active
  accounts of username/password providers.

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

[Unreleased]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.1.1...HEAD
[2.1.1]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.1.0...2.1.1
[2.1.0]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.9...2.1.0
[2.0.9]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.8...2.0.9
[2.0.8]: https://github.com/medienreaktor/Medienreaktor.NeosApi/compare/2.0.7...2.0.8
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
