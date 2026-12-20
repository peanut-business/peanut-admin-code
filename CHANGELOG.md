# Changelog

Peanut Admin, PHP Core, Web Core, the CLI and downstream applications have independent release versions.

## [5.1.60] - 2026-12-21

- Build production clients from source and reject unsafe package entries.
- Check installed migration identities and refresh stale Composer path mirrors during dependency preparation.

## [5.1.59] - 2026-12-20

- Load Element Plus components on demand in Admin and Platform and preload workspace dependencies.
- Cache hashed assets for one year, verify published chunks and refresh Nginx on upgrades with configuration recovery.

## [5.1.58] - 2026-12-20

- Check production autoload and brand configuration before packaging.
- Plan migrations on the target instance, report deployment diagnostics and verify tenant endpoints before completing upgrades.

## [5.1.57] - 2026-12-20

- Display the deployed release version in the tenant workspace and platform developer center.
- Support full production packages, shared installation configuration and rollback on failure.

## [5.1.56] - 2026-12-19

- Merge dependency declarations by package and preserve application-owned lockfiles and generated API outputs during template upgrades.
- Restore generated outputs with native recovery, retire unused baselines and require a development SQL backup only for pending migrations.

## [5.1.55] - 2026-12-19

- Inspect upgrade admission and recovery through the native engine, including verified successors of legacy installations.
- Expose pending migrations and read-only development backup checks through the existing maintenance commands.

## [5.1.54] - 2026-12-19

- Record the verified installation plan under the maintenance lock and check migration and module identities.
- Preserve project-only dependencies when compatible upstream Composer records can be applied and verified offline.

## [5.1.53] - 2026-12-19

- Verify that every reviewed module and migration remains accounted for after prepared adoption, including disabled modules and migration content.

## [5.1.52] - 2026-12-19

- Reconcile local Composer writer metadata and empty pnpm workspace importers against the release baseline.
- Check development maintenance access before adopting prepared modules and retain transactional metadata updates when no migration is pending.

## [5.1.51] - 2026-12-19

- Resolve Composer writer metadata differences during upgrades and protect dependency locks from whole-file conflict decisions.
- Support explicitly reviewed local release maintenance for active module upgrades with paired backup verification.

## [5.1.50] - 2026-12-19

- Return structured diagnostics for rejected cross-origin installation requests while preserving the existing HTTP and API codes.
- Expose consistent write-state information in installation exceptions.

## [5.1.49] - 2026-12-18

- Serve Web and Platform Vite development at the domain root. Generate Platform invitation links under the active base path.
- Preserve literal menu titles in the command palette and translate registered locale keys.
- Align Workflow and optional module tests with the current official module sources.

## [5.1.48] - 2026-12-18

- Adopt published PHP Core 5.1.7, which omits unknown exception message content from response-adapter logs; retain Web Core 5.1.8.
- Qualify the composed host with official Identity 4.0.12 from Module catalog v1.0.26, matching its source used for static analysis.

## [5.1.47] - 2026-12-18

- Classify the six schema-verified instance authorization catalogs as global in the tenant-query rule; retain rejection of tenant-owned and dynamic raw queries, with positive and negative regression coverage.
- Retain published PHP Core 5.1.6 and Web Core 5.1.8.

## [5.1.46] - 2026-12-18

- Add guarded prepared development module adoption with exact reviewed plan and registered database identity checks, transactional reconciliation and native dependency validation.
- Provide local development paired database backup through the application's registered connection; pending migrations remain subject to native maintenance.
- Update vulnerable locked dependencies; retain published PHP Core 5.1.6 and Web Core 5.1.8.

## [5.1.45] - 2026-12-17

- Qualify large independent development repositories with bounded Git index output while retaining strict clean, hidden-edit and execution checks.
- Retain published PHP Core 5.1.6 and Web Core 5.1.8.

## [5.1.44] - 2026-12-16

- Separate deterministic scaffold plan fingerprints from independently authorized execution batches.
- Preserve append-only execution history and isolated recovery backups, including legacy recovery compatibility.
- Require clean, independently qualified Git development worktrees and reject replay, hidden edits and unsettled execution states.
- Retain published PHP Core 5.1.6 and Web Core 5.1.8.

## [5.1.43] - 2026-12-16

- Lock published PHP Core 5.1.6 and Web Core 5.1.8.
- Localize tenant entry binding business errors and improve session expiry handling.
- Guard tenant license reads with the current profile session generation.
- Verify linked Vue types, Fetch error envelopes and session identity regressions.

## [5.1.42] - 2026-12-15

- Lock PHP Core 5.1.6 and Web Core 5.1.7.
- Improve CRUD generation, shared paging, field history and resource scope contracts.
- Add development-only incremental grant tooling and recognize native module source links.
- Reset tabs across authentication transitions and allow failed menu loads to retry.
- Provide the persistent task scheduler command.

## [5.1.41] - 2026-12-15

- Use the installed application’s native migration plan when admitting development credential recovery.
- Clarify generated application installation prerequisites and partial-failure recovery.

## [5.1.40] - 2026-12-15

- Document and tighten credential recovery for generated development applications.

## [5.1.39] - 2026-12-14

- Allow compatible Operations packages to run without the tenant Task module. Keep task diagnostics when Task is selected.
- Separate upgrade file backup and recovery from upgrade coordination while preserving existing plans and recovery journals.
- Simplify installer, tenant provisioning and module dependency checks.
- Show installation failures and disabled modules separately in the platform developer center.

## [5.1.38] - 2026-12-14

- Install the five required modules by default. Operations and Integration remain optional.
- Verify the original tenant and administrator identities before resuming an interrupted installation. Stop automatic recovery if an older checkpoint cannot establish those identities.
- Preserve application database prefixes during upgrades and serve PC release assets under /pc/.
- Adopt PHP Core 5.1.5 and Web Core 5.1.6 for idempotency and session recovery.

## [5.1.36] - 2026-12-13

- Forward the password policy request from the platform development server to the configured API.
- Preserve application API operations when refreshing the catalog and OpenAPI version during a scaffold upgrade.
- Keep incremental generator operations, clear stale selections and allow saving a generated ZIP again without replaying the download token.

## [5.1.35] - 2026-12-13

- Report stale exact workspace pins between modules before source adoption or a scaffold upgrade. Diagnostics identify the consuming package, required version and selected version.

## [5.1.34] - 2026-12-13

- Adopt Web Core 5.1.5 for session refresh, cache invalidation and pagination concurrency fixes.
- Reduce repeated sign-in requests, retain deep links and warm up development layouts. Set VITE_LINT_ON_TRANSFORM=true to lint during Vite transforms.
- Resolve application configuration overrides consistently and avoid redundant CLI edition checks.

## [5.1.33] - 2026-12-13

- Keep application settings in server/config/peanut.local.php. Review the planned move from server/config/local/peanut.php before upgrading. Resolve conflicting files and directory-dependent expressions first.
- Preserve native module diagnostics, flag ambiguous file ownership and clarify post-upgrade regeneration. Keep redirects relative and editor selections stable.

## [5.1.32] - 2026-12-13

- Allow platform and tenant administrators in verified HTTPS development environments to renew their session through the second day, with compatible Identity support.

## [5.1.31] - 2026-12-12

- Validate all restoration backups and target parent paths before the first recovery write; preserve exact recoverable historical baseline identities.
- Consolidate official module author development tooling, the opt-in MT generator, and read-only installed module access.
- Keep PC banner initialization explicit; preserve existing save permission and data boundaries.
- Provide opt-in bounded development HTTPS admin sessions with verified ingress and exact refresh cookie deadlines. Default and production policies remain closed to this opt-in.
- Keep PHP and Web Core at the existing published 5.1.4 identities and preserve dependency lock bytes.

## [5.1.30] - 2026-12-11

- Pin the six official Web Core packages to 5.1.4, including the corrected exported package version identities.
- Preserve PHP Core 5.1.4 and the existing third-party dependency versions, and refresh the native client locks and release inventory.

## [5.1.29] - 2026-12-11

- Let the native installation wizard use an existing application-local database configuration and simplify installation preflight while preserving setup identity checks.
- Align the published installation API contract with the native wizard.
- Update the locked Guzzle dependency to 7.17.4 and PSR-7 to 2.13.7 to resolve the identified Guzzle security advisories; update the Symfony lock and rate-limiter patch versions to 7.4.26.

## [5.1.28] - 2026-12-08

- Restore verified native Docker startup: compile module declarations inside the read-only HTTP chroot, validate actual FPM workers and FastCGI readiness before admitting traffic, and preserve fail-closed cleanup.
- Correct filesystem-root module containment without weakening ordinary subdirectory restrictions.

## [5.1.27] - 2026-12-08

- Declare the Module composition host capability 1.2.0 and support the two reviewed legacy AI module-key transitions through native lifecycle and owner delegation, preserving existing installation, permission, menu, document and attachment identities.
- Enforce verified Module source and dependency preflights, improve bounded official catalog discovery, and keep host changes in the Scaffold author rather than downstream private forks.
- Respect application-local environment and source relocation configuration in native development, release snapshots and upgrade flows.
- Resolve the official dev-to-main provenance from the actual main merge commit when the qualified source is already a merge commit from an upstream PR.

## [5.1.26] - 2026-12-07

- Include the uni-app x manifest and base page configuration in standard and full template upgrades so the mobile client can compile after adopting the scaffold.

## [5.1.25] - 2026-12-07

- Carry the registered product Git deployment identity into the Docker PHP runtime and verify it before claiming an Ops backup. Serialize Git updates with backup and retain the existing packaged-release checks.

## [5.1.24] - 2026-12-07

- Restore the current tenant member ID in the Web user store so tenant-owned modules can consume the authenticated profile.
- Give the platform login and owner invitation pages the shared background, and discover only the installed clients when linking local Web Core.
- Separate application-owned PHP configuration from managed defaults and provide a native PHP development server entry.
- Adopt uni-app x for the standard and full scaffold profiles, with the existing mobile build and agreement navigation updates.

## [5.1.23] - 2026-12-03

- Let authenticated module subpages enforce the exact direct action grants of their authorized parent menu.

## [5.1.22] - 2026-12-03

- Fix direct visits to the PC About page when Nuxt renders tenant branding on the server.

## [5.1.20] - 2026-12-02

- Accept additional same-origin tenant Admin endpoints by the current direct session’s exact registered method and path. Renew the authorization projection before replay after access-token expiry.

## [5.1.19] - 2026-12-02

- Restore authenticated Web requests and session renewal for tenant-owned APIs under `/adminapi/api/v1/`, alongside the existing `/adminapi/v1/` routes.

## [5.1.18] - 2026-12-02

- Release the v1 installation and tenant authorization host for Standalone and Multi-tenant applications. New applications start from the same host baseline and select official Modules independently.
- Pin PHP Core 5.1.4 for module-owned tenant authorization capabilities and keep the six Web Core packages fixed at 5.1.3.
- Include declared Module routes in WeChat Mini Program builds, including when the installed Vite package exposes its CommonJS entry.

## [5.1.18-rc.63] - 2026-12-01

- Allow a cloned module or business application to generate its upgrade plan when the repository contains a planning export from another checkout. Preserve existing verification of the recorded application files, source identity, modes and plan evidence.

## [5.1.18-rc.62] - 2026-12-01

- Verify installed release dependencies against the application lock after switching from a linked Core checkout.
- Align the installation wizard and Apache entry with the registered v1 routes. Include the PHP extensions required by the installation composition in both container images.
- Support authenticated, module-owned tenant routes with ownership checks in the API catalog and at request time. Declare composition host 1.1 for packages that use this capability.
- Return an explicit capability conflict for unavailable direct role methods and document the authorization errors for tenant role grants.

## [5.1.18-rc.60] - 2026-12-01

- Start new Standalone and Multi-tenant installations with one host schema baseline and the regenerated host seed. Both templates ship with an empty module lock.
- Adopt PHP Core and Web Core 5.1.3. Align the versioned API routes, direct tenant authorization, navigation, and module administration with the module development application.
- Tenant runtime composition requires Identity module packages with the direct authorization and menu presentation contracts used by this version. Modules remain independently versioned and installed.

## [5.1.17] - 2026-11-16

- Update the released PHP Core dependency from `peanut-admin/core` 5.1.1 to 5.1.2, including the exact published Composer lock and public Core source reference; retain Web Core 5.1.2 and existing Module versions.
- Refresh the native ST/MT scaffold release metadata, client version declarations, API provenance, legal manifests and template inventory without changing instance-owned data, module contracts or tenant roles.
- Downstream applications must use the native baseline-preserving scaffold upgrade separately. This source candidate is not a public release until the existing CI production, protected main integration and publication gates succeed.

## [5.1.16] - 2026-11-16

- Let a tenant owner retain the protected `core.tenant-owner` role while explicitly assigning or removing supplementary tenant business roles. The tenant member API now rejects owner-role grants, removals, suspensions and departures through ordinary member operations, reserving ownership changes for the platform's dedicated workflow; no module permission is implicitly granted.
- Expose the stable Identity role key in the existing admin-role list/detail API and generated OpenAPI/types; owner role handling no longer depends on translated display names.
- Keep platform operators, tenant administration and frontend Member accounts in their existing separate authorization/session realms. Reuse PHP Core 5.1.1, Web Core 5.1.2 and current official Module releases; downstream applications upgrade separately and must verify actual access.
- Restrict Module source adoption to explicitly reviewed package replacements, preserving the guarded source identity and existing module lifecycle.
- Correct authenticated visits to the login page so the user returns to the intended tenant admin destination rather than re-entering a stale login flow.

## [5.1.15] - 2026-11-15

- Preserve application-composed Composer and API files automatically when upstream changes only empty Composer repository formatting, the associated lock hash, or API version/provenance metadata. Functional dependency and API changes still require conflict decisions.

## [5.1.14] - 2026-11-15

- Align candidate documentation checks with the delivered Markdown layout and exercise them in the existing candidate tests.
- Keep the shared dependency verifier in generated applications and check native locks for both published and local Core archives.
- Retire obsolete qualification consumers and preserve the native registered recovery receipt contract.
- Validate candidate bytes before Tag creation while retaining the exact source-to-main PR checks and CI-only publication of original artifacts.

## [5.1.13] - 2026-11-15

- Derive application Composer inputs directly from the Host manifest and native lock, excluding repository test tooling without maintaining a second dependency template.
- Adopt published PHP Core 5.1.1 and Web Core 5.1.2 with exact public dependency locks and refreshed API, legal and template inventory artifacts.
- Let the thin, uninstalled Host prepare and display its installation shell without optional business Modules or a product Git checkout; preserve the disabled public login state when maintenance status is unavailable.
- Correct official menu localization, literal labels and leaf routing when menu paths overlap.
- Keep CLI and Module releases independent; business application adoption and database installation remain separate operations.

## [5.1.12] - 2026-11-13

- Automate the existing release and development toolchain: scope tool discovery to the operation, reuse a validated environment, and preserve verified Standalone/Multi-tenant original artifacts across interrupted builds. Explicit tool-path failures remain fail-closed.
- Select CI checks from an actual qualified full-validation baseline and affected changes; do not treat partial green jobs as full qualification or rerun unrelated tests by default.
- Add development-only Platform discovery, native preflight and confirmed Ops-queued updates for immutable official Module releases. Retrying an already queued update uses the original operator-scoped idempotency identity before acquiring a Module source lock; runtime permissions and worker admission remain enforced.
- Keep official Module author and versioning in the dedicated Module application. Retain PHP Core 5.1.0 and Web Core 5.1.0 without republishing unchanged Cores; Module developer application upgrades and ST/MT public consumer runtime acceptance are separate subsequent stages.

## [5.1.11] - 2026-11-12

- Consolidate eight official Module author implementations exclusively in the Module application. The scaffold Host supplies only composition, public integration contracts and consumer-side coverage; no duplicate official Module business source is bundled.
- Move Module-owned business tests and fixture helpers to the Module application while retaining Code Host, lifecycle and security boundary checks.
- Preserve native ST/MT Edition creation and verified Module artifact consumption, including the existing permission, authentication and tenant-isolation acceptance. Module packaging and downstream application upgrades remain independently versioned.
- Retain published PHP Core and Web Core 5.1.0 identities; unchanged Core packages are not republished for this scaffold release.

## [5.1.10] - 2026-11-12

- Release the locally verified thin Standalone and Multi-tenant scaffold with PHP Core and Web Core 5.1.0, keeping official Module author source in the Module delivery flow.
- Correct consumer Module source-root resolution and reject symlink aliases; preserve immutable digest verification and native recovery rather than adding compatibility layers.
- Complete local native first-install, protected HTTP session and tenant Host isolation acceptance, and the isolated MySQL Module lifecycle qualification; formal release and public consumer evidence are verified separately.
- Keep CLI, official Modules and downstream business applications independently versioned; do not bundle or deploy those applications as part of this scaffold release.

## [5.1.10-rc.3] - 2026-11-11

- Regenerate the API catalog and OpenAPI source using the existing native generator so `info.version` matches the fixed 5.1.10-rc.3 scaffold source and does not fail ST/MT creation.
- Retain the verified PHP Core 5.1.0 field-protection API adoption from rc.2 with identical locked Core/Web and Module inputs. The immutable rc.2 Git tag did not produce a public Release because its prior generated OpenAPI source still declared rc.1; rc.3 corrects this release-input omission without weakening version checks or redoing full CI.

## [5.1.10-rc.2] - 2026-11-11

- Adopt the publicly released PHP Core 5.1.0 and its tenant/resource/record/field-bound business-field protection API, using existing authorized operation contexts and fail-closed key rotation.
- Keep Settings secrets separate from business fields; no new ORM, key-management service, permission model, Workflow-wide approval rule or File asset identity is introduced.
- Preserve the published Web Core 5.1.0, the CLI and all official module versions; three downstream business applications retain independent upgrade and domain-acceptance responsibility. Full CI remains opt-in.

## [5.1.10-rc.1] - 2026-11-11

- Permit explicitly reviewed, SHA-256-pinned official Module source adoption before Runtime assembly when consumer code already needs a newly exported interface. Preserve origin identity, downgrade/same-version integrity rejection and transaction recovery.
- Keep Module Runtime installation, database migration and tenant authorization as subsequent native steps; source adoption reports pending rather than falsely claiming activation.
- Make stable and RC annotated tags use the same validated GitHub Actions template build and release process. Full application CI remains opt-in; unchanged Core releases and consumer applications are not republished or upgraded.

## [5.1.9] - 2026-11-10

- Correct fresh-install tenant initialization so unselected optional Notification tables and seeds are not treated as required; when Notification is actually selected and entitled, its normal installation remains supported.
- Align the existing native module-lifecycle, failure-recovery and governance test fixtures with the current installed package and catalog baselines. Reuse their recorded validation evidence; do not run a new all-product qualification solely for publication.
- Keep the previously published PHP Core 5.0.3, Web Core 5.1.0 and existing module versions. This release supplies immutable Standalone and Multi-tenant scaffold inputs; adopting it in Sales, media or DCS remains a separate application upgrade.

## [5.1.8] - 2026-11-10

- Correct immutable official Module identities for the authenticated scaffold upgrade path: Identity 4.0.0-rc.60 and Settings 1.0.28 now distinguish the source revisions already present in Code from the older same-version modules in the 5.1.4 consumer baseline.
- Preserve the fail-closed module version and source identity check rather than permitting an equal-version source replacement. Task 1.0.34 and File 1.0.45 remain the canonical module-owned technical integrations.
- Reuse published PHP Core 5.0.3 and Web Core 5.1.0; do not republish unchanged Cores. This scaffold version does not itself upgrade installed applications or their customer-owned state.

## [5.1.7] - 2026-11-10

- Reuse the published Web Core refresh coordinator in Platform while retaining the platform's own credential, Cookie and session lifecycle policies.
- Move Task scheduling state and worker authorization integration into the Task Module (1.0.34), and File upload types and batch ID rules into the File Module (1.0.45); retain only necessary host composition.
- Keep ThinkPHP 8.1.4's verified file-cache read-race adaptation as a minimal host override instead of adding an unnecessary full ThinkPHP dependency to PHP Core.
- Give generated applications a reusable AGENTS entry and separate application-owned project rules; preserve module-first business development, existing application customizations and the native three-way upgrade boundary.
- Retain the already published PHP Core 5.0.3 and Web Core 5.1.0. Local source preparation, official template publication, downstream Module adoption and real business upgrade acceptance remain independent evidence.

## [5.1.6] - 2026-11-09

- Adopt Web Core 5.1.0 session recovery for the tenant-admin Axios and module fetch transports. Definitive credential rejection clears the matching local session and navigates directly to login; network failures, permission denials and cancellation preserve the session.
- Keep protocol classification, Cookie refresh, business cleanup and login navigation in the application. Reuse the Core refresh coordinator and prevent old responses from clearing a newer login.
- Ship the revised development and upgrade rules: settle module and dependency inputs before generating API and inventory, use the smallest necessary preparation, and upgrade independently released modules after the scaffold.
- Publish qualified scaffold artifacts automatically from an annotated release tag through the existing main publisher, using GitHub's short-lived workflow credentials and preserving the manual recovery entry.
- Retain PHP Core 5.0.3. Downstream application adoption, public first-install acceptance and full8 are separate activities and are not claimed by this patch.

## [5.1.5] - 2026-11-09

- Reuse admitted read identity and versioned permission, module, tenant-profile and member-name caches while preserving current session status, tenant isolation and write-time invalidation.
- Add bounded member summaries and database-paginated member options; retain native ThinkPHP query, pagination and cache capabilities.
- Reuse prepared dependencies for selected installed-module adoption, align recovery plans with actual upgrade behavior, and repair explicit local-snapshot scaffold upgrades.
- Refine navigation, content-region spacing and narrow-screen department dialogs. Ship request-cache and AI development rules through the generated-application inventory.
- Refresh canonical module locks, API identities and template inventory for this release. Retain PHP Core 5.0.3 and Web Core 5.0.5; Sales-specific business modules and data are not included.

## [5.1.4] - 2026-11-08

- Converge the shared File and Task source fixes from the module development application and give changed bundled modules distinct versions for conflict-aware adoption. Retain the Ops uninstalled ledger and the existing UI configuration capabilities.
- Convert fresh-install menu ordering to the same display-weight convention as the runtime menu bridge, placing the workbench first while retaining existing applications' configured weights.
- Retain PHP Core 5.0.3 and Web Core 5.0.5.

## [5.1.3] - 2026-11-08

- Fix the first Web build and type check in generated applications by invoking the existing shared brand-asset generator before TypeScript. Optional sidebar-footer defaults are normalized centrally while application-owned branding remains unchanged.
- Clarify that the resource-registry checker is a Code maintainer tool; generated applications use their own resource declaration and native installation preflight.
- Retain Web Core 5.0.5 and PHP Core 5.0.3. Version 5.1.2 remains immutable, but its generated-application build failed post-publication acceptance; use 5.1.3 for this correction.

## [5.1.2] - 2026-11-08

- Unify responsive content regions, Page components, shell navigation, route tabs, density, configurable sidebar tools and theme palettes on Web Core 5.0.5; retain PHP Core 5.0.3 and Element Plus.
- Ship public Agent UI guidelines and the integrated native module/scaffold update fixes. Preserve application-owned branding, themes, pages, AGENTS and authorization through the existing three-way upgrade contract.
- Refresh canonical Module locks and API catalog inputs, remove authentication exceptions for absent routes, and align existing qualification assertions with the current contracts.
- Qualify the fixed source through applicable CI and native Standalone/Multi-tenant templates with the official CLI. Public default creation, first installation, IAB login and basic business are verified after publication; full8 remains a separately requested suite with its earlier failures and unrun cases preserved.
- Version 5.1.1 was not published: release consistency rejected its missing changelog section before creating a GitHub Release or uploading assets. Its immutable source tag is retained; 5.1.2 carries the complete release inputs.

## [5.1.0] - Release candidate

- Advance the Peanut Admin source and scaffold template identity to 5.1.0.
- Retain the published PHP Core 5.0.3 and six Web Core 5.0.4 dependencies; no new Core release is required for this identity change.
- Fix Ops purge completion checks to retain the uninstalled installation ledger; release the corrected Ops Module as 1.0.32.
- Use applicable CI, exact-source native templates and CLI candidate creation for release acceptance. Full8 is an optional specialized suite; earlier incomplete attempts and failures are preserved, and this release does not claim a full8 pass.
- Verify default public latest creation, ST/MT installation and startup, IAB login and basic business after publication; candidate creation does not claim those results.

## [5.0.15] - Release candidate

- Pin PHP Core 5.0.3 and the six Web Core 5.0.4 packages for both Editions. The scaffold includes eight base Modules.
- Reject P0-E access outside the admitted database scenario and endpoint. Bind Module source recovery to the application’s own development configuration.
- Retain completed qualification results and consumer evidence when releasing a lease fails, so that the same plan can resume without replaying completed work.
- Use the collision-free Integration 1.0.29 migration identity when the application also selects Collaboration.

## [5.0.1] - 2026-10-07

### Changed

- Use the published PHP Core and all six Web Core 5.0.1 packages with fixed public source and integrity identities; downstream applications retain their own versions.
- Validate complete release files and compile Module declarations in the owning startup, installation, update and recovery lifecycle. HTTP requests reuse the protected, deployment-bound identity and the current ThinkPHP application's compiled registry.

### Fixed

- Complete fresh guided installation with the correct project-root paths, protected runtime directory permissions and installation receipt identity.
- Filter all workbench shortcuts through the current administrator's authorized menus and preserve the current session across delayed logout and refresh responses.
- Load anonymous Admin branding through its own Host and entry-binding policy, then use the authenticated tenant identity for branding without falling back to an unbound Member entry.

## [5.0.0] - 2026-10-06

### Changed

- Release the upstream application, PHP Core and all six Web Core packages as 5.0.0 with fixed public source and integrity identities.
- Separate password acceptance policy from cryptographic hashing. Applications can override the native policy binding; existing credentials remain verifiable without applying new-password rules.
- Register Module providers through the native ThinkPHP Service lifecycle and reuse their instances for bindings and tenant enable/disable hooks across platform, profile and installation entry points.
- Preserve transaction failure propagation and idempotent repeated tenant module commands, including future effective dates.
- Forward request cancellation to Nuxt fetch and UniApp RequestTask, with cleanup at the owning component or request scope.
- Document Core/application ownership, supported overrides, native hooks and lifecycle boundaries against mature framework mechanisms.
- Keep explicit backend environments isolated when the existing PHP test runner starts PHPUnit child processes.

### Breaking

- PHP Core PasswordHasher no longer accepts policy constructor arguments or exposes policy boundary getters and assertValid. Use PasswordPolicy for password acceptance rules; see PHP Core UPGRADING.md.

## [4.0.3] - 2026-10-05

### Changed

- Use the published PHP Core and six Web Core 4.0.0 packages with fixed source and package-integrity identities.
- Retain the official Module absorption, stable menu permissions, PC public SPA pages and independent APP versioning delivered in the 4.0 prereleases.
- Provide native maintenance pauses before health checks or activation, with same-plan continuation and paired recovery before activation; activation remains a forward-repair boundary.
- Bind published tags, qualification and Edition assets to the exact qualified source, with explicit proof when that source enters `main` through a merge pull request.
- Refresh compatible dependency fixes and the release dependency inventory. Final Stable qualification and remaining dependency risk acceptance are recorded in the external candidate receipts before publication.
- Preserve independent APP and Module package versions during upstream absorption, and accept registered hidden maintenance paths while rejecting dot-segment traversal during native deployment updates.
- Regenerate public API documentation from the final source product version before freezing release inputs.
- Update compatible UniApp build-tool brace-expansion maintenance versions without changing the application dependency declarations.

## [4.0.0-rc.20] - 2026-10-04

### Fixed

- Compare official Module manifest identities using the same raw-file SHA-256 representation, so unchanged modules no longer block a downstream APP upgrade. Keep downgrade and changed-content protections for modules that reuse a version.
- Verify archive entries by their actual tar type and stream file hashes when publishing larger SBOMs, preserving complete path and content integrity checks.
- This prerelease uses the Minimum Release Gate; full Stable qualification remains pending.

## [4.0.0-rc.19] - 2026-10-04

### Changed

- Allow active application-owned `peanut.admin` menu permissions in role assignment while preserving module availability and platform boundaries.
- Preserve the existing atomic role-edit transaction and stale-revision protection; directly affected rollback and concurrency checks confirm the current behavior.
- Fix compatible Axios, DOMPurify, devalue and Flysystem dependency advisories; remaining toolchain and output risks require Stable Readiness classification.
- Support Peanut CLI native upstream-upgrade orchestration and distinguish Peanut source upgrades, independent APP releases and production deployment upgrades.
- Verify published Web Core packages through exact gitHead or public npm provenance, including the official workflow signer, source commit/tag, package integrity and successful Action.
- This prerelease uses the Minimum Release Gate; full P0-E and remaining security/recovery qualification remain pending for the final Stable candidate.

## [4.0.0-rc.18] - 2026-10-04

### Changed

- First public 4.0 prerelease with fixed public PHP Core rc.3 and Web Core rc.4 dependencies.
- Standalone and Multi-tenant development-source and server archives, native application creation, fresh installation and SHA-256 integrity manifests.
- Official module source absorption, stable menu identities, PC public pages in SPA mode, and native same-instance upgrades preserving application data and customization.
- This prerelease uses the Minimum Release Gate. Full P0-E, full browser matrices, SSR, performance and extended recovery/fault qualification remain deferred; this is not a stable release or production deployment qualification.

## [Unreleased]

### Changed

- Default downstream APP packaging to server-only, with a versioned workspace-level release output; keep explicit upstream template and frozen internal-candidate producers separate.
- Ship one versioned Markdown manual set, remove the duplicate generated docs-site project, validate actual delivery links and bind generated API versions to source metadata.
- Separate normal application guides from source-only migration and retained-installation recovery references. Historical releases and installed APP baselines remain unchanged.

- Relicensed the current Peanut Admin source repository and its application
  components under Apache-2.0. Existing immutable tags and Releases keep the
  license files originally published with those artifacts.

## [4.0.0-dev] - 未发布

### Changed

- A1 将账号、组织、权限管理、设置、字典、文件、任务、通知、集成和运营业务迁入 Code 模块；保留既有数据编号和历史迁移身份。
- PHP Core 使用固定真实 Git 提交的 Composer 分支身份；Web Core 改为 client、vue、ui-vue、nuxt、uniapp、testing 六个公共包，业务页面与 SDK 由对应模块负责。
- 模块前后端源码继续分别开发；现有清单支持按模块汇集四类客户端贡献。开发者中心读取同一模块目录及生成 API 元数据。
- 新版本下载链接使用签名 token，旧 expires/signature 链接不再接受；file_key 不迁号。
- 当前为开发检查点。部分数据库、权限撤销、跨来源 Scope、HTTP、固定候选安装及合成升级资格尚未通过，不表示已发布或可投入生产。

## [3.1.0] - 2026-09-11

### Changed

- Adopted the qualified, publicly consumable Peanut Admin Core PHP and Web
  packages at the unified product version `3.1.0` across Server, Web, Platform,
  PC and UniApp.
- Moved the product root to the V2 release identity contract, separating the
  `source_product_version` from customer-owned `instance_version` while keeping
  Module versions independent.
- Prepared deterministic Standalone and Multi-tenant scaffold inputs from one
  Application source identity; final Application qualification and publication
  remain separate CR03/Release gates.

### Fixed

- Preserved customer-owned application files during managed scaffold adoption
  and added a signed-package-only, exact-path ownership adoption plan for the 25
  approved v3.0.14 shared Host paths. Adoption records the authentic old baseline
  without replacing customized bytes; real three-way conflicts remain blocked.
- Remediated the Core build-chain high advisory without weakening supply-chain,
  license, candidate identity or public compatibility gates.

### Delivery

- Core `3.1.0` source, Composer split, npm package and Packagist package are
  published and clean Registry consumers resolve their immutable identities.
- This Application line is not yet a published or qualified Consumer RC; full
  fixed-candidate P0-E remains owned by CR03.

## [3.0.14] - 2026-09-09

### Changed

- Adopted the qualified Peanut Admin Core Alpha.13 Composer and npm packages across all clients,
  including the single Core implementation of Local, Aliyun OSS, Tencent COS and Qiniu drivers.
- Defined fail-closed Module source-package publication states and content rules; all official
  Modules, including Rich Text, are discovered from `modules.lock` for deterministic packaging.
- Converged the reviewed Gemini refactor as incremental application changes while preserving the
  ThinkPHP application boundary and isolating the rejected mechanical rewrite.

### Fixed

- Replaced temporary or privilege-dependent test paths with executable administrator, import/export,
  member upload, scaffold, SMS reservation and package crash-recovery gates.
- Rejected environment files, private keys, dependency trees, build output and workspace state from
  Module source packages.
- Preserved current-session cleanup, article lifecycle guards, file-delete compensation and storage
  provider error handling from the independent source audit.

### Delivery

- This release requires an L2 fixed-candidate P0-E qualification because it changes Core identities,
  dependency locks, authentication and Tenant-sensitive Runtime paths.

## [3.0.13] - 2026-09-06

### Added

- Added deterministic Standalone and Multi-tenant installers from one source identity, with explicit
  Edition, Schema and checksum manifests.
- Added signed same-Edition upgrade packages and a business-readable preflight/apply/verify/recover
  flow that preserves application-owned files, secrets and third-party Modules.

### Changed

- Adopted the qualified Peanut Admin Core Alpha.12 Composer and npm packages across every client.
- Demo deployment now consumes the formal Multi-tenant installer and a seed-only overlay instead of
  copying product Runtime files from a moving source checkout.

### Fixed

- Fixed initial configuration, operation-log export permissions, readiness translations and global
  action icons found by the real-browser Demo audit.

### Delivery

- This is the first correct dual-Edition installation baseline. It intentionally publishes no upgrade
  package from older releases; the next release establishes the first supported same-Edition upgrade.

## [3.0.12] - 2026-08-28

### Fixed

- Production PHP images now include the release identity and Plugin schema required by installation
  preflight and lock validation.
- `deploy-release` validates the exact candidate image and Plugin lock before target replacement,
  then reconciles locked official Plugins after migrations.
- Demo overlays now follow the current Module/service paths, include the installation preflight Host
  and strip macOS metadata from their archives.

### Delivery

- The application and scaffold candidate share version `3.0.12`; the final commit/tree and
  qualification identity remain external until the fixed-candidate qualification completes.

## [3.0.11] - 2026-08-28

### Added

- Added an explicit signed Module package v1→v2 update path, deployment-owned update/retire/Purge
  operations and a two-independent-application consumer reference flow.
- Added a public consumer task guide, compatibility/command index, redacted diagnostics workflow
  and separate ordinary/security issue paths.
- Added an eighth fixed-candidate qualification group that consumes the formal scaffold release and
  proves the complete Module lifecycle without source-private fixtures.

### Security

- Tenant suspension now fails closed across management, API, PC/H5, public content, asynchronous work
  and Tenant file delivery, while reactivation restores only valid access.

### Delivery

- The application and scaffold candidate share version `3.0.11`; the final commit/tree and qualification
  identity remain external until CR31 completes.

## [3.0.5] - 2026-08-21

### Fixed

- Demo overlays and local demo scripts now use `peanut1234`; the shorter credential is accepted
  only while `PEANUT_DEMO_MODE=enabled`, while normal account passwords retain Core policy.
- Admin login validation now matches the Core email contract through 255 characters.
- Release, `create-app`, independent application, and scaffold-upgrade documentation now describe
  the main/tag/manual Release flow and the separate application lifecycle.

## [3.0.4] - 2026-08-21

### Fixed

- Shared Admin Hosts now receive only the `member-api` default-Tenant binding; `admin-web`
  remains unbound so Tenant-owner login can select an active Tenant membership.

## [3.0.3] - 2026-08-21

### Fixed

- Multi-tenant Demo seeding now binds the registered shared Admin Hosts to the default Tenant
  for both `admin-web` and `member-api`, in addition to the Tenant A/B bindings.

## [3.0.2] - 2026-08-21

### Fixed

- Multi-tenant Demo seeding now creates both `admin-web` and `member-api` Host bindings for
  Tenant A and Tenant B, so anonymous configuration and member API resolution use the same
  published Tenant entry.

## [3.0.1] - 2026-08-21

### Fixed

- Unified the disposable Demo password as `peanut1234`. This ten-character credential is
  accepted only by the Demo overlay; normal accounts continue to use Core's stronger policy.

## [3.0.0] - 2026-08-20


### Changed

- Established the fresh-only application baseline with a single version contract,
  fixed Composer/npm lockfiles and profile-aware application tooling.
- Local development may link the adjacent Core worktree through `scripts/core-dev`;
  production builds install the pinned Registry packages with `--prefer-dist` and
  `--frozen-lockfile` and never include local links.
- Application release identity is independent from the Peanut Admin Core package
  release. Core Alpha.6 is not a prerequisite for the 3.0.0 application release;
  the scaffold release is sealed and published as a separate subsequent artifact.

### Release boundaries

- T15 (tenant global fail-closed for static/public delivery) and T16 (partial or
  multi-refund expansion) remain deferred and are not part of 3.0.0.
- The application continues to consume the fixed `0.1.0-alpha.5` Core packages
  until a later dependency update is explicitly qualified.

## [2.1.5] - 2026-08-18

### Fixed

- Closed the release-consistency gate and resealed the generated application
  scaffold from the same frozen source identity.

### Upgrade notes

- Existing `v2.0.1` and `v2.1.4` installations can upgrade directly to
  `v2.1.5`; the paired backup and strict additive migration contract remain
  required.
- `v2.1.4` remains immutable and is not rewritten.

## [2.1.4] - 2026-08-18

### Fixed

- Sealed the scaffold release artifact, source inventory and release metadata
  from one immutable source tree.

### Upgrade notes

- Existing `v2.0.1` installations can upgrade directly to `v2.1.4`; the paired
  backup and strict additive migration contract remain required.
- `v2.1.2` and `v2.1.3` remain immutable pre-release candidates and are not
  rewritten.

## [2.1.3] - 2026-08-18

### Fixed

- Synchronized the application-template inventory with the direct 2.x release
  transition registry so scaffold sealing and upgrade deployment consume the
  same immutable source identity.

### Upgrade notes

- Existing `v2.0.1` installations can upgrade directly to `v2.1.3`; the paired
  backup and strict additive migration contract remain required.
- `v2.1.2` remains an immutable pre-release candidate and is not rewritten.

## [2.1.2] - 2026-08-18

### Fixed

- The additive official Module permission ownership migration now passes the
  migration runner's strict safety gate without allowing arbitrary UPDATE
  statements.

### Upgrade notes

- Existing `v2.0.1` installations can upgrade directly to `v2.1.2`; the same
  paired backup and additive migration contract remains required.
- `v2.1.1` remains an immutable historical release and is not rewritten.

## [2.1.1] - 2026-08-18

### Fixed

- Restored the immutable 2.0.1 `init.sql` baseline checksum. The official Module
  permission ownership change remains in its additive migration, so existing 2.x
  databases can upgrade without rewriting their canonical baseline identity.

### Upgrade notes

- Existing `v2.0.1` installations must upgrade directly to `v2.1.1`; do not use
  the `v2.1.0` transition, which is rejected by the baseline checksum guard.
- Fresh `v2.1.0` installations may upgrade to `v2.1.1` without another schema
  change. Both supported paths still require the registered paired backup gate.

### Release boundaries

- This patch does not change the seven official Module Runtime contracts, publish
  new Core packages, or add DCS/SaaS capabilities.

## [2.1.0] - 2026-08-18

### Added

- File and media, notification, OAuth and channels, payment, member CRM, task
  scheduling, and import/export are now first-class official optional Modules.
- Each Module ships an immutable Plugin manifest, backend provider, owned menu and
  permission catalog, Admin contribution, dependency declaration, and TenantModule
  lifecycle contract.

### Security

- Module availability is enforced after trusted Tenant resolution for Admin,
  member, anonymous Host-bound, scheduled, worker, payment, OAuth, and official
  account callback entry points.
- Disabling a Module for one Tenant rejects new operations without granting access
  to another Tenant or disabling shared Core engines for unrelated Modules.

### Changed

- Module-owned routes moved beside their backend providers; the application route
  file remains the bootstrap entry and no longer owns those domain routes directly.
- Existing permission IDs and role grants are preserved while permission ownership
  moves from the application host to the seven official Module keys.
- Article declares its file-and-media dependency explicitly.

### Upgrade notes

- `v2.0.1` installations may move to `v2.1.0` with `scripts/deploy-release v2.1.0
  --target <target> --upgrade --apply`. Back up persistent data first; the additive
  migration updates permission ownership without replacing permission IDs or role
  grants.
- Version 2.1.0 remains fresh-only from the 2.x canonical baseline and does not add
  a 1.x-to-2.x database adoption path.

### Release boundaries

- Shared file, scheduling, task, and import/export engines remain Core
  infrastructure; the official Modules own product entry points and TenantModule
  lifecycle, not duplicate engines.
- No DCS domain Module, SaaS billing control plane, prebuilt production image, or
  new public Core package is included.

## [2.0.1] - 2026-08-18

### Added

- A registered, unattended release command deploys an immutable annotated tag to
  either the standalone production instance or the isolated multi-tenant candidate.
- The same command supports destructive fresh installation with explicit confirmation
  and preserved-data upgrades with migration and health verification.

### Fixed

- Tenant owner activation now initializes required application-owned data before the
  new owner enters the management client.
- Empty or failed user avatar images fall back to a local placeholder or user initial,
  while the accessible user menu remains usable.
- Tenant-bound management pages follow the active Tenant title, including shared-host
  Tenant switches and dedicated Tenant domains.
- Disposable multi-tenant demos provision distinct Platform, default owner, Tenant A
  and Tenant B identities without weakening normal production password policy.

### Upgrade notes

- `v2.0.0` installations may move to `v2.0.1` with `scripts/deploy-release v2.0.1
  --target <target> --upgrade --apply`. The command preserves the selected database
  and persistent files, runs additive migrations, verifies `migrate.php --current`,
  then checks the deployed version and health endpoint.
- This patch adds no migration: the canonical baseline plus three 2.0 migrations
  remain unchanged. It still does not support upgrading a 1.x database to 2.x.

### Release boundaries

- No new public Core package, prebuilt production image, DCS business module or SaaS
  commercial control plane is included.

## [2.0.0] - 2026-08-17

### Security

- External channel bindings are created within the active Tenant context and
  receive an unpredictable callback routing key when first enabled; deterministic
  fresh-install placeholders are never retained for an enabled channel.

### Changed

- Management authentication and authorization now use the native
  Account/Credential/TenantMember/RBAC model exclusively.
- Fresh installations use one canonical application Schema plus the Core
  KernelSchema; post-baseline migrations must be additive.
- Fresh installations bootstrap the initial Tenant owner from explicit
  `ADMIN_INITIAL_EMAIL` and `ADMIN_INITIAL_PASSWORD` inputs; no shared username
  or default credential is shipped.
- All shipped official capabilities are required to enforce Tenant ownership
  and isolation. Multi-tenant behavior is no longer optional compatibility.

### Removed

- The 1.x Admin/Role/Department mapping tables, default-Tenant bootstrap ledger,
  legacy Admin Runtime, and member balance mirror columns.
- In-place database and scaffold upgrades from 1.x. Version 2.0.0 installs only
  into an empty database; historical tags and Release evidence remain unchanged.

## [1.1.5] - 2026-08-15

### Fixed

- The production PHP image now includes the managed
  `server/database/seed-demo-data.php` implementation as the stable
  `peanut-seed-demo-data` command; `scripts/seed-demo-data` remains a
  source-level compatibility wrapper.
- Demo seeding uses unique native PDO placeholders for every prepared statement,
  including separate insert and update timestamps and balance mirrors.

### Changed

- Scaffold `v1.1.9` adds the demo seeder implementation to the managed upgrade
  boundary, so applications created before the demo patch receive it during
  scaffold upgrade without replacing an app-owned compatibility wrapper.
- The release keeps 54 migrations and the existing public Core package versions;
  no prebuilt production image or new public package is published.

## [1.1.4] - 2026-08-15

### Added

- Production demo instances can opt into deterministic, tenant-scoped sample
  categories, articles, member tags and synthetic members with an idempotent
  seed command.
- Workbench support cards show and link the registered documentation and
  support addresses.

### Fixed

- The login page no longer repeats the product name beside the logo.
- Production resource registration now records the documentation domain and
  the Keychain-backed administrator credential reference without storing a
  secret.

## [1.1.3] - 2026-08-15

### Added

- Deterministic application creation now adopts immutable scaffold releases,
  records generation identity and preserves managed/app-owned boundaries.
- Scaffold upgrades provide preflight, apply, verify and recover workflows with
  conflict detection, application-version preservation and append-only evidence.
- Plugin and Module lifecycle support validates immutable locks, module-owned
  migrations, permissions, menus, settings and TenantModule enablement.
- Production deployment, database, application-container and paired-backup
  resources are explicitly registered with fail-closed selectors.

### Security

- Tenant Admin API routes fail closed and inherited role grants remain bounded
  by capabilities already authorized to the acting principal.
- Payment, OAuth and official-account callbacks resolve explicit Tenant-owned
  external bindings instead of falling back to a default Tenant.

### Changed

- The application migration ledger advances from 50 to 54 migrations.
- Generated applications use an independent initial version `0.1.0`; Peanut
  Admin product, scaffold and downstream application versions are distinct.
- Scaffold `v1.1.6` preserves the dual-mode administration bundles from
  `v1.1.5` and aligns the generated legal inventory with all five final locks.
- Scaffold `v1.1.7` reseals the current managed release inventory without
  changing the `v1.1.6` runtime behavior.
- The public runtime dependencies remain fixed at
  `peanut-admin/core@0.1.0-alpha.5` and `@peanut-admin/admin@0.1.0-alpha.5`.

### Upgrade notes

- Require `PEANUT_DEPLOYMENT_TARGET=production` and the registered database
  resource ID before backup, migration or deployment.
- Capture and verify bundled MySQL and `php-storage` as one pair before moving
  the migration ledger from 50 to 54 entries.
- After a new migration begins, image-only rollback is unsafe; recovery requires
  the exact paired backup under an explicit production recovery gate.

### Release boundaries

- The normative artifact is the deterministic source archive attached to the
  annotated `v1.1.3` GitHub Release.
- No prebuilt production image, new public Core package, subscription billing,
  marketplace or cross-instance operations platform is included.

## [1.1.0] - 2026-08-13

### Added

- One release now supports both `standalone` and `multi-tenant` deployment modes.
- Multi-tenant mode includes an isolated PlatformOperator control plane for
  Tenant provision, activation, suspension, first-owner creation and
  TenantModule configuration.
- Tenant sessions support explicit selection and switching, revoke the previous
  context after a switch, and reject new login and existing-session writes after
  suspension.
- Representative SQL, cache/lock, file, task, import/export, audit and diagnostic
  paths now consume trusted Tenant context and fail closed when it is absent.

### Changed

- The public runtime dependencies are uniformly locked to
  `peanut-admin/core@0.1.0-alpha.5` and
  `@peanut-admin/admin@0.1.0-alpha.5` from their public registries.
- Existing `v1.0.0` installations move forward through the migration ledger from
  28 to 50 migrations; fresh standalone and multi-tenant installs use the same
  release and schema history.
- Legacy administrators, RBAC, departments and jobs are mapped into the default
  Tenant, while Article and representative business domains use Tenant-first
  reads, writes and integrity constraints.

### Upgrade notes

- Back up the database and `php-storage` together, build the new images, run
  `php server/database/migrate.php`, and only then switch application traffic.
- Set `DEPLOYMENT_MODE` explicitly to `standalone` or `multi-tenant`. Multi-tenant
  deployments must also provide the documented platform/Tenant identifier HMAC
  keys and initial PlatformOperator inputs.

### Release boundaries

- The normative artifact is the source release at annotated tag `v1.1.0`.
- This release is a stable multi-tenant application scaffold, not a complete
  SaaS commercial control plane: subscriptions, billing, trials, invoices,
  marketplace flows and cross-instance operations remain out of scope.
- No prebuilt PHP/Nginx image or new public core-package version is part of this
  application release.

## [1.0.0] - 2026-08-11

### Added

- A fresh-clone installer with explicit initial administrator credentials and a
  SHA-256 migration ledger covering 28 ordered migrations.
- Production Docker Compose builds for the ThinkPHP backend, Vue management
  client, Nuxt PC client and UniApp H5 client.
- A single configurable Peanut Admin brand source consumed by the backend,
  management client, PC client, UniApp/H5 and the official documentation portal.
- Root proprietary license, third-party notices and an SPDX 2.3 release SBOM.

### Changed

- The management client uses Element Plus and consumes the public
  `@peanut-admin/admin` package without copying core implementation.
- Permission evaluation, transport clients and override registration use the
  two public packages `peanut-admin/core` and `@peanut-admin/admin`; internal
  domain directories are not independent packages.
- Product domains remain application-owned single implementations, including
  member/finance, content/decoration, notification, payment and OAuth/channel
  behavior.

### Release boundaries

- The normative artifact is the source release at annotated tag `v1.0.0`.
- No prebuilt PHP/Nginx image, new core-package version or SaaS implementation is
  part of this release.
- Real SMS, payment and WeChat/OAuth production availability still depends on
  deployment-specific credentials, platform registration and a low-risk smoke.

[2.0.1]: https://github.com/peanut-business/peanut-admin/releases/tag/v2.0.1
[1.1.5]: https://github.com/peanut-business/peanut-admin/releases/tag/v1.1.5
[1.1.4]: https://github.com/peanut-business/peanut-admin/releases/tag/v1.1.4
[1.1.3]: https://github.com/peanut-business/peanut-admin/releases/tag/v1.1.3
[1.1.0]: https://github.com/peanut-business/peanut-admin/releases/tag/v1.1.0
[1.0.0]: https://github.com/peanut-business/peanut-admin/releases/tag/v1.0.0
