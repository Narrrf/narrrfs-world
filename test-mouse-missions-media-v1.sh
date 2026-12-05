#!/usr/bin/env bash
# POSIX filesystem fixture. Never invokes start.sh or touches real /data.
set -euo pipefail
script_root=$(cd -- "$(dirname -- "$0")" && pwd -P)
helper="$script_root/scripts/setup-mouse-missions-media.sh"
parent=$(cd -- "${TMPDIR:-/tmp}" && pwd -P)
fixture=$(mktemp -d "$parent/mouse-missions-media.XXXXXX")
case "$fixture" in "$parent"/mouse-missions-media.*) ;; *) echo 'Unsafe test directory' >&2; exit 1;; esac
trap 'rm -rf -- "$fixture"' EXIT
checks=0
check() { if ! "$@"; then echo "FAIL: $*" >&2; exit 1; fi; checks=$((checks+1)); }

mkdir -p "$fixture/web" "$fixture/data"
bash "$helper" "$fixture/web" "$fixture/data" >/dev/null
check test -L "$fixture/web/img/mouse-missions"
printf 'persistent-fixture' > "$fixture/web/img/mouse-missions/uploads/a.png"
check grep -q persistent-fixture "$fixture/data/img/mouse-missions/uploads/a.png"
bash "$helper" "$fixture/web" "$fixture/data" >/dev/null
check grep -q persistent-fixture "$fixture/web/img/mouse-missions/uploads/a.png"

mkdir -p "$fixture/web2/img/mouse-missions/uploads" "$fixture/data2"
printf 'existing-upload' > "$fixture/web2/img/mouse-missions/uploads/b.png"
bash "$helper" "$fixture/web2" "$fixture/data2" >/dev/null
check test -L "$fixture/web2/img/mouse-missions"
check grep -q existing-upload "$fixture/data2/img/mouse-missions/uploads/b.png"
check test "$(find "$fixture/web2/img" -maxdepth 1 -name 'mouse-missions.pre-persistence.*' -type d | wc -l)" -eq 1

mkdir -p "$fixture/web3/img/mouse-missions/uploads" "$fixture/data3/img/mouse-missions/uploads"
printf 'web-copy' > "$fixture/web3/img/mouse-missions/uploads/c.png"
printf 'data-copy' > "$fixture/data3/img/mouse-missions/uploads/c.png"
if bash "$helper" "$fixture/web3" "$fixture/data3" >/dev/null 2>&1; then echo 'FAIL: conflicting data overwritten' >&2;exit 1;fi
check grep -q web-copy "$fixture/web3/img/mouse-missions/uploads/c.png"
check grep -q data-copy "$fixture/data3/img/mouse-missions/uploads/c.png"

mkdir -p "$fixture/web4/img" "$fixture/data4" "$fixture/elsewhere"
ln -s "$fixture/elsewhere" "$fixture/web4/img/mouse-missions"
if bash "$helper" "$fixture/web4" "$fixture/data4" >/dev/null 2>&1; then echo 'FAIL: foreign symlink replaced' >&2;exit 1;fi
check test "$(readlink -f "$fixture/web4/img/mouse-missions")" = "$fixture/elsewhere"
if bash "$helper" / "$fixture/data" >/dev/null 2>&1; then echo 'FAIL: filesystem root accepted' >&2;exit 1;fi
checks=$((checks+1))
echo "PASS Mouse Missions artwork persistence: $checks checks. Disposable filesystem only."
