"""Submit the disposable WordPress form over native HTTP, without executing JS."""

import http.cookiejar
import json
import re
from html.parser import HTMLParser
from pathlib import Path
import urllib.parse
import urllib.request
import urllib.error

ROOT = Path(__file__).resolve().parents[2]
FIXTURE = json.loads((ROOT / ".cache/input-mask/fixture.json").read_text())


class Form(HTMLParser):
    """Read only successful hidden controls and redisplayed Text input values."""

    def __init__(self, html):
        super().__init__()
        self.inside = False
        self.values = {}
        self.hidden = {}
        self.feed(html)

    def handle_starttag(self, tag, attributes):
        attributes = dict(attributes)
        if tag == "form":
            self.inside = "logical-forms" in attributes.get("class", "").split()
        if self.inside and tag == "input" and attributes.get("name"):
            name = attributes["name"]
            self.values[name] = attributes.get("value", "")
            if attributes.get("type") == "hidden":
                self.hidden[name] = attributes.get("value", "")

    def handle_endtag(self, tag):
        if tag == "form":
            self.inside = False


cookies = http.cookiejar.CookieJar()
client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies))
results = []


def submit(values):
    """Start with a fresh native browser context, then follow the POST receipt."""
    initial = client.open(FIXTURE["url"]).read().decode()
    payload = Form(initial).values
    for key, value in values.items():
        payload[f"logical_forms[fields][{key}]"] = value
    request = urllib.request.Request(
        FIXTURE["url"], data=urllib.parse.urlencode(payload).encode()
    )
    try:
        response = client.open(request)
    except urllib.error.HTTPError as error:
        if error.code not in (400, 422):
            raise
        response = error
    html = response.read().decode()
    (ROOT / ".cache/input-mask/last-http.html").write_text(html)
    # Assertions use visible feedback, never strings embedded in validation JSON.
    messages = re.findall(r'class="logical-forms-field-error"[^>]*>(.*?)</[^>]+>', html)
    return html, " ".join(messages)


def check(condition, label):
    """Record a completed HTTP assertion with a useful failure description."""
    assert condition, label
    results.append(label)


html, errors = submit({1: "001020003"})
check("Check the mask." in errors, "PHP rejects an unformatted no-JS SSN")
check(
    Form(html).values.get("logical_forms[fields][1]") == "001020003",
    "Invalid no-JS input remains visible without reformatting",
)
html, errors = submit({1: "001-02-0003", 2: "01234-56"})
check("Use this format: 00000-0000." in errors, "PHP rejects partial optional suffix")
html, errors = submit({1: "001-02-0003", 3: "AB0012"})
check("Use this format: AA-0000." in errors, "PHP requires formatted product code")
html, errors = submit({1: "", 2: "", 3: ""})
check("This field is required." in errors, "Required remains independent")
html, errors = submit({1: "001-02-0003", 2: "01234", 4: "01"})
check("Use this format: 00-00." in errors, "Active conditional masked field validates")
html, errors = submit({1: "001-02-0003", 4: "bad", 5: "forged"})
check("Your submission has been received" in html, "Blank optional masks and inactive field submit without JS")
html, errors = submit({1: "001-02-0003", 2: "01234-5678", 3: "aB-0012", 5: "forged"})
check("Your submission has been received" in html, "Formatted no-JS SSN ZIP and product submit")
html, errors = submit({1: "001-02-0003", 2: "01234", 4: "01-02"})
check("Your submission has been received" in html, "Active conditional complete mask submits")
(ROOT / ".cache/input-mask/http-result.json").write_text(json.dumps(results, indent=2))
print(f"{len(results)} no-JS HTTP checks passed; three successful submissions.")
