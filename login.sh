#!/usr/bin/env bash
#
# Log in to the scratch Moodle site with the credentials in ~/.claude/moodle-scratch.env
# and save the session to tools/auth.json, for Playwright scripts that drive the
# question editor and preview.
#
# Usage:  ./login.sh   (from anywhere; paths are relative to this script)
# Delete tools/auth.json when done: it holds a live login session.
#
set -euo pipefail

cd "$(dirname "$0")/tools"

set -a
# shellcheck source=/dev/null
source ~/.claude/moodle-scratch.env
set +a

NODE_PATH=/var/www/mdl52/node_modules node login.js
