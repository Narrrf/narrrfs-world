# Genesis cohort role follow-up

Superseding owner-approved follow-up: when the proved-link table is absent or
has no rows for the user, website cohort sync may use distinct wallets from
`tbl_nft_ownership` where the user matches, `LOWER(collection)='genesis'` and
`is_verified=1`. Shared wallets in either source remain rejected. Existing proof
rows take precedence; invalid proof rows do not downgrade to fallback. Results
label this path `verified_nft_ownership`, not cryptographic proof. Fresh complete
provider checks, cohort integrity checks and add-only website behavior remain.
The saved association set is still captured before snapshot writes; a first-time
user with no existing associations may need another verification after saving.
The owner reports a matching Render hotpatch; its exact runtime source and role
outcomes were not independently inspected. New validation: 27 disposable cohort
checks, 32 offline Checker assertions, 10-page metadata checks and 16 inline JS
blocks. The lightweight share JPEG is 512×512 and 73,969 bytes. No deploy performed.

Candidate: `d9ddc5a1..cf570b64`, after published `638755bf`.

- Mouse Checker clarifies that an NFT mint/token address is not a wallet address; cohort eligibility uses the snapshot, never the displayed NFT number.
- Road to 1k: `1580327799045230592`; Road to 2K: `1581085815830741074`.
- Review correction: website cohort additions require existing durable `message_ed25519` wallet links and complete fresh provider observations across the proved wallet set. Browser-supplied NFT rows cannot authorize these new roles. Missing proof schema, ambiguous/changed links, bad cohort data or provider failure leave roles unchanged; they do not prevent the existing scan-save flow.
- Website zero counts do not remove roles. The separately operated local bot retains audited removals after independent observations and the existing seven-day grace period. Legacy registered wallet associations are accepted only in that owner-approved bot policy, not as website wallet proof.
- Cohort snapshot digest and 997-mint membership are checked before classification. Burnt assets are excluded. Explicitly unverified collection grouping remains unknown; absent grouping-proof fields retain the honest `provider_reported` label under the existing provider policy.
- Local-only bot review also rejects missing/inconsistent cohort counts instead of substituting zero. Its four runtime files are not included in the application release. No bot restart, live role action or DM was performed during this review.

Validation: 17 disposable cohort-role checks; 32 offline cohort/Checker assertions; holder scan (10), provider transport (6), and role proposal (15) checks; registered-wallet inventory and local planner fixtures; PHP/JS syntax and focused diff/secret checks. No live provider/Discord validation was run.

Public Missions remain locked for 2027; no migration, Freezer, staking, economy, auth/signing implementation, FOX, or deployment configuration change is included. The two untracked role-grant/snapshot utilities remain excluded.

Deployment follow-up: verify provider configuration and the proved-link schema before expecting website cohort additions. Existing legacy holders can use the approved local bot workflow. A website deployment does not reload the local bot; that requires a separately approved restart. Verify actual additions/removals/audit results after activation. The pre-existing legacy snapshot persistence and message-verification implementation were not redesigned in this bounded release.
