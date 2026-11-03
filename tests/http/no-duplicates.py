"""Verify native no-JS requests, retained input, retries and field-keyed errors."""

import http.cookiejar
import json
import re
import time
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
FIXTURE = json.loads((ROOT / '.cache/no-duplicates/fixture.json').read_text())


class Form(HTMLParser):
    """Collect the submitted form's native input controls only."""

    def __init__(self, html):
        super().__init__()
        self.inside = False
        self.values = {}
        self.feed(html)

    def handle_starttag(self, tag, attributes):
        attrs = dict(attributes)
        if tag == 'form':
            self.inside = 'logical-forms' in attrs.get('class', '').split()
        if self.inside and tag == 'input' and attrs.get('name'):
            if attrs.get('type') in ('radio', 'checkbox') and 'checked' not in attrs:
                return
            self.values[attrs['name']] = attrs.get('value', '')

    def handle_endtag(self, tag):
        if tag == 'form':
            self.inside = False


client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
results = []


def post(payload):
    """Follow the native response or read its field validation failure."""
    request = urllib.request.Request(FIXTURE['url'], data=urllib.parse.urlencode(payload).encode())
    try:
        response = client.open(request)
    except urllib.error.HTTPError as failure:
        if failure.code not in (400, 422):
            raise
        response = failure
    html = response.read().decode()
    (ROOT / '.cache/no-duplicates/last-http.html').write_text(html)
    return html


def check(condition, label):
    """Record only a completed assertion."""
    assert condition, label
    results.append(label)


field_name = f"logical_forms[fields][{FIXTURE['ids']['text']}]"
value = 'native-' + str(time.time_ns())
payload = Form(client.open(FIXTURE['url']).read().decode()).values
payload[field_name] = value
first = post(payload)
check('Your submission has been received' in first, 'A valid no-JS submission succeeds')
replay = post(payload)
check('Your submission has been received' in replay, 'Identical native POST retry succeeds')
fresh = Form(client.open(FIXTURE['url']).read().decode()).values
fresh[field_name] = value
duplicate = post(fresh)
errors = ' '.join(re.findall(r'class="logical-forms-field-error"[^>]*>(.*?)</[^>]+>', duplicate))
check('This value has already been used.' in errors, 'A new attempt shows a field-keyed duplicate error')
check(Form(duplicate).values.get(field_name) == value, 'Rejected value remains visible')
fresh[field_name] = value + '-changed'
corrected = post(fresh)
check('Your submission has been received' in corrected, 'Correcting a failed attempt succeeds')
(ROOT / '.cache/no-duplicates/http-result.json').write_text(json.dumps(results, indent=2))
print(f'{len(results)} no-JS HTTP checks passed.')
