# Minos client for PHP

The PHP side of the Wergiliusz gateway's B2B API, for the Minos forum plugins: a forum
sends its new posts to the gateway, and each verdict comes back as a signed webhook. This
repository holds what a PHP plugin needs to receive that webhook safely, and a mock gateway
to develop against.

| Path | What |
|---|---|
| `src/` | `Minos\Client`: `Signature` (verify a delivery) and `WebhookPayload` (read one). PHP 7.4+, no dependencies beyond `ext-json`, meant to be bundled into plugins. |
| `docs/contract.md` | The contract, from the client's side: the request, the errors, the webhook, the signature and a plugin's receiving checklist |
| `docs/plugin-behaviour.md` | The rules every Minos plugin shares beyond the contract (failure modes, what is sent, applying a verdict, packaging), each with a stable identifier for the plugins' compliance tables. A change to one rule is a decision for every plugin. |
| `vectors/` | The gateway's own artefacts, byte for byte: the webhook signature vector and its export of the public API (`public-api.v1.json`) |
| `mock-gateway/` | A local stand-in for the gateway's B2B routes (batch, synchronous, wrong-verdict reports and their withdrawal) and its delivery worker |
| `tests/` | PHPUnit: the library, the mock, the contract document, the Claude Code rules |
| `CHANGELOG.md` | What each release contains, its known differences from the gateway, and the version policy (0.x; see "Versioning") |

A release archive (`composer install --prefer-dist`, the zip of a tag) carries `src/`,
`docs/`, `vectors/` and `mock-gateway/`, which the plugins use from `vendor/`, and leaves out
what only this repository's development needs: `tests/`, `.claude/`, `.github/`, the
`CLAUDE.md` files and `phpunit.xml.dist` (`.gitattributes`).

## Receiving a verdict

Read [`docs/contract.md`](docs/contract.md) before writing plugin code; its receiving
checklist is the short version of this:

```php
use Minos\Client\Signature;
use Minos\Client\WebhookPayload;

// $webhookSecret: the secret stored for this forum's key, as the forum's storage returns it
$body = file_get_contents('php://input');                 // the raw bytes, before any parsing
$header = $_SERVER['HTTP_X_WERGILIUSZ_PODPIS'] ?? '';
if (!is_string($webhookSecret) || $webhookSecret === ''
    || !Signature::verify($webhookSecret, $header, $body, time())) {
    http_response_code(401);                              // no secret, or a bad signature
    exit;                                                 // the gateway retries
}
$verdict = WebhookPayload::parse($body);                  // null: not a usable payload
// Drop an unknown or already handled $verdict['id'], then apply
// $verdict['kwalifikacja'], or the plugin's fail-open/fail-closed setting when
// $verdict['status'] is 'nieocenione'. Answer 2xx quickly.
```

A missing or empty stored secret is always a refusal, never a valid signature: anyone can
sign with an empty secret, a `false` that a forum's storage returns for a missing setting
would be read as one, and `Signature::verify`, the same code as the contract's reference
verifier, leaves that guard to the caller.

To tell the forum's administrator why a delivery was refused, `Signature::check()` takes
the same arguments and returns the reason: `Signature::OK` exactly when `verify` is true,
else `Signature::MALFORMED` (the header's form), `Signature::STALE` (the clock: more than
five minutes apart) or `Signature::MISMATCH` (another secret, or a body that is not the
exact bytes sent). Put the reason in the administrator's log only, never in the HTTP
answer: the sender gets the same `401` whatever it is.

What the library does at the edges, so a plugin does not have to guess:

- `Signature::verify` accepts a timestamp up to five minutes **either side** of your clock:
  the window is symmetric. It trims the header before reading it and forgives nothing else
  (`t=…, v1=…`, with a space after the comma, is malformed).
- `WebhookPayload::parse` is for a webhook's body only. The synchronous route's answer has
  no `id`, so `parse` returns `null` for it.
- `parse` reads what it cannot use as absent, never as a verdict: a missing `kategorie` (or
  one that is not a JSON list) is `[]`, an upper-case or malformed `wersja` is `null`, an
  `ocenzurowany` that masks nothing (no `█`) is `null`, so the comment is held, and an
  unknown `reakcja` in `dane_osobowe` is `nieocenione`.
- Give every revision of a post its own `id` (`<platform>:<post id>.<n>`), and acknowledge
  and ignore a verdict for an older revision: the verdict is for the text that was sent.

## Versioning

Semantic versioning from `v0.1.0`, with the notes of each release in
[`CHANGELOG.md`](CHANGELOG.md) and in the GitHub release of its tag. The public API, what a
plugin may rely on, is `Minos\Client`:

- `Signature::verify`, `Signature::check` and its reasons (`OK`, `MALFORMED`, `STALE`,
  `MISMATCH`), `Signature::sign`, `Signature::HEADER` and `Signature::DEFAULT_TOLERANCE_S`;
- `WebhookPayload::parse` and the shape of its result (`id`, `status`, `kwalifikacja`,
  `kategorie`, `ocenzurowany`, `wsparcie`, `wersja`, `dane_osobowe`), and the constants
  `ASSESSED`, `UNASSESSED`, `QUALIFICATIONS`, `CATEGORIES`, `PERSONAL_DATA_KINDS` and
  `PERSONAL_DATA_REACTIONS`.

The mock gateway (its settings, markers and classes) and the tests are not API; the
changelog still says what changed in them. Until 1.0.0 a minor version (0.2.0, 0.3.0, …)
carries a new or changed public method or a contract copy brought up to the gateway, and a
patch only fixes or narrows: a change that makes the library refuse more, failing closed,
is a patch (the policy at the end of the changelog). `tests/Repo/PublicApiTest.php` holds
the API to a declared list, so a change to it is always deliberate.

## Tests

```bash
composer install
vendor/bin/phpunit
```

CI runs the suite on PHP 7.4 and 8.3, `composer validate --strict`, `actionlint` on the
workflows and `shellcheck` on the shell scripts; its actions are pinned to commit SHAs.
`tests/Repo/Php74SyntaxTest.php` reads every PHP file for the PHP 8 syntax a 7.4 host
cannot run, so a file no test loads is checked too.

A pull request that changes a path on the risk list (everything but `docs/` other than
the contract and `docs/plugin-behaviour.md`: `.github/review-trail/exempt-paths.txt`; this
README is on it, because its Versioning section is policy every plugin depends on) is red in the `Review trail` job until its
description, or a comment, by someone who may push to the repository carries
`Review: <agent> @ <head SHA> — AKCEPTACJA` for its current head (the full SHA or its first
twelve characters or more); who may push, the description and the comments are read live
from GitHub's API, never from the event's `author_association`. The job runs on
`pull_request_target`, so its workflow, check and list are the base branch's and a pull
request cannot loosen what judges it; it is a trace of the review, not a proof.

## The mock gateway

The real batch route has been open in production since 2026-10-25 and the synchronous one
is still closed (see the contract's status); never test against them. The mock answers as
[the contract's copy](docs/contract.md) describes the two routes, with the checks and error
codes it lists, and verdicts delivered to your webhook, signed the same way, or answered at
once on the synchronous route. Like the gateway in production, it keeps the synchronous
route closed until you open it (`MINOS_MOCK_SYNC=1`). It needs no `composer install`.

```bash
# 1. The API (terminal 1)
export MINOS_MOCK_WEBHOOK_URL=http://localhost:8080/wergiliusz/webhook
php -S 127.0.0.1:8100 -t mock-gateway/public

# 2. The worker that delivers verdicts (terminal 2, same variables)
export MINOS_MOCK_WEBHOOK_URL=http://localhost:8080/wergiliusz/webhook
php mock-gateway/bin/worker.php

# 3. A batch (terminal 3); the second item comes with its conversation context
curl -s http://127.0.0.1:8100/api/v1/b2b/oceny \
  -H 'X-Gateway-Key: wgb2b_atrapa_minos_0000000000000000' \
  -H 'Content-Type: application/json' \
  -d '{"elementy":[{"id":"k-1","tekst":"Świetny wpis!"},
                   {"id":"k-2","tekst":"dzwoń [minos:dane-osobowe=telefon]",
                    "kontekst":[{"rola":"inny","tekst":"Podaj numer."}]}]}'

# 4. One comment, synchronously (start the API with MINOS_MOCK_SYNC=1 to open the route):
#    the verdict is the answer, nothing is queued or delivered
curl -s http://127.0.0.1:8100/api/v1/b2b/ocena \
  -H 'X-Gateway-Key: wgb2b_atrapa_minos_0000000000000000' \
  -H 'Content-Type: application/json' \
  -d '{"tekst":"spadaj [minos:blokuj] [minos:kategoria=nekanie]"}'
```

**Reports.** `POST /api/v1/b2b/zgloszenia` (a wrong-verdict report) and
`POST /api/v1/b2b/zgloszenia/wycofanie` (a consent withdrawn) answer as the contract's copy
describes them, with its refusals. A report without a text answers `przekazanie: bez_tresci`;
one with `zgoda: true` and a text answers as `MINOS_MOCK_RELAY` says: `przekazane` (the
default; the text is kept in `relayed.json` of the data directory, as the review would
keep it), `wylaczone` or `odrzucone`. A withdrawal by `id` or by `wszystkie` deletes those
texts and answers `200` whether or not any was there. `X-Minos-Mock-Error` takes each route's
codes from the contract: `przekazanie_nieudane` (a `502`, nothing counted or kept),
`limit_zgloszen_klucza`, `licznik_niedostepny` on reports; `wycofanie_nieudane`,
`wycofanie_niedostepne`, `limit_wycofan_klucza`, `licznik_niedostepny` on withdrawals.

The paths also answer without `/v1` (`/api/b2b/oceny`, `/api/b2b/ocena`, `/api/b2b/zgloszenia`, `/api/b2b/zgloszenia/wycofanie`), an alias the
gateway documents for its routes; use `/api/v1/…`. Any other path answers
`404 nie_znaleziono`.

The mock never assesses content. **You choose the verdict** with markers in the comment:

| Marker | Effect |
|---|---|
| (none) | `bezpieczne` |
| `[minos:blokuj]` | `zablokowane` |
| `[minos:cenzuruj]` | `ocenzurowane`. In `ocenzurowany`, every `[[fragment]]` becomes `[[█…]]`, `█` per character: the brackets and markers stay, so the masked text is exactly as long as the (trimmed) text you sent, as with the gateway. No `[[…]]`, or nested or unbalanced brackets: no `ocenzurowany`. |
| `[minos:kategoria=<label>]` | adds a category. A label outside the contract's list, or none, is ignored. `samookaleczenie` also sets `wsparcie`. |
| `[minos:wsparcie]` | `wsparcie` without a category, as the gateway sends it for a crisis it cannot name |
| `[minos:dane-osobowe=<rodzaj>]` or `[minos:dane-osobowe=<rodzaj>:<reakcja>]` | the `dane_osobowe` section (`reakcja` is `ukryj` unless you name another), with a kind and a reaction from the contract's lists. As with the gateway, only for a comment sent with a `kontekst`, and never with `zablokowane` or `nieocenione`. |
| `[minos:nieocenione]` | `status: nieocenione` (exactly `{"status":"nieocenione"}` on the synchronous route) |
| `[minos:bez-wersji]` | `wersja: null` |
| `[minos:dwa-razy]` | delivered twice (at-least-once delivery) |
| `[minos:zly-podpis]` | signed with a wrong secret |
| `[minos:stary-podpis]` | signed ten minutes ago |
| `[minos:nieczytelne]` | signed with the right secret, but the body is the payload cut in half: a delivery that verifies and is no payload (`parse` returns `null`) |
| `[minos:cisza]` | never delivered; the entry disappears with its TTL |

`nieocenione` wins over `blokuj`, and `blokuj` over `cenzuruj`. The five delivery markers
(`dwa-razy`, `zly-podpis`, `stary-podpis`, `nieczytelne`, `cisza`) mean nothing on the
synchronous route, which delivers nothing. The worker signs every attempt at the moment it
is made, however long its pass over the queue takes.

To test error handling, send the mock-only header `X-Minos-Mock-Error: <kod>` with a code
from that route's error table in the contract: for example `kolejka_pelna` or
`limit_minutowy_klucza` on the batch route, `silnik_przeciazony` or `tylko_klucze_platne`
on the synchronous one. A code the route never sends (`kolejka_pelna` on the synchronous
route, say) answers `400 atrapa_nieznany_kod`. Two values that are no code exist for the
mock alone, on every B2B route, for what a proxy in front of a gateway may answer:
`503-bez-kodu` (a `503` whose `blad` has no `kod`) and `503-nie-json` (a `503` whose body
is HTML, not JSON). Tell a `503` by its status, never by its body. The gateway's three
key-store `503`s (`klucz_odtwarzany`, `magazyn_kluczy_nieuzgodniony`, `magazyn_niedostepny`)
are codes of the contract, so the header asks for them like any other, on every B2B route (the
batch, the synchronous one, reports and withdrawals); the mock answers them before its synchronous route's switch, as the gateway does before routing,
with `ponow_za_s` in the body and the same number in a `Retry-After` header (no other
refusal has one). They are transient: test that the key stays configured and the comment
stays pending. The header is read after the key, so a missing or
unknown key still gets `401 brak_klucza`. On the synchronous route it is read after the
route's switch and the key's class, as the gateway checks them first: a closed route
answers `404 nie_znaleziono` and a free key `403 tylko_klucze_platne`, whatever the header
asks for, except for the key store's three `503`s, which come before both.

### Scenarios

A plugin under test cannot send `X-Minos-Mock-Error`. For it, the mock reads
`scenario.json` in its data directory (`MINOS_MOCK_DATA_DIR`) at every request, so a test
writes the file while the mock runs, and no restart is needed. The file is a JSON object from
a route to its steps; the routes are `oceny`, `ocena`, `zgloszenia` and `wycofanie` (the last
segment of the path):

```json
{ "zgloszenia": ["bez-odpowiedzi"], "wycofanie": "brak_klucza" }
```

- **A list** gives one step to each request of the route, in order, and then the route answers
  as usual. The mock removes each step it took, so the file says what is left. An empty string
  in the list is a request answered as usual.
- **A string** gives the same step to every request until you change the file. No file or `{}`
  plans nothing.

Write the file whole: `file_put_contents($file, $json, LOCK_EX)` in PHP, or a temporary file
and a `rename` in any language. A plain write empties the file first, and a request that comes
at that moment is refused like any other broken file.

A step is any value `X-Minos-Mock-Error` takes on that route, and the header takes these too:

| Step | What the request gets |
|---|---|
| a code of the route's error table | that refusal, as with the header |
| `503-bez-kodu`, `503-nie-json` | the two mock-only `503`s above |
| `bez-odpowiedzi` | the request is handled in full (a text relayed, a comment queued, a consent withdrawn), then the connection is closed without a byte: no status, no body |
| `wolno:<seconds>` | handled at once and answered as usual, that many seconds later: 1 to 60, a longer one is refused |

The situations a plugin's consent rules (R3 to R7, F11) are tested on:

| Situation | `scenario.json` |
|---|---|
| the text was taken, the answer never came | `{"zgloszenia": ["bez-odpowiedzi"]}`; `relayed.json` then holds the text |
| the key is unknown when the withdrawal goes | `{"wycofanie": "brak_klucza"}` for as long as the file stands |
| a slow answer | `{"zgloszenia": ["wolno:5"]}`; above the plugin's own time-out it is a time-out |
| the key store fails three times, then works | `{"wycofanie": ["magazyn_niedostepny", "klucz_odtwarzany", "magazyn_kluczy_nieuzgodniony"]}` |

A request without the mock's key gets its `401` and takes no step, and one with the header
takes none either. A file that is not such an object (an empty one included), and a step the
route does not know, answer `400 atrapa_nieznany_kod`: a typo never passes for a success. The
one exception is `ocena`, whose own refusals come first: while the route is closed, or the key
is free, its `404` or `403` is the answer and the step is used up. PHP's built-in server
takes one request at a time, so a second request waits for a slow answer to end; to send one
meanwhile, start the server with `PHP_CLI_SERVER_WORKERS=4` (on PHP 7.4 the workers may
outlive the process you stop: stop its process group).

**What the mock received.** With `MINOS_MOCK_REQUESTS=1` the mock appends every request to
`requests.jsonl` in its data directory, one JSON object a line, as it handles it and before it
answers:

| Field | Meaning |
|---|---|
| `received_at` | unix seconds, with milliseconds |
| `path`, `route` | the path, and the route's name as above (`null` for any other path) |
| `key` | `known`, `unknown` or `none`: never the key |
| `scenario` | the step or the header's value it got, or `null` |
| `body` | the JSON object sent, or the raw text when it was none |
| `status`, `kod` | the answer's; both `null` for `bez-odpowiedzi`, `kod` `null` on a success |
| `delay_s` | the seconds the answer was held back after this line was written |

`relayed.json` says what the review holds now, `requests.jsonl` what was sent, texts
included: a withdrawal does not touch it. Whether a client withdrew while a slow report was still
unanswered (R6) shows only here, in `received_at` and `delay_s`: the slow report's text is
relayed at once, so the withdrawal deletes it. Both files are yours to delete between tests.

**Another key.** A key withdraws only what it relayed. Restart the mock with another
`MINOS_MOCK_KEY` on the same data directory: `wszystkie: true` under the new key is a `200`,
and the old key's texts stay in `relayed.json` until the old key withdraws them.

### The order of the checks

On the batch route, a refusal before the webhook's check comes from the key
(`401 brak_klucza`), the body's size (`413 za_duze_zadanie`) or a body that is not a JSON
object (`400 bledne_wejscie`); then `403 brak_webhooka` when no webhook is set; then the
batch, item by item; then each item's profile; then each item's `kontekst`; then the
queue's room.

A comment's profile must be on the key's list (`MINOS_MOCK_PROFILES`) **and** on the B2B
list of the contract, as with the gateway: a profile off the B2B list is refused even when
the key lists it, also as the key's first profile. A queued comment whose profile the key no
longer allows when the worker reaches it (you changed `MINOS_MOCK_PROFILES` meanwhile) is
delivered as `nieocenione`.

### Settings (environment)

| Variable | Default |
|---|---|
| `MINOS_MOCK_WEBHOOK_URL` | none. Without it, every batch gets `403 brak_webhooka`. |
| `MINOS_MOCK_WEBHOOK_SECRET` | `atrapa-minos-sekret-webhooka-tylko-lokalnie` |
| `MINOS_MOCK_KEY` | `wgb2b_atrapa_minos_0000000000000000` |
| `MINOS_MOCK_KEY_CLASS` | `b2b_paid`. With `b2b_free` (or any other value) the synchronous route, once opened (`MINOS_MOCK_SYNC=1`), answers `403 tylko_klucze_platne`; closed, it answers `404 nie_znaleziono` whatever the class. Batches are accepted either way. |
| `MINOS_MOCK_SYNC` | `0`: the synchronous route is closed, as in production, and answers `404 nie_znaleziono` to the key. `1` opens it. |
| `MINOS_MOCK_RELAY` | `przekazane`. What the stand-in for the review does with a report's consented text: `przekazane`, `wylaczone` or `odrzucone`; another value means the default. |
| `MINOS_MOCK_PROFILES` | `forum_adult,forum_teen` (the first is the default) |
| `MINOS_MOCK_MAX_ITEMS` / `MINOS_MOCK_MAX_CHARS` / `MINOS_MOCK_QUEUE_MAX` | `20` / `3000` / `350`, the gateway's |
| `MINOS_MOCK_TTL_S` | `900` |
| `MINOS_MOCK_DELAY_S` | `2`: seconds before the first delivery attempt |
| `MINOS_MOCK_BACKOFF_S` | `5`: first retry pause, which doubles up to 120 s |
| `MINOS_MOCK_WEBHOOK_TIMEOUT_S` | `10`, the gateway's |
| `MINOS_MOCK_REQUESTS` | `0`. `1` records every request in `requests.jsonl` ([Scenarios](#scenarios)). |
| `MINOS_MOCK_DATA_DIR` | `<temp>/minos-mock`: `queue.json`, `relayed.json` (with `relayed-keys.json`: digests of the keys that relayed each text), `requests.jsonl`, and `scenario.json`, which you write |

**Where the mock differs from the gateway:**
- It keeps its queue, conversation contexts included, as plain JSON on your disk, so
  **never send real users' comments to it**. It keeps `meta` as sent; the gateway keeps
  only the five known fields.
- It delivers to any URL, `http://localhost` included. The gateway delivers only over
  `https`, to hosts on the key's list that resolve to public addresses.
- It has one key and one webhook, both from the settings. Another surface's key, and so
  `403 nie_ta_powierzchnia`, exists only through `X-Minos-Mock-Error`.
- It does not simulate the key's rate limits, the shared ceiling or the queue's readiness;
  use `X-Minos-Mock-Error` instead. The `ponow_za_s` of a forced refusal is the mock's
  number.
- It does not pace its verdicts (about 30 a minute in the gateway): each comment is
  delivered `MINOS_MOCK_DELAY_S` after it was accepted. It retries a failed delivery up to
  the entry's TTL itself; the gateway stops a margin before it.
- It answers the synchronous route at once, from the markers; the gateway waits for its
  engine there, up to 20 seconds, or 30 with the context question (see the contract).
- It counts nothing and keeps no report but the consented text the relay took, as plain JSON
  (`relayed.json`), so that a test can see a withdrawal work; the gateway keeps none of it.
  It has no report or withdrawal pools: `limit_zgloszen_klucza` and `limit_wycofan_klucza`
  come only through `X-Minos-Mock-Error`.
- It closes a connection without an answer, answers late or repeats a refusal only when
  `scenario.json` or the header says so, and records requests only with
  `MINOS_MOCK_REQUESTS=1`; the gateway has none of this. `bez-odpowiedzi` is tested on
  Linux; a system that cannot close a connection that way answers a `400` instead.
- It never assesses content: no personal data is replaced, and the `dane_osobowe` section
  comes only from its marker.
- Where the contract places no check (the body's size and the JSON against the webhook,
  `kontekst` in a batch), the order above is the mock's.
