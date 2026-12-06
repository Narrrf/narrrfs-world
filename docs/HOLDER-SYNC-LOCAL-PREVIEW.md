# Holder synchronization — local report-only prototype

- Application worktree: `C:\Users\Max\narrrfs-mouse-missions-preview-20261205`.
- Apache source: `C:\xampp-server\htdocs\narrrfs-world`. The existing Profile
  and Stake Lab verification flows are unchanged.
- Preview DB: `C:\Users\Max\narrrfs-missions-sandbox-20261205\preview-v1.sqlite`;
  normal XAMPP and production databases are not used by the new write path.
- Sandbox snapshots made before schema changes: `preview-v1.pre-holder-sync.sqlite`
  and `preview-v1.pre-holder-assurance.sqlite`, alongside the preview database.
- The local PHP CLI has sodium enabled in `C:\xampp-server\php\php.ini`;
  the backup is `source-backups\php.before-holder-sodium.ini` under the sandbox.
  Apache also loads the sodium DLL from the local XAMPP configuration.

## Owner test

1. Sign in to localhost with Discord and open
   `http://localhost/public/holder-sync-preview.html`.
2. Connect Phantom or Solflare, sign the new nonce-bound message, and choose
   **Check current holdings**. The result is recorded in the sandbox only.
3. In `http://localhost/owner-control/v1/player-profiles.php`, load that member.
   The local-preview section shows their new wallet links and last scan status.
4. An unavailable or incomplete Helius scan is `unknown`, never zero. Helius
   grouping without an explicit verification flag is labeled `provider_reported`;
   it is not sufficient evidence for role changes or mission eligibility.

No existing wallet bindings are imported as trusted: a holder must complete a
fresh challenge in this prototype. Ledger memo signing in this new screen is not
yet implemented; the existing Profile verification remains available.

## Local bot boundary

`discord/commands/sync-holders.js` is deliberately local-only and Git-ignored.
It is gated by `NARRRFS_HOLDER_SYNC_PREVIEW_ENABLED=1`, restricted to guild
members with Manage Server, and invokes a fixed local CLI path against exactly
the sandbox database. A single-member scan uses newly proved wallets. The
all-member dry run compares the local snapshot with Discord members and writes a
private local report; legacy unproved links and ambiguous shared wallets are
explicitly marked. The user tested the registered command against Discord;
dry-run-off remains unavailable and no roles are changed.
Do not run the existing broad `deploy-commands.js` merely to register this one
command; its source replaces command collections.

## Remaining before release

The seven-day scheduler, manual exceptions, durable role reconciliation,
Ledger proof on the new path, mission departure/claim integration, current
ownership trust policy, production migration and independent security review
remain incomplete. The old verification placeholder remains unchanged. Do not
publish, enable or describe this prototype as live verification.
