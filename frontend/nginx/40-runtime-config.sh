#!/bin/sh
# Writes config.json from the API_BASE_URL environment variable at container start,
# so the same image works locally, in CI and on AWS EC2 without rebuilding.
set -eu
printf '{ "apiBaseUrl": "%s" }\n' "${API_BASE_URL:-}" > /usr/share/nginx/html/config.json
echo "config.json written (apiBaseUrl='${API_BASE_URL:-}')"
