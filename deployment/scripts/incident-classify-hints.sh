#!/usr/bin/env bash
# Reads last incident-snapshot in /tmp and prints LIKELY incident types (A–J) — hints only, not a diagnosis.
# Usage: bash deployment/scripts/incident-classify-hints.sh /tmp/incident-snapshot-YYYYMMDD-HHMMSS.txt
set -uo pipefail
F="${1:-}"
if [[ -z "$F" || ! -f "$F" ]]; then
  F=$(ls -t /tmp/incident-snapshot-*.txt 2>/dev/null | head -1)
fi
if [[ -z "$F" || ! -f "$F" ]]; then
  echo "No snapshot file. Run incident-snapshot.sh first."
  exit 1
fi

echo "Analyzing: $F"
echo "---"

if grep -qiE 'out of memory|oom-killer|killed process' "$F"; then
  echo "TYPE A (OOM): lines suggest memory pressure — verify swap and PHP memory limits."
fi
if grep -qiE 'max_children|server reached pm|pool www' "$F"; then
  echo "TYPE B (PHP-FPM saturation): raise pm.max_children or reduce per-request memory."
fi
if grep -qiE 'SESSION_DRIVER=file|CACHE_STORE=file|QUEUE_CONNECTION=sync' "$F"; then
  echo "TYPE C (file session / sync queue risk): use redis for session, cache, queue + workers."
fi
if grep -qiE 'too many connections|max_user_connections|sqlstate\[08004\]' "$F"; then
  echo "TYPE D (DB connections): raise max_connections or pool (ProxySQL/RDS Proxy)."
fi
if grep -qiE 'connection refused.*6379|redis.*timeout|NOAUTH' "$F"; then
  echo "TYPE E (Redis): fix redis service, bind, password, firewall."
fi
if grep -qiE '502|504|upstream timed out|fastcgi' "$F"; then
  echo "TYPE F (nginx/proxy timeouts): increase fastcgi_read_timeout / proxy_read_timeout."
fi
if grep -qiE 'too many open files|emfile' "$F"; then
  echo "TYPE H (file descriptors): raise nofile for www-data/php-fpm (systemd LimitNOFILE)."
fi

echo "---"
echo "Code-side TYPE G mitigations already in repo: login side-effects queued (see ProcessSuccessfulLoginSideEffects)."
echo "For definitive root cause, attach this file + timeline of concurrent logins to your SRE."
