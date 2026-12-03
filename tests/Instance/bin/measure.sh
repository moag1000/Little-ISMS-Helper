#!/usr/bin/env bash
# Measures one page of the running test instance as one account and lists the statements, grouped by shape.
#   tests/Instance/bin/measure.sh /de/dashboard [slug=admin] [tenant=holding]   (server started with INSTANCE_QUERY_LOG=var/instance/q.log)
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../../.."
PAGE="${1:?page path}"; SLUG="${2:-admin}"; TENANT="${3:-holding}"; BASE="http://127.0.0.1:${PORT:-8000}"
JAR=$(mktemp)
EMAIL=$(python3 -c "import json,sys;print(next(a['email'] for a in json.load(open('var/instance/accounts.json')) if a['slug']=='$SLUG' and a['tenant']=='$TENANT'))")
PASS=$(python3 -c "import json;print(json.load(open('var/instance/accounts.json'))[0]['password'])")
curl -s -c "$JAR" -o /dev/null "$BASE/de/login"
# stateless CSRF (double submit): cookie csrf-token_<nonce>=csrf-token plus the nonce in the field
TOKEN=$(head -c 18 /dev/urandom | base64 | tr '+/' '-_')
curl -s -b "$JAR" -b "csrf-token_$TOKEN=csrf-token" -c "$JAR" -o /dev/null -d "_username=$EMAIL" --data-urlencode "_password=$PASS" --data-urlencode "_csrf_token=$TOKEN" "$BASE/de/login"
: > var/instance/q.log
curl -s -b "$JAR" -D - -o /dev/null "$BASE$PAGE" | grep -iE '^(HTTP|x-query-count|location)'
TOP=${TOP:-25} python3 - <<'PY'
import re,collections
c=collections.Counter()
for l in open('var/instance/q.log'):
    l=l.strip()
    who,_,l=l.partition('\t')
    if not l: continue
    m=re.search(r'FROM\s+"?(\w+)"?',l)
    k=' < '.join(who.split(' < ')[-int(__import__('os').environ.get('ROOT','1')):][::1] if False else who.split(' < ')[:int(__import__('os').environ.get('DEPTH','1'))])+'  '+l.split()[0].upper()+' '+(m.group(1) if m else '')
    c[k]+=1
for k,v in c.most_common(int(__import__('os').environ.get('TOP','25'))): print(v,k)
PY
