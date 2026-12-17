# Property generic code and synthetic application checks

The generic code in this public repository is MIT licensed. Dependency and
asset licenses remain separate; see `THIRD_PARTY_NOTICES.md` in the generic module.
This is **not** the complete operating Property website or a production release.
Private policies, account routing, operating ledgers, templates, credentials,
original media, and the original private history are not included.

## Two independent checks

- The existing root catalogue preview remains a read-only synthetic application.
  Its existing hosted CI and offline list/detail checks remain intact.
- `packages/generic-application` contains the reviewed generic application slice:
  resource forms, six generic staff pages, synthetic scheduler/Buffer adapters,
  local media and signed-preview checks. Its own hosted CI installs public
  locked dependencies, builds assets, then blocks network access for application
  execution. No real issues, social posts, or provider requests are sent.

The synthetic adapters deliberately do not implement private operating policy.
Passing this public job is **not** evidence that the complete private application
was built or that live weekly/monthly schedules and third-party delivery work.
Four operational pages and six operating command branches remain private.

## CI boundary

The existing private-build boundary workflow is unchanged. The private job must
remain skipped on a public PR; the public isolation assertion checks that result.
The new generic job uses only a GitHub-hosted runner with read-only contents,
no inherited secrets, OIDC, deployment environment, self-hosted access or uploads.
No deployment or production activation is authorized by these changes.

## Local dependency retrieval versus execution

Root preview: install its locked dependencies without plugins/scripts, then use
the existing `scripts/source-preview-smoke-linux.sh` or macOS equivalent.

Generic slice: install Composer/npm dependencies within `packages/generic-application`
with plugins/scripts disabled. `build/build-assets.mjs` writes only to a supplied
empty generated-assets directory; `build/ci-linux.sh` executes the checks on Linux
with network isolation and a read-only module. Runtime data is synthetic SQLite,
temporary local storage, and fake integration transports only.
