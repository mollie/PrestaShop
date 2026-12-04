#!/usr/bin/env bash
# Refuses to let a test report leave the runner with an API key in it.
#
#   scan-report-for-keys.sh <report dir or file>
#
# Looks for anything shaped like a Mollie key, and for the exact values listed
# one per line in SECRET_VALUES. Reports are zips of zips, so everything is
# unpacked into a scratch copy first: a plain grep sees nothing inside them.
# An archive that cannot be unpacked counts as a hit. On a hit the report is
# deleted and the exit code is 1.
set -euo pipefail

target="${1:?usage: scan-report-for-keys.sh <report dir or file>}"

if [ ! -e "$target" ]; then
  echo "Nothing to scan at $target."
  exit 0
fi

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
cp -R "$target" "$work/"

hits="$work/.hits"
: > "$hits"

# Anything that cannot be unpacked cannot be scanned, so it blocks the report.
for _ in 1 2 3 4 5 6; do
  [ -n "$(find "$work" -type f -name '*.zip' -print -quit)" ] || break
  find "$work" -type f -name '*.zip' -print0 | while IFS= read -r -d '' archive; do
    mkdir -p "$archive.d"
    unzip -qq -o "$archive" -d "$archive.d" > /dev/null 2>&1 \
      || printf 'an archive that could not be unpacked: %s\n' "${archive#"$work"/}" >> "$hits"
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
  | while IFS= read -r line; do
      file="${line%%:*}"
      key="$(printf '%s' "$line" | grep -Eo '(test|live)_[A-Za-z0-9]{30,}$')"
      distinct="$(printf '%s' "${key#*_}" | fold -w1 | sort -u | wc -l | tr -d ' ')"
      [ "$distinct" -ge 6 ] || continue
      printf 'key-shaped value %s... in %s\n' "${key:0:9}" "${file#"$work"/}" >> "$hits"
    done

if [ -n "${SECRET_VALUES:-}" ]; then
  while IFS= read -r secret; do
    [ "${#secret}" -ge 8 ] || continue
    { grep -raFl -- "$secret" "$work" || true; } | while IFS= read -r file; do
      [ "$file" = "$hits" ] && continue
      printf 'a configured secret in %s\n' "${file#"$work"/}" >> "$hits"
    done
  done <<< "$SECRET_VALUES"
fi

if [ -s "$hits" ]; then
  sort -u "$hits" | head -20 | while IFS= read -r hit; do echo "::error::Report blocked: $hit"; done
  rm -rf "$target"
  echo "Deleted $target so it cannot be uploaded."
  exit 1
fi

echo "No keys found in $target."
