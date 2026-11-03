"""Test native no-JS selection submission, retained choices and retries."""

import http.cookiejar
import json
import re
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
FIXTURE = json.loads((ROOT / '.cache/editor-batch/fixture.json').read_text())


class Form(HTMLParser):
    """Read hidden submission transport from the actual rendered form."""

    def __init__(self, html):
        super().__init__()
        self.inside = False
        self.values = []
        self.feed(html)

    def handle_starttag(self, tag, attributes):
        attrs = dict(attributes)
        if tag == 'form':
            self.inside = 'logical-forms' in attrs.get('class', '').split()
        if self.inside and tag == 'input' and attrs.get('name') and (attrs.get('type') == 'hidden' or attrs['name'] == 'lforms[website]'):
            self.values.append((attrs['name'], attrs.get('value', '')))

    def handle_endtag(self, tag):
        if tag == 'form':
            self.inside = False


client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
checks = []


def check(condition, label):
    """Record successful assertions only."""
    assert condition, label
    checks.append(label)


def post(payload):
    """Submit native controls and retain the response after a validation failure."""
    request = urllib.request.Request(FIXTURE['url'], data=urllib.parse.urlencode(payload).encode())
    try:
        response = client.open(request)
    except urllib.error.HTTPError as error:
        if error.code not in (400, 422):
            raise
        response = error
    return response.read().decode()


payload = Form(client.open(FIXTURE['url']).read().decode()).values
name = 'logical_forms[fields][1][]'
under = post(payload + [(name, 'first')])
check(bool(re.search(r'class="logical-forms-field-error"[^>]*>Select at least 2 options\.', under)), 'PHP rejects an under-limit no-JS request')
check('value="first" checked' in under or 'checked="checked"' in under, 'The invalid selection is retained')
over = post(payload + [(name, 'first'), (name, 'second'), (name, 'third')])
check(bool(re.search(r'class="logical-forms-field-error"[^>]*>Select no more than 2 options\.', over)), 'PHP rejects an over-limit no-JS request')
payload += [(name, 'first'), (name, 'second'), ('logical_forms[fields][2][]', 'first'), ('logical_forms[fields][2][]', 'second')]
valid = post(payload)
(ROOT / '.cache/editor-batch/last-http.html').write_text(valid)
check('Your submission has been received' in valid, 'Valid native selections create an entry')
check('Your submission has been received' in post(payload), 'An identical native retry succeeds')
blank = Form(client.open(FIXTURE['url']).read().decode()).values
check('Your submission has been received' in post(blank), 'Empty optional selections remain valid without JS')
(ROOT / '.cache/editor-batch/http-results.json').write_text(json.dumps(checks, indent=2))
print(f'{len(checks)} selection-limit no-JS HTTP checks passed.')
