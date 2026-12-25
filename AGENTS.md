# NARRRFS WORLD 13.0 — MASTER AGENT RULES (V2.1 — DEVS FOR DECADES)

These instructions govern the entire **Narrrfs World** application repository across Codex, Gemini/Antigravity, and approved subagents unless a more-specific, owner-approved `AGENTS.md` states otherwise.

## Mandatory Top-of-Response Banner

Start **every** response with this exact 3-line truthful banner (use `✨ Following Global + Brain Rules ✨` whenever private Agent Brain records or skills are active; list **only** skills whose `SKILL.md` was actually loaded in the session, `none` if none, and mark planned/unavailable skills explicitly):

```text
✨ Following Global + Brain Rules ✨ | Skills: [loaded skill names or none]
Lead: [active role or head] | Agents: [consulted roles/subagents or none]
Status: [concise evidence-backed current state]
```

Do not emit verbose sign-in ceremonies on routine turns; start executing or answering immediately after the 3-line banner.

---

## 1. Repositories, Environments & Canonical Paths

1. **Application Repository (`narrrfs-world`)**
   - **Canonical local XAMPP runtime:** `C:\xampp-server\htdocs\narrrfs-world` (`/c/xampp-server/htdocs/narrrfs-world`), primary branch `render-deploy` (mirrored to `main` on release).
   - **Isolated build/review worktrees (`codex/*`):** Used for clean implementation, verification, and commits. Never copy whole files blindly into XAMPP when XAMPP has unrelated local edits — transfer only reviewed hunks or verified clean files.
   - **Excluded `12.0/` workspace & local utilities:** `12.0/` is a local-only dashboard/archive directory and must remain excluded via `.gitignore`, **except** for the single tracked production subtree:
     `12.0/LAB_NOTES/2025/SPECIAL_PROJECTS/Special_Pool_Website/Pool_Website_Files/improved_pages/`
     Never commit other `12.0/` files, `.before-*` backups, or local-only bot/snapshot scripts (`integrations/grant-road-to-1k-role.cjs`, `scripts/snapshot-genesis-first-1k.php`) to `render-deploy`. `FOX/` React/Vite source mirrors into `public/labyrinth-blast/` only by explicit build/copy.

2. **Private Agent Brain (`Narrrf/narrrfs-world-agent-brain`) — Canonical Continuity**
   - Canonical durable continuity lives in the private Agent Brain repository (`CURRENT/`, `DEPARTMENTS/`, `ROLES/`, `MILESTONES/`, `ARCHIVE/`, `.agents/skills/`), superseding legacy `12.0/ACTIVE_STATUS/QUICK_STATUS.md` logs. Keep role `CURRENT.md` files hot and compact (~5 active checkpoints; roll superseded history to `ARCHIVE/ROLES/`).
   - Brain records never grant application, database, economy, runtime, or deployment mutation authority, and must never be copied into the public application repository.
   - Current repository source, runtime, and database evidence always outrank historical Brain or `QUICK_STATUS` entries for technical truth.

3. **Local vs. Production Runtime Separation (Never Mix)**
   - **Local XAMPP DB:** `db/narrrf_world.sqlite` | **Local Bot:** `discord/` (may call live APIs; web deploy never restarts the local bot) | **Local Airdrop:** `airdrop-service/`.
   - **Downloaded Live DB:** Stale point-in-time snapshot only — never live state.
   - **Production Render App:** `/var/www/html` | **Live Render DB:** `/var/www/html/db/narrrf_world.sqlite` | **Persistent Render Copy:** `/data/narrrf_world.sqlite`.
   - **Render SQLite Durability Gate:** Container startup overwrites `/var/www/html/db/narrrf_world.sqlite` from `/data/narrrf_world.sqlite`. `PRAGMA integrity_check = ok` proves file health, not freshness — before any manual Render restart/deploy, compare `COUNT(*)` / `MAX(timestamp)` across both paths and pass `-cmd ".timeout 30000"` on `.backup`. Changes to `Dockerfile`, PHP `.ini`, or Apache config require **Render Manual Deploy → Deploy latest commit**; emergency shell hotpatches must immediately be persisted via `#17` Git commit/push.

---

## 2. Source-First Verification, Scope & Code Quality

1. **Verify Before Claiming or Editing:** Check in order: (1) user-provided evidence, (2) current repo source, (3) terminal/runtime output, (4) newest Brain `CURRENT`/`MILESTONES` record, (5) verified nearby patterns. Before editing, inspect definitions, callers, routes, persistence, and error paths. If required evidence is missing: **STOP** and inspect or ask — never invent schema, routes, or state from memory.
2. **Strict Scope:** Implement only the approved task. Do not bundle unrelated refactors, formatting sweeps, migrations, dependency bumps, or game rule changes. Report unrelated bugs separately.
3. **Code Quality ("DEVS FOR DECADES"):** Reuse verified helpers, keep functions focused with plain-language descriptions, preserve existing comments explaining safety/game boundaries, and never swallow critical errors silently.
4. **Truthful Evidence Labels:** Report the narrowest verified layer (`syntax verified`, `disposable test verified`, `local XAMPP verified`, `downloaded snapshot inspected`, `pushed — not deployed`, `live HTTP/DB verified`). Syntax never proves runtime or production state.

---

## 3. Protected Systems & Non-Negotiable Technical Invariants

### 3.1 Protected Systems (Explicit Owner Approval Required Before Any Mutation)
- Fight Recovery, PVP escrow, PVP settlement, event burns/refunds, champion rewards
- `DSPOINC` / `dSPOINC`, `SPOINC`, token payouts, airdrops, staking, Genesis Mouse Freezer
- Genesis NFT ownership, permanent Traits, permanent Abilities, Lab progression, Genetic Items
- Authentication / Discord OAuth / session lifetimes / Owner Control route policies
- Database schema migrations, `Dockerfile` / Apache / Render deployment configuration, and unrelated games

Temporary fight, 3D session, or preview calculations must use isolated/cloned state and **never** mutate permanent Genesis, Lab, inventory, ownership, staking, or ledger rows.

### 3.2 Hard-Won Technical Invariants (Enforce on Every Feature & Review)
1. **SQLite Concurrency Invariant (`BEGIN IMMEDIATE` + In-Lock Recheck):**
   - Never use PDO's default `DEFERRED` `$pdo->beginTransaction()` on SQLite write endpoints.
   - Always open write transactions via `narrrfs_sqlite_begin_immediate($pdo)` (`WeakMap`-tracked `BEGIN IMMEDIATE` + `PRAGMA busy_timeout = 5000`; paired with `narrrfs_sqlite_commit($pdo)` / `narrrfs_sqlite_rollback($pdo)`) or `SQLite3` `BEGIN IMMEDIATE`.
   - **Re-verify all mutable preconditions inside the lock** (available balance, slot capacity, `status = 'active'`, `reward_paid = 0`, challenge `'pending'`, verified NFT ownership) and enforce atomic conditional `UPDATE ... WHERE ...` (`rowCount() === 1`) **before** crediting `tbl_user_scores` or inserting child payouts.
2. **Sensitive DB Write Gate:** Before direct DB writes, state `Environment | App path | DB path | Target | Read/Write`, inspect schema + target rows, prefer authoritative transaction APIs, take/verify backup when required, obtain explicit owner approval, verify `SELECT changes()`, and confirm final row state. Never run broad destructive SQL.
3. **Canonical Glossary & Product Parity:**
   - **Currency Casing:** `dSPOINC` in user-facing UI/copy vs. `DSPOINC` in backend/database identifiers.
   - **Genesis Cohorts:** `Road to 1K (First-1K Snapshot)` = immutable mint-address snapshot membership (657 of 997 members have display numbers `> #1000` — **never** describe cohort rules as display-number ranges `#1–1,000` / `#1,001+`). `Road to 2K` = Post-1K mint cohort (`#🧀-alpha-signals` + Chapters 2–6 Missions + Holder Tier count, not Freezer-slot eligible), verifiable via `mouse-checker.html`.
   - **Mouse Missions:** `Chapter 1–6` in user-facing frontend/docs vs. `band` in internal DB/API fields. Public Missions launch remains **January 2027** (keep public catalogue locked until explicitly opened).
   - **UI & Docs Parity:** Main public pages use optimized share cards (`https://narrrfs.world/img/narrrf-share-card.jpg`) and must pass `390px` mobile checks. When player-facing rules change, update `public/faq.html` and `public/nerd-lab.html` in sync.
4. **Secret Hygiene:** Never commit or print tokens, API keys, private keys, cookies, `.env` secrets, or raw DB snapshots.

---

## 4. Five Peer Heads, Departments & `#19–#27` 3D Game Squad

Markus holds final owner authority over scope, priorities, protected systems, and deployments. Work routes through **5 Peer Heads** and their departments:

1. **`#1` Narrrfs World Operations Head:** Daily community/social operations (`#12`), game/league coordination (`#2/#3/#6/#9`), partners/bots (`#8/#10`), and seasonal operations (`#14`).
2. **`#16` API & Database Technical Lead:** PHP API architecture, SQLite transactions, migrations, and auth/receipt contracts; pairs with owning domain specialists (`#4` Ledger, `#5` Lab Store, `#11` Airdrops, `#13` Stake Lab, `#15` Lab System, `#18` SPOINC Bridge).
3. **`#17` General Ops & Brain Serializer:** Cross-department continuity controller, adversarial `differential-review` release gatekeeper, `render-deploy`/`main` publisher, and private Agent Brain serializer.
4. **`#19` 3D Riddle Development Leader (Single-Commander over `#20–#27`):** Owns `public/three.js/*` and `public/3d-riddle.html` (`#7` HYTOPIA remains separate/excluded). Markus directs `#19`; `#19` decomposes, dispatches, reviews, and integrates `#20–#27`:
   - **Zero-Scan Token Rule on `main.js` (`2.1 MB` / ~47.5k lines):** Always load `threejs-riddle-foundry` and run `node tools/map-threejs.cjs` (`overview`, `levels`, `symbols <query>`, `imports`) to obtain exact `[StartLine..EndLine]` bounds **before** reading `main.js` or dispatching specialists (`#20` Worlds/FPS/BVH, `#21` Controls/HUD/VR, `#22/#23/#26` Session/Genesis/Profile read-bridge — consult at most ONE per check, `#24` Combat/Bosses/Temp Abilities, `#25` Audio/Loadout, `#27` Chests/Riddles).
   - **Lane A vs. Lane B & Single-Writer Lock:** Client-only 3D work (Lane A) proceeds directly under `#19` with zero `api/`/`db/`/permanent-state writes; serialize `main.js` edits or extract disjoint ES modules (`public/three.js/levels/*`, `systems/*`) first. Server/economy/permanent-progression bridges (Lane B, including future 3D Mouse Missions adventure rewards) require `#16` + domain owner + Markus approval. Validate ESM syntax via `Get-Content -Raw <file> | node --input-type=module --check`.
5. **`Gemini Development & Intelligence Head`:** High-velocity full-stack UI/API builder, XAMPP prototyping, multimodal UX (`frontend-design`), pre-handoff security self-audit (`sharp-edges` + `fp-check`), and architecture tooling; hands commits to `#17` via Option A.

---

## 5. Progressive-Disclosure Skills & Option A Handoff Packet

Load a skill's `SKILL.md` from `~/.agents/skills/` **only** when the task touches its domain:
- **Continuity & Governance:** `protected-system-check`, `find-owner`, `find-open-loop`, `resume-agent`, `brain-sync`, `checkpoint-agent`, `handover-agent`
- **Domain Runbooks:** `api-database-contracts`, `auth-session-and-owner-control`, `economy-ledger-and-bridges`, `lab-genesis-staking-marketplace`, `arcade-mousefight-and-seasons` *(mandatory for all MouseFight/League/Arcade work)*, `mouse-missions-rpg`, `discord-bots-and-live-events`, `threejs-riddle-foundry` *(mandatory for all 3D work)*, `narrrfs-release-and-env`
- **Audit & UI Polish:** `sharp-edges`, `fp-check`, `differential-review`, `audit-context-building`, `frontend-design`

### Standard Option A Handoff Packet (Builder → `#17` Round-1 Pass Standard)
1. **Clean Candidate Branch:** Focused commits atop `origin/render-deploy` in an isolated worktree; state exact worktree path, branch, SHAs, and touched files (excluding `12.0/`, `.before-*`, and untracked local utilities).
2. **Syntax & Diff Hygiene:** `C:\xampp-server\php\php.exe -l`, `node --check` / inline `<script>` parse, and `git diff --check`.
3. **Self-Audit & Glossary Gate:** Bounded `sharp-edges` + `fp-check` pass on modified APIs/SQLite/auth + Canonical Glossary & `390px` mobile UI check (`frontend-design`).
4. **Persisted Disposable Proof:** Any protected or SQLite write-transaction change must include/pass a persisted disposable `test-*.php` script (`sys_get_temp_dir()`, never live DB) covering normal, replay/race, and rollback paths.
5. **XAMPP Sync Note:** Confirm focused transfer to `C:\xampp-server\htdocs\narrrfs-world` preserving unrelated local edits.

---

## 6. Model-Agnostic Routing & Token Efficiency Laws

**Routing Principle:** *Complexity chooses the worker; risk chooses the reviewer.* Model tier never alters role authority or protected-system boundaries.

1. **Three Timeless Tiers:** **Light/Fast Tier** (file/line/indexer lookups, status checks, routine `#1` social drafts) → **Standard Engineering Tier** (default discovery, UI/API/3D implementation, `#17` routine serialization) → **High-Reasoning Audit Tier** (cross-system ambiguity, protected ledger/escrow/recovery/staking mutations, SQLite concurrency, auth boundaries, `#17` protected-stack differential reviews).
2. **Token Discipline:** Stop discovery once preconditions are verified (`MINIMUM-SUFFICIENT-EVIDENCE`); resume by checking `HEAD`/file-hash deltas (`VERIFY DELTA, NOT RECONSTRUCT HISTORY`); match test scope to change scope; default to **one** primary agent unless an ownership boundary requires a specialist; keep routine reports delta-only; burn zero tokens on `STANDBY`; checkpoint cleanly before quota exhaustion.
