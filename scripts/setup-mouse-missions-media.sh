#!/usr/bin/env bash
# Durable mission artwork only. No database or application gate is changed.
# Defaults are Render paths; tests must pass two explicit temporary root dirs.
set -euo pipefail

if [[ $# -ne 0 && $# -ne 2 ]]; then
  echo 'Usage: setup-mouse-missions-media.sh [web-root data-root]' >&2
  exit 2
fi
web_root=$(cd -- "${1:-/var/www/html}" && pwd -P)
data_root=$(cd -- "${2:-/data}" && pwd -P)
if [[ "$web_root" == / || "$data_root" == / || "$web_root" == "$data_root" ]]; then
  echo 'Unsafe mission media roots; refusing filesystem changes.' >&2
  exit 1
fi

web="$web_root/img/mouse-missions"
persistent="$data_root/img/mouse-missions"
for path in "$web_root/img" "$data_root/img" "$persistent" "$persistent/uploads"; do
  if [[ -L "$path" ]]; then
    echo 'Unexpected symlink in artwork parent/data directories; preserved unchanged.' >&2
    exit 1
  fi
done
mkdir -p -- "$web_root/img" "$persistent/uploads"

if [[ -L "$web" ]]; then
  if [[ "$(readlink -f -- "$web")" != "$(cd -- "$persistent" && pwd -P)" ]]; then
    echo 'Mission artwork symlink points elsewhere; preserved unchanged.' >&2
    exit 1
  fi
elif [[ -e "$web" ]]; then
  # Never discard an ephemeral upload or overwrite a disk asset. A bounded
  # sibling backup is retained after adopting an existing directory.
  if [[ ! -d "$web" || "$(readlink -f -- "$web")" != "$web" ]]; then
    echo 'Unexpected mission artwork path; refusing replacement.' >&2
    exit 1
  fi
  if [[ -n "$(find "$web" -type l -print -quit)" ]]; then
    echo 'Nested symlink in mission artwork; manual review required.' >&2
    exit 1
  fi
  while IFS= read -r -d '' file; do
    relative="${file#"$web/"}"
    target="$persistent/$relative"
    if [[ -e "$target" ]] && ! cmp -s -- "$file" "$target"; then
      echo 'Conflicting mission artwork exists on disk; both copies preserved.' >&2
      exit 1
    fi
  done < <(find "$web" -type f -print0)
  cp -an -- "$web/." "$persistent/"
  backup="$web.pre-persistence.$(date -u +%Y%m%dT%H%M%SZ).$$"
  [[ ! -e "$backup" && ! -L "$backup" ]]
  # Exact source and sibling destination are constrained to the named web root.
  mv -- "$web" "$backup"
  if ! ln -s -- "$persistent" "$web"; then
    if [[ ! -e "$web" && ! -L "$web" ]]; then mv -- "$backup" "$web"; fi
    echo 'Could not link mission artwork; original directory restored/preserved.' >&2
    exit 1
  fi
  echo "Preserved previous mission artwork directory: $backup"
else
  ln -s -- "$persistent" "$web"
fi

[[ -L "$web" && -d "$web/uploads" ]]
chmod 775 -- "$persistent" "$persistent/uploads"
if [[ $(id -u) -eq 0 ]]; then
  chown www-data:www-data "$persistent" "$persistent/uploads"
  chown -h www-data:www-data "$web"
fi
echo 'Mission artwork persistence ready: img/mouse-missions -> persistent data disk.'
