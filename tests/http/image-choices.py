"""Exercise actual no-JS Image Choices requests and accepted retries."""
import http.cookiejar
import json
import re
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
FIXTURE = json.loads((ROOT / '.cache/image-choices/fixture.json').read_text())


class Form(HTMLParser):
    """Collect actual hidden transport without executing JavaScript."""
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


def check(valid, label):
    """Record a successful HTTP assertion."""
    assert valid, label
    checks.append(label)


def post(values):
    """Submit native inputs and read validation or success HTML."""
    request = urllib.request.Request(FIXTURE['url'], data=urllib.parse.urlencode(values).encode())
    try:
        response = client.open(request)
    except urllib.error.HTTPError as error:
        if error.code not in (400, 422):
            raise
        response = error
    return response.read().decode()


transport = Form(client.open(FIXTURE['url']).read().decode()).values
single = 'logical_forms[fields][1][]'
multi = 'logical_forms[fields][2][]'
check('logical-forms-field-error' in post(transport), 'PHP rejects empty required image groups')
over = post(transport + [(single, '0'), (single, 'orange'), (multi, '0'), (multi, 'orange')])
check('Select only one option.' in over, 'PHP rejects forged multiple single-mode selections')
under = post(transport + [(single, '0'), (multi, '0')])
check('Select at least 2 options.' in under, 'PHP enforces multiple-mode minimum without JS')
check(bool(re.search(r'value="0"[^>]*checked', under)), 'Invalid selections remain checked for correction')
forged = post(transport + [(single, 'forged'), (multi, '0'), (multi, 'orange')])
check('Choose from the available options.' in forged, 'PHP rejects unknown values without JS')
payload = transport + [(single, '0'), (multi, 'orange'), (multi, '0')]
check('Your submission has been received' in post(payload), 'Valid no-JS image choices submit')
check('Your submission has been received' in post(payload), 'Identical no-JS retry succeeds')
(ROOT / '.cache/image-choices/http-results.json').write_text(json.dumps(checks, indent=2))
print(f'{len(checks)} Image Choices no-JS HTTP checks passed.')
