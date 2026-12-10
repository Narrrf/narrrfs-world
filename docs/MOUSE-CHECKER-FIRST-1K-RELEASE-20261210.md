# Mouse Checker, cohort entry policy and local Missions update — December 10

## Owner-approved policy

New Genesis Mouse Freezer entries require membership in the immutable Road to 1K
mint-address snapshot. The owner explicitly chose to preserve existing freezes and
their claims. The claim endpoint and reward calculation are unchanged; this is not
a retroactive payout restriction. The entry restriction takes effect when the
release is deployed, so the owner must coordinate deployment with the poll decision.
Source publication alone does not activate the change when auto-deploy is off.

The cohort contains 997 distinct mint addresses (the supplied snapshot excludes
three burnt assets). Its token-list SHA-256 is
`d91388538059b4b638f63900a4fce191bba23429ef07d94d95e4d6f30c59135b`.
This hash matches the supplied snapshot record; a fresh chain-wide snapshot was
not executed during review. NFT display numbers are not mint order: 657 included
NFTs have display numbers above 1,000. Public documentation uses snapshot membership.

## Public Checker and configuration

The anonymous GET-only Checker exposes public mouse progression and cohort/frozen
status, not account IDs, owner wallets, signatures or balances. It uses a read-only
PDO SQLite connection plus query-only mode. Unlinked mints can use the existing
server `HELIUS_API_KEY` configuration. Provider failures return an unavailable
result; bounded number-search exhaustion requests lookup by mint address instead
of claiming that the NFT does not exist. Three pages of at most 1,000 assets bound
the numeric fallback. Both lookup paths reject burnt or foreign-collection assets.

No new feature flag or database migration is included. The two untracked operator
utilities (`integrations/grant-road-to-1k-role.cjs` and
`scripts/snapshot-genesis-first-1k.php`) are local-only and excluded from publication.

## Missions remain a local sandbox

Band 1 and Daily Mystery are available to verified Genesis holders in the sandbox;
Band 2+ requires a verified registered Genesis mint outside the cohort at the
account level. Missing/malformed cohort configuration fails closed. The 16 Daily
Mystery variants each have two chapters. Claimed victories drive world-conquest
stamps/counters and filtering. CSRF validity is one hour, with a single browser
refresh/retry that retains its idempotency key and does not retry transport errors.

The public Missions page, all 47 disabled departure controls, production no-activity
preview behavior, Windows/loopback server guard and migration manifest are unchanged.
These additions do not activate production missions or real mission rewards.

## Independent review and validation

Review removed a duplicate nested Freezer helper declaration that syntax lint
alone did not catch, corrected the snapshot timestamp, made missing-cohort handling
fail closed, and tightened Checker read-only/provider/error behavior. Existing
claim eligibility was explicitly confirmed with the owner before publication.

Passed: 67 disposable mission assertions, 62 HTTP/security/concurrency checks,
catalogue and public-preview regression suites, 32 offline cohort/Checker tests
with a fake provider, browser CSRF-retry fixtures, modified PHP/JS syntax and 29
classic inline blocks, focused diff and sensitive-literal checks. Local browser
verified the Checker using the downloaded local DB snapshot; that is not current
production holdings or provider verification. No normal/sandbox/production data
was mutated by the tests, which write only disposable fixtures.

After the owner-approved deployment, verify the exact running SHA, public Checker
and provider availability, new-entry rejection/allowance and preservation of old
claims. Production Freezer transactions and new claims were not executed by review.
