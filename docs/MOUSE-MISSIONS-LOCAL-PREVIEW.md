# Mouse Missions local prototype — 2026-12-05

## Runtime and source

- Candidate: `C:\Users\Max\narrrfs-mouse-missions-preview-20261205`
- Branch: `codex/mouse-missions-preview-20261205`, based on `d95eac3c`.
- Apache source: `C:\xampp-server\htdocs\narrrfs-world` (focused transfer; other dirty work preserved).
- Normal DB: `C:\xampp-server\htdocs\narrrfs-world\db\narrrf_world.sqlite` — read only during preparation.
- Preview DB: `C:\Users\Max\narrrfs-missions-sandbox-20261205\preview-v1.sqlite`.
- Local settings: `C:\xampp-server\mouse-missions-preview.php`, outside document root.
- No bot process, production API, Render flag or remote branch was changed.

The preview copies local holder and catalog data. It is not a current production
database. All mission costs, grants, audit rows and locks affect that copy only.
Consequently normal local/live MouseFight does not see preview locks. Guard
behaviour is exercised against the shared disposable database by automated tests.

## Local test

1. Open `http://localhost/public/mouse-missions.html?demo=1` for the synthetic practice crew.
2. Select an active destination, choose 1–5 mice and optionally squad equipment.
3. Review the background bonus and price, then depart.
4. Use **Complete now · sandbox test**, open the chapter reports and claim.
5. Send another crew and recall it. Confirm the configured fee and zero rewards.
6. Open `http://localhost/public/mouse-missions.html` while signed in to see a
   separate sandbox copy of your own named mice and inventories.
7. Open `http://localhost/owner-control/v1/index.php` with a current owner session,
   then **Mouse Missions · LOCAL ALPHA → Open capability**. This opens
   `http://localhost/owner-control/v1/mouse-missions.php`. Select a background,
   edit enemies/stories/costs/loot, then save. The index omits the entry link when
   the local preview guard fails; the Foundry separately enforces the same guard.
8. Upload PNG/JPEG/WebP scenery or import a JSON array of 1–8 encounter chapters.
   Activate the sandbox level and verify it appears for new departures.

No Apache restart is required. Invalid/expired owner sessions use existing
Discord login; the preview does not relax authorization. Synthetic sessions used
by HTTP tests are isolated in temporary directories, never Apache's session store.

## Contract

Named verified Genesis crew members are snapshotted at departure. Lab changes do
not alter a travelling crew. User-owned equipment supports the squad once per
selected quantity. Genetic items being upgraded, listed or used by an active
fight are unavailable. Store quantities and Genetic instances stay reserved
until recall, ownership failure or successful reward claim.

Server tactical engine v1 uses bounded Trait/Ability/equipment contributions,
one capped matching-background bonus, private random rolls, and ambush/guard/
enrage enemies. Story chapters describe those recorded outcomes. All later
reports and rewards use the stored departure configuration. There is no live
LLM deciding financial outcomes.

Entry, recall and reward ledger entries have paired score adjustments. Catalog
rewards grant inventory vouchers/Genetic instances, never external assets. A
claim is atomic: unavailable catalog or audit failure rolls back every grant.
Same-key same-payload retries replay; changed payloads conflict. A paid recall
returns no loot. Defeat scales dSPOINC and each item probability. Ownership
changes recorded in the sandbox fail the whole crew, including transfers back.

Each level has a bounded dSPOINC budget and departure cap. Item rows have bounded
quantities and independent probabilities, not infinite external fulfillment.
Current sample balance and combat rules are for testing, not approved economics.

## Verification

Verified in this preparation:

- 51 service assertions passed on disposable data.
- 57 HTTP/security/concurrency checks passed, including separate six-process
  departure and claim races; valid PNG upload and invalid SVG rejection passed.
- Twelve existing auth/session/OAuth/canary/bug-tracker regression scripts passed.
- PHP lint, JavaScript syntax and tracked focused diff checks passed.
- Apache browser practice crew: five mice departed, three battle reports were
  displayed, and a 2,946 sandbox dSPOINC claim updated journal and balance.
- Normal DB has zero mission tables and zero synthetic practice users.
- Normal owner browser session was signed out; owner browser acceptance remains
  pending, while synthetic-session HTTP authorization and saves passed.

Use the prepared sandbox as a read-only source; both suites make disposable copies:

```powershell
$env:NARRRFS_TEST_DB_SOURCE='C:\Users\Max\narrrfs-missions-sandbox-20261205\preview-v1.sqlite'
C:\xampp-server\php\php.exe .\test-mouse-missions-v1.php
python .\test-mouse-missions-http-v1.py
Remove-Item Env:NARRRFS_TEST_DB_SOURCE
```

Also run PHP lint, Node syntax checks, focused diff checks and the twelve existing
auth/session/OAuth/canary/bug-tracker regression scripts. The HTTP suite covers
owner/non-owner/anonymous authorization, scoped one-time CSRF, configuration
versions, uploads, player writes, and six-process departure and claim races.

## Release boundaries

This is deliberately **local only**, not a deployable live-reward release:

- Runtime requires Windows, loopback and an external preview config; Render
  cannot enable it with an environment flag.
- `20261205_mouse_missions_preview_v1.sql` is not in the production manifest.
  SQL and Python test files match existing ignore rules and must be explicitly
  included when a scoped candidate commit is later prepared.
- Mice/Genetic/Store reservation guards must be integrated and tested against
  every current League/Event/PVP writer and inventory consumer on the shared DB
  before activation. Existing fight snapshots cannot reuse reserved support.
- A reliable chain transfer watcher/history source is required. Local ownership
  cache checks cannot detect a transfer out-and-back that was never recorded.
- Original collection background layers were not located. Forty-seven verified
  background names are imported; three illustrative missions are active only
  in the sandbox. Remaining locations are editable drafts with placeholder art.
- Discord entry panel and bot startup integration remain pending. A narrow
  preview outbox endpoint and optional tracked notifier adapter are now prepared;
  no real bot hook was installed and no real messages were sent.
- Live entry/reward balancing, item scarcity, cancellation operations, migration
  registration, deployed persistence verification, deployment gates and operational review
  are required before production. No release authorization is implied.
- Owner Foundry browser save and mobile device QA remain owner acceptance steps.

Preserve departure snapshots and receipts when extending this candidate. Do not
replace it with a new engine or reuse PVP settlement/Recovery for PvE expeditions.

## Return notifications and Hall of Glory extension

- Artwork selection no longer uploads immediately. Choose a file, click
  **Upload artwork**, wait for success, then **Save level revision**.
- Holder stats show expeditions, victories, defeats, travelling crews, claims,
  recalls, paid dSPOINC and spendable sandbox balance. The community section
  shows aggregate returns/participants/rewards and eight recent victorious
  named crews; it does not expose account IDs, wallets or unclaimed amounts.
- A separate sandbox migration creates a durable notification outbox. The
  pre-extension backup is `preview-v1.pre-notifications.sqlite` alongside the
  preview database. User-tested sandbox missions and catalog edits were retained.
- The notifier polls once a minute when explicitly started, so a player need
  not leave the website open. Discovery, leases, retries, expiry and acknowledgements
  are durable. Personal and public delivery targets have independent receipts.
- Personal notifications cover victories, defeat, recall and recorded transfer
  failure. Glory notifications cover victorious returns. Messages clearly
  distinguish adventure return from rewards credited by an actual claim.
- Closed DMs are recorded as delivery failures. They never prevent a glory
  announcement, release reservations or alter reward transactions.
- Sending is at-least-once. A reclaim scans up to 100 recent bot messages for
  the unique return footer before resending. Missing history permission fails
  closed to retry. This is mitigation, not cross-system exactly-once proof.
- `integrations/mouse-missions-discord.cjs` exports `createTransport`,
  `buildMessage`, `tick` and `start`. Importing it has no side effects; `start`
  defaults off. No local ignored `discord/index.js` was edited.
- Backend gate: `NARRRFS_MOUSE_MISSIONS_NOTIFICATIONS_ENABLED=1` plus a dedicated
  `NARRRFS_MOUSE_MISSIONS_OUTBOX_SECRET` (32–128 URL-safe characters). These
  variables were set only in isolated HTTP tests, never Apache or Render.
- Owner-created glory channel: `1578587560198799451`. The tracked
  `integrations/mouse-missions-discord-config.cjs` exports `fromEnvironment()`
  with this channel as its default. Notifier, personal and glory flags all
  remain OFF unless separately set to `true`: `MOUSE_MISSIONS_NOTIFIER_ENABLED`,
  `MOUSE_MISSIONS_PERSONAL_NOTIFICATIONS_ENABLED`, `MOUSE_MISSIONS_GLORY_ENABLED`.
  Optional overrides: `MOUSE_MISSIONS_GLORY_CHANNEL_ID` and
  `MOUSE_MISSIONS_BASE_URL`. No bot environment file was changed.
- Future startup wiring supplies `fromEnvironment()` to the adapter's `start`
  along with a transport created for the approved outbox endpoint and secret.
  The bot needs channel visibility, message history, send and embed permissions.
  Channel creation alone does not start delivery or activate backend routes.
- The existing Windows/loopback preview guard still prevents live deployment.
  Channel creation, bot startup wiring, bot restart and live delivery verification
  require the later coordinated release step.

Extension tests: 23 notification/statistics assertions, 18 mocked Discord checks,
and the expanded 57-check HTTP/security/concurrency suite pass. The original
51-assertion service suite also passes. No Discord connection was used.

## Durable mission artwork

- Local uploads remain in `public/img/mouse-missions/uploads/` below the canonical
  XAMPP checkout; existing user-uploaded artwork is preserved and excluded from
  this source commit. Choosing artwork requires **Upload artwork**, then **Save
  level revision** to attach the resulting URL to a mission.
- Docker flattens `public/`. Both startup entry scripts call the same idempotent
  `scripts/setup-mouse-missions-media.sh`, preparing
  `/var/www/html/img/mouse-missions -> /data/img/mouse-missions`.
  Uploaded files live in `/data/img/mouse-missions/uploads/`; URLs stay
  `/img/mouse-missions/uploads/<generated-name>.<extension>`.
- Existing directories are copied without overwriting conflicting disk files,
  then retained as a sibling `mouse-missions.pre-persistence.*` backup. Conflicts
  and unexpected links fail startup for review. No database or gate changes.
- Linux uploads refuse an absent/incorrect persistence link or unwritable upload
  directory; there is no ephemeral fallback. Windows retains the XAMPP path.
- Bash syntax checks and ten disposable filesystem checks passed using Git Bash
  native symlinks (`MSYS=winsymlinks:nativestrict`): first setup, repeated setup,
  write-through persistence, existing uploads, conflict preservation, foreign
  link rejection and root-path rejection. No real `/data` was touched.
- Production Linux upload execution, actual Render startup and survival across
  a deployment remain unverified. Confirm the link, permissions and a disposable
  artwork upload during the separately approved deployment. Never copy a local
  sandbox database or uploaded test fixtures into production.

## Publishing the alpha and preparing a later deploy

- Publishing this branch stores the local alpha in the application release
  history. It does not authorize or enable live missions. Windows/loopback
  checks remain enforced on every mission endpoint and the Foundry entry link.
- No new Render variables are required for this alpha. Do not enable
  `NARRRFS_OWNER_MOUSE_MISSIONS_ENABLED` or
  `NARRRFS_MOUSE_MISSIONS_NOTIFICATIONS_ENABLED`, provision an outbox secret, or
  enable the bot notifier as part of this deployment. Flags cannot remove the
  local-only guard. Existing unrelated feature settings remain unchanged.
- No production mission migration runs: both alpha SQL files remain outside
  the production manifest. Never copy the preview database into Render.
- Immediately before a separately approved deployment, obtain a fresh verified
  runtime backup, compare runtime/persistent database freshness, confirm disk
  space and verify the existing shutdown publication mechanism. A previous
  day's backup or integrity-only check is not sufficient evidence of freshness.
- Use Render **Manual Deploy → Deploy latest commit** to build the published
  revision. A service restart alone does not build newly pushed source.
- After deployment, verify the exact running SHA, normal service health, owner
  index and unchanged live features. Verify
  `/var/www/html/img/mouse-missions` resolves to `/data/img/mouse-missions` and
  the uploads directory exists with web-user write access. Linux mission routes
  must still reject preview use. No live mission, reward or Discord test is
  included in this alpha deployment.
