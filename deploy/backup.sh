#!/usr/bin/env bash
#
# Nightly backup. Runs as the dedicated `backup` system user from a systemd timer
# (deploy/miners-backup.service + .timer), never as www-data.
#
# Design: someone who controls the web server can CREATE backups but can't READ or DELETE them.
#   - Encrypted with `age` to a PUBLIC key. The matching private key is kept offline,
#     so no file on this server can decrypt a backup.
#   - Uploaded with a write-only key (s3:PutObject and nothing else) into a bucket with
#     Versioning + Object Lock (compliance mode), owned by a separate cloud account.
#
# Files in /etc/miners-backup (owner root:backup, mode 0640; the directory is 0750):
#   env            BUCKET, AWS_PROFILE, HEALTHCHECK_URL, DB_NAME
#   my.cnf         [client] user/password of a read-only MySQL backup user
#   recipients.txt age public key(s), e.g. age1...
#   AWS credentials for AWS_PROFILE live in ~backup/.aws/credentials (mode 0600)

set -euo pipefail
umask 077

# shellcheck source=/dev/null
source /etc/miners-backup/env
: "${BUCKET:?}" "${AWS_PROFILE:?}" "${DB_NAME:?}" "${HEALTHCHECK_URL:?}"

APP_DIR=/var/www/miners
STAMP="$(date -u +%Y-%m-%dT%H%M%SZ)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# Report failures to the dead-man's switch too, so a broken backup alerts immediately.
trap 'curl -fsS -m 10 --retry 3 "${HEALTHCHECK_URL}/fail" >/dev/null || true' ERR

# 1. Consistent database dump without locking the app (InnoDB).
mysqldump --defaults-extra-file=/etc/miners-backup/my.cnf \
  --single-transaction --quick --routines --triggers --no-tablespaces \
  "$DB_NAME" > "$WORK/database.sql"

# 2. Uploaded files (avatars live on the private disk).
tar -C "$APP_DIR/storage/app" -cf "$WORK/files.tar" private

# 3. Bundle, compress, encrypt to the offline public key.
tar -C "$WORK" -cf - database.sql files.tar \
  | zstd -q -T0 -19 \
  | age -R /etc/miners-backup/recipients.txt \
  > "$WORK/backup.tar.zst.age"

# 4. Upload. The key can only PutObject; Object Lock retention is applied by the bucket default.
aws s3 cp "$WORK/backup.tar.zst.age" \
  "s3://${BUCKET}/miners/${STAMP}.tar.zst.age" \
  --profile "$AWS_PROFILE" --only-show-errors

# 5. Heartbeat: no ping for 26 hours means an alert.
curl -fsS -m 10 --retry 3 "$HEALTHCHECK_URL" >/dev/null
