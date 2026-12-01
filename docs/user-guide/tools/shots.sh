#!/usr/bin/env bash
# Screenshots for the printable user guide (→ ./shots), signed in as the seeded admin: email + password
# read from backend/.env, never printed (like .claude/skills/verify/scripts/ui-check.sh). Needs the apps
# running. Note: it completes ONE real sale on the first terminal (for the payment screens).
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$DIR/../../.." && pwd)"
mkdir -p "$DIR/shots" && chmod 777 "$DIR/shots"
envval() { grep "^$1=" "$ROOT/backend/.env" | cut -d= -f2- | sed -e 's/^["'\'']//' -e 's/["'\'']$//'; }
docker run --rm --network host -e PW="$(envval SEED_ADMIN_PASSWORD)" -e EMAIL="$(envval SEED_ADMIN_EMAIL)" \
  -e BASE="http://localhost:5210" -v "$DIR:/out" -w /home/pptruser ghcr.io/puppeteer/puppeteer:latest \
  sh -c 'cp /out/shots.js . && node shots.js'
