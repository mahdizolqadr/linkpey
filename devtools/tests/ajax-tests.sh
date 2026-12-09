#!/bin/bash
# usage: ajax-tests.sh <plugin dir>
export LP_PLUGIN="$1"
php -S 127.0.0.1:8765 ajax-router.php >/tmp/lp-server.log 2>&1 &
SRV=$!; sleep 1
P=0; F=0
t() { # name, action, jq-check, curl args...
  local name="$1" action="$2" check="$3"; shift 3
  out=$(curl -s "http://127.0.0.1:8765/?action=$action" "$@")
  if echo "$out" | python3 -c "import json,sys; d=json.load(sys.stdin); sys.exit(0 if ($check) else 1)" 2>/dev/null; then echo "  ✓ $name"; P=$((P+1)); else echo "  ✗ FAIL: $name -> ${out:0:400}"; F=$((F+1)); fi
}
echo "== AJAX over real HTTP"
t "preview: product title + price + link, 3 images" linkpey_preview_message \
  "d['success'] and d['data']['image_count']==3 and 'قیمت: 1,500,000 تومان' in d['data']['message'] and '?p=20' in d['data']['message']" \
  --data-urlencode post_id=20 --data-urlencode nonce=n:linkpey_preview_20 -d include_title=1 -d include_link=1 -d include_images=1
t "preview: wrong nonce refused" linkpey_preview_message "not d['success'] and d['status']==403" \
  -d post_id=20 -d nonce=n:other
t "manual send: product album to 1 channel (eitaa alias + duplicate dropped)" linkpey_send_post \
  "d['success'] and d['data']['total']==1 and d['sent'][0]['platform']=='eita' and d['sent'][0]['media_files']==3 and d['history'][-1]['source']=='manual' and d['user_last']==['eita:555']" \
  -d post_id=20 -d nonce=n:linkpey_send_20 -d include_title=1 -d include_link=1 -d include_images=1 \
  --data-urlencode 'channels=[{"platform":"eitaa","entity_id":"555","title":"ایتا"},{"platform":"eita","entity_id":"555"}]'
t "manual send: gutenberg image (wp-image-ID) found" linkpey_send_post \
  "d['success'] and d['sent'][0]['media_files']==1" \
  -d post_id=10 -d nonce=n:linkpey_send_10 -d include_title=1 -d include_images=1 \
  --data-urlencode 'channels=[{"platform":"eita","entity_id":"555"}]'
t "manual send: no channel -> error" linkpey_send_post "not d['success']" \
  -d post_id=10 -d nonce=n:linkpey_send_10 -d channels='[]'
t "get_channels" linkpey_get_channels "d['success'] and len(d['data']['channels'])==1" -d nonce=n:linkpey_get_channels
t "test_connection" linkpey_test_connection "d['success'] and d['data']['count']==1" -d nonce=n:linkpey_test_connection
kill $SRV
grep -iE "warning|notice|deprecated|fatal" /tmp/lp-server.log && { echo "  ✗ PHP messages in server log"; F=$((F+1)); }
echo "$P passed, $F failed"
