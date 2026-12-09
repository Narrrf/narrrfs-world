# Public mission catalogue

The public `mouse-missions.html` is a static, anonymous catalogue of all 47
Genesis background destinations. It includes the existing responsive artwork,
short preview lore, search and destination filtering. All departure buttons are
disabled. January 2027 is an announced opening window, not an automatic launch.
Prices, difficulty, encounters and rewards remain subject to configuration.

The catalogue makes no gameplay API requests and needs no database migration or
new environment variables. A separate GET-only public preview endpoint supplies
minimized configuration details. The existing Windows/loopback backend guard remains
unchanged; hiding buttons is not the security boundary.

The previous playable sandbox is preserved at `mouse-missions-sandbox.html`.
The local Mission Foundry now links to it. On XAMPP, use:

- `http://localhost/public/mouse-missions.html` for the public catalogue.
- `http://localhost/public/mouse-missions-sandbox.html` for the existing sandbox.
- `http://localhost/owner-control/v1/mouse-missions.php` for the local Foundry.

Focused validation: `node test-mouse-missions-catalogue-v1.cjs` checks exact
background coverage, both artwork sizes, disabled entry controls, filtering,
empty/reset behavior, absence of API calls and preservation of the backend guard.
Local Apache browser checks passed for desktop and narrow mobile layouts.

Next: configure encounter lore and balance, then complete and test production
ownership, reservations, rewards, notifications and backend rollout gates before
any real mission activation. The catalogue does not enable these systems.

## Foundry details and activity preview — December 9

Cards now display draft difficulty, crew size, duration, entry price, base victory
reward range, entry/recommended power, training requirements and possible item drops.
Unknown configuration remains explicitly unset; draft numbers are not promises.

`api/user/mouse-missions-catalogue.php` reads the existing external sandbox on
Windows/loopback only, through SQLite's read-only handle and query-only pragma.
The local activity panel shows up to eight terminal returns, labels sandbox rewards,
and displays awards only from claimed records. It excludes travelling, future,
recalled and ownership-failed runs. Account IDs, wallets, NFT IDs, private loadouts,
combat seeds, budgets and unclaimed reward values are excluded.

On Render, this endpoint never opens a database: it serves the reviewed public
configuration snapshot and an explicit not-open activity state. Connecting actual
production activity belongs to the later gated gameplay rollout; a populated local
sandbox is never presented as live activity. Local read failures remain errors.

After reviewing new Foundry settings, regenerate the committed preview with:
`php scripts/export-mouse-missions-public-preview.php <explicit-isolated-sandbox-path>`.
The exporter writes only `api/config/mouse-missions-public-preview.php`; no accounts
or activity are exported. The snapshot is independent of Gemini's engine changes.
