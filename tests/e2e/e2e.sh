#!/usr/bin/env bash
# Full-stack end-to-end test against the running Docker Compose stack.
# Usage:  bash tests/e2e/e2e.sh [FRONTEND_URL] [BACKEND_URL]
# Exits non-zero on the first failed assertion, which blocks deployment in integration-e2e.yml.
set -euo pipefail

FRONT="${1:-http://localhost}"
API="${2:-http://localhost:8080}"
ORIGIN="http://localhost:4200"
EMAIL="e2e-$(date +%s)-$RANDOM@example.com"
PASS=0

ok()   { PASS=$((PASS + 1)); echo "  PASS  $1"; }
fail() { echo "  FAIL  $1"; echo "        $2"; exit 1; }

# request METHOD URL [JSON] [TOKEN] -> sets $STATUS and $BODY
request() {
  local args=(-s -o /tmp/e2e_body -w '%{http_code}' -X "$1" "$2" -H 'Content-Type: application/json')
  [[ -n "${3:-}" ]] && args+=(-d "$3")
  [[ -n "${4:-}" ]] && args+=(-H "Authorization: Bearer $4")
  STATUS=$(curl "${args[@]}")
  BODY=$(cat /tmp/e2e_body)
}

expect_status() { [[ "$STATUS" == "$1" ]] && ok "$2 -> HTTP $1" || fail "$2" "expected HTTP $1, got $STATUS: $BODY"; }
expect_jq()     { local v; v=$(jq -r "$1" <<<"$BODY"); [[ "$v" == "$2" ]] && ok "$3 ($1 = $2)" || fail "$3" "$1 was '$v', expected '$2'"; }

FORM='{"Elevation":2596,"Aspect":51,"Slope":3,"Horizontal_Distance_To_Hydrology":258,"Vertical_Distance_To_Hydrology":0,"Horizontal_Distance_To_Roadways":510,"Hillshade_9am":221,"Hillshade_Noon":232,"Hillshade_3pm":148,"Horizontal_Distance_To_Fire_Points":6279,"Wilderness_Area":0,"Soil_Type":28}'

echo "== 1. Containers are up"
request GET "$API/api/health";                expect_status 200 "PHP API health (direct)"; expect_jq .status ok "API is healthy"; expect_jq .database mysql "API uses the MySQL driver (database container)"
request GET "$FRONT/api/health";              expect_status 200 "PHP API health through Nginx proxy"
request GET "$FRONT/";                        expect_status 200 "Angular index.html"
grep -q '<app-root' <<<"$BODY" && ok "index.html contains <app-root>" || fail "Angular shell" "no <app-root> in index.html"
request GET "$FRONT/predict";                 expect_status 200 "Angular deep link /predict (SPA fallback)"
request GET "$FRONT/config.json";             expect_status 200 "Runtime config.json"

echo "== 2. CORS between the Angular origin and the PHP API"
HDRS=$(curl -s -D - -o /dev/null -X OPTIONS "$API/api/predict" -H "Origin: $ORIGIN" -H 'Access-Control-Request-Method: POST')
grep -qi "access-control-allow-origin: $ORIGIN" <<<"$HDRS" && ok "Preflight allows $ORIGIN" || fail "CORS preflight" "$HDRS"
HDRS=$(curl -s -D - -o /dev/null "$API/api/health" -H 'Origin: https://evil.example')
grep -qi 'access-control-allow-origin' <<<"$HDRS" && fail "CORS" "unknown origin was allowed" || ok "Unknown origin is not allowed"

echo "== 3. User registration and login"
request POST "$FRONT/api/auth/register" "{\"name\":\"E2E User\",\"email\":\"$EMAIL\",\"password\":\"secret123\"}"
expect_status 201 "Register"
request POST "$FRONT/api/auth/register" "{\"name\":\"E2E User\",\"email\":\"$EMAIL\",\"password\":\"secret123\"}"
expect_status 409 "Duplicate registration rejected"
request POST "$FRONT/api/auth/login" "{\"email\":\"$EMAIL\",\"password\":\"wrong-password\"}"
expect_status 401 "Wrong password rejected"
request POST "$FRONT/api/auth/login" "{\"email\":\"$EMAIL\",\"password\":\"secret123\"}"
expect_status 200 "Login"
TOKEN=$(jq -r .token <<<"$BODY")
[[ ${#TOKEN} -eq 64 ]] && ok "Received a 64-character bearer token" || fail "Token" "$BODY"
request GET "$FRONT/api/auth/me" "" "$TOKEN";  expect_status 200 "Who am I"; expect_jq .user.email "$EMAIL" "Session belongs to the new user"

echo "== 4. Catalog listing and details"
request GET "$FRONT/api/cover-types";         expect_status 200 "Cover type list"; expect_jq '.items | length' 7 "7 cover types"
request GET "$FRONT/api/cover-types/2";       expect_status 200 "Cover type detail"; expect_jq .name "Lodgepole Pine" "Class 2 name"
request GET "$FRONT/api/records?cover_type=4&page=1&per_page=10"
expect_status 200 "Filtered record list"; expect_jq .total 100 "100 records of class 4"; expect_jq '.items | length' 10 "Page size 10"
request GET "$FRONT/api/records/1";           expect_status 200 "Record detail"; expect_jq '.form_input | length' 12 "Record converts to the 12-field form"
request GET "$FRONT/api/records/999999";      expect_status 404 "Missing record -> 404"

echo "== 5. Research inference (all three models)"
for MODEL in decision_tree naive_bayes proposed_tree; do
  request POST "$FRONT/api/predict" "$(jq -c --arg m "$MODEL" '. + {model: $m}' <<<"$FORM")"
  expect_status 200 "Predict with $MODEL"; expect_jq '.probabilities | length' 7 "$MODEL returns 7 class probabilities"
done
request POST "$FRONT/api/predict" "$(jq -c '.Slope = 500' <<<"$FORM")"
expect_status 400 "Out-of-range input rejected"
# A real dataset record must be classified as its true class by the proposed model.
request GET "$FRONT/api/records/1"; INPUT=$(jq -c .form_input <<<"$BODY"); TRUE=$(jq -r .cover_type <<<"$BODY")
request POST "$FRONT/api/predict" "$INPUT"
expect_jq .prediction "$TRUE" "Proposed model predicts record #1 correctly"

echo "== 6. Result submission (order) workflow"
request POST "$FRONT/api/submissions" "{\"input\":$FORM}"
expect_status 401 "Submission without login rejected"
request POST "$FRONT/api/submissions" "{\"model\":\"proposed_tree\",\"input\":$FORM,\"note\":\"e2e plot\"}" "$TOKEN"
expect_status 201 "Submission saved"; SUB_ID=$(jq -r .id <<<"$BODY")
request GET "$FRONT/api/submissions" "" "$TOKEN"
expect_status 200 "Submission history"; expect_jq '.items | length' 1 "History has 1 submission"
request GET "$FRONT/api/submissions/$SUB_ID" "" "$TOKEN"
expect_status 200 "Submission detail"; expect_jq .note "e2e plot" "Note stored"

echo "== 7. Data is really stored in the database container"
if command -v docker >/dev/null && docker compose ps -q db >/dev/null 2>&1 && [[ -n "$(docker compose ps -q db 2>/dev/null)" ]]; then
  ROWS=$(docker compose exec -T db sh -c 'mariadb -N -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -e "SELECT COUNT(*) FROM users WHERE email = \"'"$EMAIL"'\""' 2>/dev/null | tr -d '[:space:]')
  [[ "$ROWS" == "1" ]] && ok "User row found in database table users" || fail "MySQL users table" "expected 1 row for $EMAIL, got '$ROWS'"
  ROWS=$(docker compose exec -T db sh -c 'mariadb -N -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -e "SELECT COUNT(*) FROM submissions WHERE id = '"$SUB_ID"'"' 2>/dev/null | tr -d '[:space:]')
  [[ "$ROWS" == "1" ]] && ok "Submission row found in database table submissions" || fail "MySQL submissions table" "expected 1 row, got '$ROWS'"
else
  echo "  SKIP  docker compose not available here (remote run): database rows not inspected"
fi

echo "== 8. Logout"
request POST "$FRONT/api/auth/logout" "" "$TOKEN"; expect_status 200 "Logout"
request GET "$FRONT/api/auth/me" "" "$TOKEN";  expect_status 401 "Token revoked after logout"

echo
echo "ALL $PASS E2E CHECKS PASSED"
