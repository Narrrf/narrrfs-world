# Public mission catalogue

The public `mouse-missions.html` is a static, anonymous catalogue of all 47
Genesis background destinations. It includes the existing responsive artwork,
short preview lore, search and destination filtering. All departure buttons are
disabled. January 2027 is an announced opening window, not an automatic launch.
Prices, difficulty, encounters and rewards remain subject to configuration.

The catalogue makes no mission API requests and needs no database migration or
new environment variables. The existing Windows/loopback backend guard remains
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
