#!/usr/bin/env bash
# Gives the CI shop of one run its own module copy, back-office folder and
# password, so nothing from the repository opens it. GitHub Actions only.
#
#   lock-down-ci-shop.sh before-start   copy the module, pick the folder
#   lock-down-ci-shop.sh after-start <VERSION>   replace the seeded password
#
# Values are masked in the log and handed to later steps through GITHUB_ENV.
set -euo pipefail

: "${GITHUB_ENV:?GitHub Actions only}"

case "${1:-}" in
  before-start)
    # The shop container gets its own copy of the module, without .git, so
    # nothing running inside the shop can reach the files the job executes.
    rsync -a --exclude .git --exclude node_modules ./ "$RUNNER_TEMP/mollie-module/"
    echo "MODULE_SRC=$RUNNER_TEMP/mollie-module" >> "$GITHUB_ENV"

    folder="admin$(openssl rand -hex 12)"
    echo "::add-mask::$folder"
    echo "PS_FOLDER_ADMIN=$folder" >> "$GITHUB_ENV"
    echo "E2E_ADMIN_PATH=/$folder" >> "$GITHUB_ENV"
    ;;
  after-start)
    version="${2:?usage: lock-down-ci-shop.sh after-start <VERSION>}"
    password="$(openssl rand -hex 32)"
    echo "::add-mask::$password"
    echo "E2E_BO_PASSWORD=$password" >> "$GITHUB_ENV"
    E2E_BO_PASSWORD="$password" bash "$(dirname "$0")/set-bo-password.sh" "$version"
    ;;
  *)
    echo "usage: lock-down-ci-shop.sh before-start | after-start <VERSION>"
    exit 2
    ;;
esac
