# Mouse Missions RPG V1 — locked public release

This release integrates the Gemini local RPG prototype and the public Foundry
details/activity preview. Public departures remain closed for the planned January
2027 launch. There is no automatic date activation, new production environment
variable, or production migration in this release.

## Public and sandbox boundaries

- The public catalogue has all 47 destinations, draft requirements/reward ranges,
  and a Band 1–6 filter. The published distribution is 8/9/9/8/7/6 destinations.
- All 47 departure buttons remain disabled. The public GET endpoint serves a
  minimized static configuration snapshot on Render, with `activity_mode=not_open`
  and no database access or sandbox activity disclosure.
- Gameplay, rewards, Daily Mystery, Foundry editing and notification APIs retain
  the existing Windows/loopback/external-sandbox guard. The separate static sandbox
  HTML is not itself an authorization boundary; the server rejects production
  hosts/platforms regardless of client controls.
- Both `20261205_mouse_missions_*.sql` migration files remain excluded from the
  migration manifest. Existing source/data persistence configuration is unchanged.
- Lab navigation selects the local sandbox only on localhost, otherwise the public
  locked catalogue. Nerd Lab documents the proposed RPG system.

The engine adds weighted traits, trained abilities, curated equipment, qualified
crew requirements, tactical encounters, immutable departure configuration,
deterministic stories/results, a local Daily Mystery quest and simulation presets.
Calibration is an explicit CLI-only operator tool. These sandbox features are not
approved production ownership, reservation, reward or Discord delivery workflows.

## Integration corrections and validation

The owner simulator now uses the existing owner POST/Origin/CSRF policy before
read-only computation. Its former routing fell through to the catalogue reader.
The HTTP suite initializes its own starter mission in a disposable copy so a
calibrated Band-6 source destination cannot invalidate authorization/race tests.
Catalogue tests include filtering before asynchronous Band data arrives.

Passed: 62 engine assertions; 60 HTTP/security/concurrency checks including the
six-process departure/claim races and guarded simulation; catalogue and public
projection/privacy/read-only suites; changed PHP/JS and inline script syntax;
focused diff and sensitive-literal scan. Local Apache browser verified Band 1 and
Band 6 counts, draft values and all 47 locked entries. Tests mutate disposable
copies only; export reads the explicit calibrated sandbox without changing it.

The local ignored Discord bot already contains a navigation-only Link button to
`https://narrrfs.world/mouse-missions.html`. Bot source remains local and excluded
from this publication. No bot restart, message publication or command deployment
is performed by the application release.

Production deployment, exact running revision, production browser checks and CI
are separate evidence. Before deployment, confirm the current authoritative
runtime backup and persistent SQLite publication. Production gameplay needs a
separate reviewed rollout; changing a public button or date never enables it.
