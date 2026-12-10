#!/usr/bin/env bash
# Refuses to let a test report leave the runner with an API key in it.
#
#   scan-report-for-keys.sh <report dir or file>...
#
# Looks for anything shaped like a Mollie key, and for the exact values listed
# one per line in SECRET_VALUES. Reports are zips of zips, so everything is
# unpacked into a scratch copy first: a plain grep sees nothing inside them.
# An archive that cannot be unpacked counts as a hit. On a hit every target is
# deleted and the exit code is 1. Any other failure deletes them too: a report
# that was not fully scanned must not be uploaded.
set -euo pipefail

[ "$#" -gt 0 ] || { echo "usage: scan-report-for-keys.sh <report dir or file>..."; exit 2; }

targets=()
scratch=""
cleanup() {
  local status=$?
  [ -z "$scratch" ] || rm -rf "$scratch"
  if [ "$status" -ne 0 ] && [ "${#targets[@]}" -gt 0 ]; then
    rm -rf "${targets[@]}"
  fi
}
trap cleanup EXIT

scratch="$(mktemp -d)"
work="$scratch/report"
hits="$scratch/hits"
mkdir "$work"
: > "$hits"

for target in "$@"; do
  if [ ! -e "$target" ]; then
    echo "Nothing to scan at $target."
    continue
  fi
  targets+=("$target")
  mkdir -p "$work/${#targets[@]}"
  cp -R "$target" "$work/${#targets[@]}/"
done
[ "${#targets[@]}" -gt 0 ] || exit 0

# Anything that cannot be unpacked cannot be scanned, so it blocks the report.
for _ in 1 2 3 4 5 6; do
  [ -n "$(find "$work" -type f -name '*.zip' -print -quit)" ] || break
  find "$work" -type f -name '*.zip' -print0 | while IFS= read -r -d '' archive; do
    mkdir -p "$archive.d"
    unzip -qq -o "$archive" -d "$archive.d" > /dev/null 2>&1 \
      || printf 'an archive that could not be unpacked: %s\n' "${archive#"$work"/*/}" >> "$hits"
    rm -f "$archive"
  done
done
if [ -n "$(find "$work" -type f -name '*.zip' -print -quit)" ]; then
  echo 'archives nested deeper than the scan unpacks' >> "$hits"
fi

# A key is test_/live_ plus 30 or more letters and digits. Only an underscore
# in front rules it out (sk_test_ is another provider's key): in a report a key
# can follow an escaped newline (\n) or a percent code (%3D). A body built from
# two or three distinct characters is one of the suite's own placeholders.
{ grep -raEo '(^|[^_])(test|live)_[A-Za-z0-9]{30,}' "$work" || true; } \
  | sort -u | while IFS= read -r line; do
      file="${line%%:*}"
      key="$(printf '%s' "$line" | grep -Eo '(test|live)_[A-Za-z0-9]{30,}$')"
      distinct="$(printf '%s' "${key#*_}" | fold -w1 | sort -u | wc -l | tr -d ' ')"
      [ "$distinct" -ge 6 ] || continue
      printf 'key-shaped value %s... in %s\n' "${key:0:9}" "${file#"$work"/*/}" >> "$hits"
    done

# One pass for every configured secret. Short lines are left out: an empty
# pattern would match every file.
printf '%s\n' "${SECRET_VALUES:-}" | awk 'length >= 8' > "$scratch/secrets"
if [ -s "$scratch/secrets" ]; then
  { grep -raFl -f "$scratch/secrets" "$work" || true; } | while IFS= read -r file; do
    printf 'a configured secret in %s\n' "${file#"$work"/*/}" >> "$hits"
  done
fi

if [ -s "$hits" ]; then
  sort -u "$hits" | awk 'NR <= 20' | while IFS= read -r hit; do echo "::error::Report blocked: $hit"; done
  rm -rf "${targets[@]}"
  echo "Deleted ${targets[*]} so it cannot be uploaded."
  exit 1
fi

echo "No keys found in ${targets[*]}."
