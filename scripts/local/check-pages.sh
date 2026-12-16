#!/bin/bash
# Render pages of the local app while logged in. Usage: check-pages.sh /sales/sales /inventory ...
# Prints status, <title>, error markers and inline-style count. Exit 1 on any failure.
. "$(dirname "$0")/env.sh"
"$(dirname "$0")/sync.sh" >/dev/null 2>&1
JAR=$(mktemp); trap 'rm -f "$JAR"' EXIT
U=$(grep '^user=' "$ROLO_LOGIN_FILE" | cut -d= -f2-); PW=$(grep '^password=' "$ROLO_LOGIN_FILE" | cut -d= -f2-)
TOKEN=$(curl -s -c "$JAR" -b "$JAR" "$ROLO_URL/login" | grep -o 'name="_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -o /dev/null -c "$JAR" -b "$JAR" -X POST "$ROLO_URL/login" --data-urlencode "_token=$TOKEN" --data-urlencode "username=$U" --data-urlencode "password=$PW"
fail=0
for p in "$@"; do
  out=$(curl -s -w '\n%{http_code}' -b "$JAR" "$ROLO_URL$p"); code=$(echo "$out" | tail -1); body=$(echo "$out" | sed '$d')
  title=$(echo "$body" | grep -o '<title>[^<]*' | head -1 | sed 's/<title>//')
  err=$(echo "$body" | grep -oiE 'ErrorException|Undefined (variable|array key|index|property|method)[^<]{0,80}|Call to [^<]{0,80}|Unable to locate a class or view for component[^<]{0,60}|ParseError|syntax error[^<]{0,60}|Illuminate\\[A-Za-z\\]+Exception' | head -2 | tr '\n' ' ')
  inline=$(echo "$body" | grep -o 'style="' | wc -l | tr -d ' ')
  if [ "$code" != "200" ] || [ -n "$err" ]; then fail=1; echo "FAIL $code $p :: $title :: $err"; else echo "ok   $code $p :: $title :: inline-styles=$inline"; fi
done
exit $fail
