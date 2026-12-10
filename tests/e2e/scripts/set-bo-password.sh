#!/usr/bin/env bash
# Replaces the password of every back-office employee of an e2e shop.
#
#   E2E_BO_PASSWORD=<password> set-bo-password.sh <VERSION>
#
# The seed ships a login that is the same for everyone who has the repository.
# The password is read from the environment and never printed.
set -euo pipefail

version="${1:?usage: E2E_BO_PASSWORD=<password> set-bo-password.sh <VERSION>}"
: "${E2E_BO_PASSWORD:?E2E_BO_PASSWORD is not set}"

if [ "${#E2E_BO_PASSWORD}" -lt 32 ]; then
  echo "E2E_BO_PASSWORD must be at least 32 characters."
  exit 1
fi

hash="$(docker exec -i -e E2E_BO_PASSWORD "prestashop-mollie-${version}" \
  php -r 'echo password_hash(getenv("E2E_BO_PASSWORD"), PASSWORD_BCRYPT);')"

case "$hash" in
  '$2y$'*) ;;
  *) echo "Could not hash the password inside the shop container."; exit 1 ;;
esac

left="$(MYSQL_PWD="${DB_PASSWD:-prestashop}" mysql -h 127.0.0.1 -P 9002 --protocol=tcp -uroot prestashop \
  --batch --skip-column-names \
  -e "UPDATE ps_employee SET passwd='${hash}'; SELECT COUNT(*) FROM ps_employee WHERE passwd <> '${hash}';")"

if [ "$left" != "0" ]; then
  echo "Some employees still have their old password."
  exit 1
fi

echo "Back-office password replaced for every employee."
