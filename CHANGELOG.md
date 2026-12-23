# Changelog

What changes in `minos-moderation/client-php`, release by release. The version policy is at
the end of this file.

## 0.3.1

The shared rules for reporting a verdict and withdrawing consent, made precise enough to
test, and the mock gateway's scenarios to test them with. Documentation and mock only:
`src/`, the contract's copy and `vectors/` are those of 0.3.0, so a plugin on `^0.3` takes
it with a lock update; the rules it then follows are the extended ones. It is a patch under
the version policy: no public method changes and the contract's copy is unchanged. Most of
the rules narrow what a plugin may do; one widens it: a withdrawal may now end unconfirmed
(R6: after 30 days of `401 brak_klucza` or of a key that is gone, or at once when it covers
nothing), where 0.3.0 kept it until the configuration was mended.

### The package

- `docs/plugin-behaviour.md` extends these rules (2026-12-23); no identifier is new:
  - **R3**: the report's row, the consent, the switch and the key are read from the database
    directly before each report.
  - **R5**: a run takes a row by one conditional write, never writes a deleted one back,
    measures its age by the real clock, and stops when the key was replaced.
  - **R6**: a text sent without an answer counts as relayed; a withdrawal is repeated after a
    report that ended, however it ended, once it was sent; a replaced key is withdrawn under
    itself, and a `200` under another key ends nothing; `401 brak_klucza` on a withdrawal is
    stated apart from the other `4xx`, with an end after 30 days; so are a key that is gone
    and a withdrawal that covers nothing; a failed withdrawal is logged and shown to a
    person, without the text and the key.
  - **R7**: the order of leaving (the job, the leaving state, the withdrawal), on every site of
    an installation of many, and what ends the leaving state; an uninstall with a key set
    always sends `wszystkie: true`, before any single withdrawal.
  - **F11**: it holds for reports and withdrawals too.
- **D1** is extended: a test a compliance table names fails with its code taken out.

### The mock gateway

- `scenario.json` in the data directory gives the next requests of a route their answers, for
  a plugin that cannot send `X-Minos-Mock-Error`: one step a request from a list, or the same
  one for every request. The README's "Scenarios" is the manual.
- Two new values, in the file and in the header: `bez-odpowiedzi` (the request is handled,
  then the connection is closed without an answer) and `wolno:<seconds>` (1 to 60: handled at
  once, answered late).
- `MINOS_MOCK_REQUESTS=1` records every request in `requests.jsonl`: when it came, its route
  and body, whether its key was the mock's, and what it was answered.
- A withdrawal reaches only the texts its key relayed, also after a restart with another
  `MINOS_MOCK_KEY` on the same data directory; `relayed.json` keeps its shape.
- Without the file, the values and the variable, and with one key, the mock answers as in
  0.3.0.

### Known differences from the gateway

Those of 0.3.0. The scenarios and the record of requests are the mock's alone.

## 0.3.0

The contract's copy brought up to the gateway's documentation of its report routes (opened
by the gateway on 2026-12-07) and of its key-store `503`s (since 2026-11-09), with the mock
and the shared plugin rules that follow. `src/` is that of 0.2.1: **no public method
changes**, so a plugin needs no code change to read a verdict. It is a minor version under
the version policy (a contract copy brought up to the gateway), so a plugin on `^0.2` does
not take it by itself: it moves to `^0.3` in a change of its own, and implements the new
rules (F11, R1 to R7) there.

### The contract

- **Wrong-verdict reports and consent withdrawal** (client-php#17):
  `POST /api/v1/b2b/zgloszenia` (the two labels, the verdict's `wersja`, the `profil`, and the
  comment's text only with `zgoda: true`; the answer says whether the text was relayed:
  `przekazane`, `bez_tresci`, `wylaczone`, `odrzucone`) and
  `POST /api/v1/b2b/zgloszenia/wycofanie` (one report by `id`, or `wszystkie: true`), with
  every new code: `bledna_wersja`, `bledna_etykieta`, `brak_roznicy`, `brak_zgody`,
  `tekst_bez_zmiany_kwalifikacji`, `limit_zgloszen_klucza`, `licznik_niedostepny`,
  `przekazanie_nieudane`, `limit_wycofan_klucza`, `wycofanie_niedostepne` and
  `wycofanie_nieudane`. A report sent twice is counted twice; a `502 przekazanie_nieudane`
  was not counted and is sent again; a withdrawal is retried until a `200`.
- **The key store's three `503`s** (client-php#16): `klucz_odtwarzany` and
  `magazyn_kluczy_nieuzgodniony` (300 s), `magazyn_niedostepny` (30 s), answered before routing
  on every B2B route, the report routes included, with `ponow_za_s` in the body and the same number in a `Retry-After`
  header (the only refusals with one; the sentences that said no header ever comes are
  corrected). They are transient: the comment stays pending and the key stays configured;
  only `401` says the key itself is refused.
- **The global B2B ceiling** (client-php#18) is no longer copied by hand: the contract cites
  the gateway's facts file (`gateway-facts.v1.json`, `b2b.limits.GATEWAY_B2B_RATE_GLOBAL_HOUR`,
  window `b2b.global_hour_window` = `clock_hour_utc`) as the source of the number, and says the
  window is the clock hour in UTC.
- The status says what the copy follows: 2026-10-28 plus the key-store `503`s and the report
  routes, each with its date. Everything else in the copy is unchanged.

### The vectors

- `vectors/public-api.v1.json`: the gateway's export of its public API (`public-api/v1`,
  its own `sha256` field over `body`, keys sorted, is `6d2b6cb72bb8ca1b15122a60bf1ad8eddd4b46584d7a2d4f5c9f8c8fc9a048dc`), byte for byte.
  The tests hold the contract's codes, statuses and `przekazanie` values to it, and the
  library's category labels to its `B2bCategory`. It carries the answers and codes of the
  report routes, not their request schema.
  Its closed list of error codes does not yet name the key store's three `503`s, which the
  gateway's documentation does (a difference of the gateway's own; the file stays as it is).

### The package

- `docs/plugin-behaviour.md` adds **F11** (a `503` never invalidates the key; the
  administrator sees the `kod` and that the plugin waits) and **R1** to **R7**, the rules for
  reporting a moderator's decision against a verdict and for withdrawing consent: what is
  reported and when, what is sent, the consent setting (off by default), what each answer
  means, one report per decision, a withdrawal that is never dropped (also with the plugin
  switched off), and withdrawing everything before the key is revoked or the plugin
  uninstalled, without blocking the uninstall on a gateway that keeps refusing.
- **F3 is extended** (2026-12-20): a withdrawal of consent (R6) is the one thing a switched-off
  plugin still sends and retries; waiting reports are kept, not sent (R4), and fall under A8.
- The README names the new routes in the mock's manual and the vectors folder.

### The mock gateway

- Both report routes with every refusal; `MINOS_MOCK_RELAY` (`przekazane`, `wylaczone`,
  `odrzucone`) sets the relay's answer for a consented text, and `relayed.json` in the data
  directory keeps those texts so that a test sees a withdrawal by `id` and by `wszystkie`
  work (a mock-only difference: the gateway keeps none of it).
- `X-Minos-Mock-Error` takes each new route's codes, and the three key-store codes on every
  route, answered before the synchronous route's switch, with `Retry-After`.

### Known differences from the gateway

The mock has no report or withdrawal pools (`limit_zgloszen_klucza` and `limit_wycofan_klucza`
come only through `X-Minos-Mock-Error`), no clock-hour ceiling, a withdrawal that still
answers `200` with `MINOS_MOCK_RELAY=wylaczone` (`wycofanie_niedostepne` comes only through
`X-Minos-Mock-Error`), and answers a forced
`przekazanie_nieudane` without simulating a relay. A plugin built on 0.2.x keeps working: it
reports nothing, so it never meets the new routes.

## 0.2.1

The shared plugin rules after the plugins' series of 2026-11-05, so that the rules the
plugins' compliance tables cite ship with a tag (D1: a plugin follows the version its pin
carries). Documentation only: `src/`, the contract's copy, `vectors/` and the mock gateway
are those of 0.2.0, so a plugin on `^0.2` takes it with a lock update and nothing else. It
is a patch under the version policy: no public method changes, the contract's copy is
unchanged, and the one new rule narrows what a receiver may answer (it refuses more, never
less).

### The package

- `docs/plugin-behaviour.md` adds **F10**: the receiver answers `2xx` only once the verdict
  is stored (applied, or recorded for the work that applies it) or once it knows there is
  nothing to store (a repeated delivery, an older revision's verdict); a page the platform
  serves in place of the plugin's answer (a maintenance mode, a closed forum, a read-only
  mode, a load limit) must be a non-`2xx`, which the gateway retries.
- The same file, as worded on 2026-11-05: A7 (the signal is active, that is seen in the
  moderation queue or list without opening the post, and comes also after a person's
  decision, which it leaves standing; with `ocenzurowane` the mask is still published, and
  a mask that cannot be applied leaves a published post published), A2e (a published post
  with `wsparcie` is not held for a failed mask), F7 (punctuation the reader sees is text),
  S1 and S2 (a labelled link is sent as its label alone; an image's address is not a link,
  neither counted in `meta.links` nor listed in `meta.link_domains`), S3 (Discourse's
  accepted exemption for an edit in the review queue) and D1 (an exemption the owner
  accepted names the issue that accepted it; an optional rule not implemented is no
  exemption). The rules' table dates each change.

### Outside the package

- CI: the `Review trail` job (`.github/workflows/review-trail.yml`, its check and exempt
  list in `.github/review-trail/`) is red for a pull request that changes a path on the
  risk list until it carries `Review: <agent> @ <head SHA> — AKCEPTACJA` for its head; the
  README says which paths need none. A session hook refuses staging the whole work tree
  (`git add -A`, `git add -u` without a path, `git commit -a`). Neither reaches the release
  archive, which leaves out `.github/`, `.claude/` and `tests/`.

## 0.2.0

The contract's copy brought up to the gateway's documentation of 2026-10-28, the mock with
it, and what the library reads of the new verdict. Tagged after 0.1.0; a plugin moves to
`^0.2` in a change of its own (see the version policy).

### The contract

- `docs/contract.md` follows the gateway's documentation as of 2026-10-28 (0.1.0: as of
  2026-10-01). New in it: the optional conversation context of a comment (`kontekst`, at
  most 8 entries `{rola: autor|inny, tekst}` of 500 characters) with its refusals
  `400 bledny_kontekst` and `413 za_duzy_kontekst`; the `dane_osobowe` section of a
  verdict (`{rodzaj, reakcja}`) for a comment sent with a context; the body ceilings that
  fit it (1,727,104 bytes for a batch, 101,920 for the synchronous route); `wsparcie` also
  for a crisis under a category the gateway cannot name; the B2B list of profiles
  (`forum_adult`, `forum_teen`, `blog_comments`, `ig_comments`, `api_generic`) and
  `403 profil_niedozwolony` for any other, even one the key lists; personal data replaced
  before the engine reads a comment, and `nieocenione` when that step cannot vouch for a
  text or the key no longer allows a queued comment's profile; the queue of 350 comments
  assessed about 30 a minute; the synchronous route's own switch (closed in production)
  and its answer times with a context (30 s, 42 s with two engines); a failed DNS lookup as
  a failed, retried delivery, and the webhook address checks (`@`, a backslash, whitespace
  and control characters refused, the delivery going to the rebuilt URL); the TTL, 15
  minutes by default and at most 30.
- A plugin built on the 0.1.0 copy keeps working: it sends no context, so it meets neither
  the new refusals nor the section, and every new `nieocenione` goes to its fail-open or
  fail-closed setting. The copy's status says why, item by item.

### The library, `Minos\Client`

- `WebhookPayload::parse` returns one more key, `dane_osobowe`: `[]` without the section,
  else `['rodzaj' => ?string, 'reakcja' => string]`. A `reakcja` it does not know reads as
  `nieocenione`, and a kind it does not know is kept. The lists are the new constants
  `WebhookPayload::PERSONAL_DATA_KINDS` and `PERSONAL_DATA_REACTIONS`. A plugin that reads
  the other keys is unaffected.
- `WebhookPayload::parse` fails closed on two more shapes the contract never sends: an
  `ocenzurowany` that is empty or masks nothing (no `█`) reads as absent, so the plugin
  holds the comment instead of publishing it, and `kategorie` is read only from a JSON
  list (an object names no category). An unknown category label is still kept.

- `Signature::check($secret, $header, $body, $now, $toleranceS = 300)`, new and additive:
  the answer of `verify` with its reason, `Signature::OK`, `MALFORMED`, `STALE` or
  `MISMATCH`, for the administrator's log (never for the HTTP answer). `check(...) === OK`
  exactly when `verify(...)` is true; `verify` stays the contract's reference verifier,
  unchanged, and neither guards an empty secret (the caller does).
- The README names the public API ("Versioning") and what the library does at the edges;
  `tests/Repo/PublicApiTest.php` holds the API to a declared list.

### The mock gateway

- The new codes, ceilings and checks of the contract: the context and its refusals, the B2B
  list of profiles, a queue of 350 by default, a 10 s delivery timeout. A batch is checked
  as the contract orders it: every item's shape, id, text and length, then every item's
  profile, then every item's context; a JSON object is no longer taken for a list, nor a
  list for an object.
- The synchronous route is closed by default, as in production: `404 nie_znaleziono` to
  the key. `MINOS_MOCK_SYNC=1` opens it.
- New markers: `[minos:wsparcie]` (support without a category) and
  `[minos:dane-osobowe=<rodzaj>[:<reakcja>]]` (the section, for a comment sent with a
  context). A `[minos:kategoria]` without a label is ignored instead of breaking the route
  and the worker.
- One broken queue entry no longer stops the worker: it is reported `blad` and dropped. A
  queued comment whose profile the key no longer allows is delivered as `nieocenione`.
- The worker signs every attempt when it is made: a long pass over slow receivers no longer
  sends signatures already stale. Its category list is the library's
  (`WebhookPayload::CATEGORIES`), no longer a copy.
- Mock-only failures to test against: `X-Minos-Mock-Error: 503-bez-kodu` and
  `503-nie-json` on both routes, and the `[minos:nieczytelne]` delivery, signed but no
  payload.

### The package

- `docs/plugin-behaviour.md`, new: the rules every Minos plugin shares, from the plugins'
  security reviews of 2026-09-30 and the owner's decisions of 2026-10-28, each with a stable
  identifier (`F1`…`D2`) that the plugins' compliance tables map to their code and tests.
  It is their one public source; a change to one rule is a decision for every plugin.
  Three rules were made precise after the plugins' reviews, so a plugin that mapped them
  before 0.2.0 re-checks F7, A8 and S1: F7 (a bare URL the reader sees is text; a post
  whose only visible content is an image, a video, an attachment or a link with no visible
  label goes to the failure mode and nothing is sent, even when the image carries an `alt`
  or `title`), A8 (the 30 days cover the plugin's own data; what the platform keeps in its
  own records follows the forum's rules, and each plugin's README names what outlives the
  30 days) and S1 (`title` and `alt` hints are sent next to their word; an `href`, an HTML
  comment and an attribute the sanitiser removes are never added). P1 was reworded so that
  it names no tag.
- The release archive leaves out `tests/`, `.claude/`, `.github/`, the `CLAUDE.md` files and
  `phpunit.xml.dist`; it keeps `src/`, `docs/`, `vectors/` and `mock-gateway/`, which the
  plugins use from `vendor/`.

## 0.1.0

The first tagged release: what the Minos PHP plugins bundle and pin with `^0.1`. PHP 7.4 or
later, no dependency beyond `ext-json`; CI runs the suite on PHP 7.4 and 8.3.

### The library, `Minos\Client`

- `Signature::verify($secret, $header, $body, $now, $toleranceS = 300)`: whether a
  delivery carries a valid `X-Wergiliusz-Podpis`. It accepts only a well-formed header, a
  timestamp within five minutes of the receiver's clock and a matching HMAC-SHA256 of
  `"<t>.<body>"`, compared in constant time. It is the contract's reference verifier,
  unchanged, and is tested on the gateway's own vector.
- `Signature::sign($secret, $body, $timestamp)`: the header value the gateway would send.
  The mock and the tests use it; a plugin never needs it.
- `WebhookPayload::parse($body)`: a verified body read into one shape (`id`, `status`,
  `kwalifikacja`, `kategorie`, `ocenzurowany`, `wsparcie`, `wersja`), or `null` for a body
  that is not a payload. It fails closed: an unknown `status` or `kwalifikacja` reads as
  `nieocenione`, never as a verdict. An unknown category is kept, because the gateway's
  list grows, and a key it does not know is ignored.
- The wire values as constants: `Signature::HEADER`, `Signature::DEFAULT_TOLERANCE_S`,
  `WebhookPayload::ASSESSED`, `UNASSESSED`, `QUALIFICATIONS` and `CATEGORIES`.

### Also in the package

- `docs/contract.md`, the contract from the client's side: the requests, the errors, the
  webhook, the signature and a plugin's receiving checklist. Its status at this release:
  the batch route, `POST /api/v1/b2b/oceny`, has been open in production since 2026-10-25
  and is the route the plugins use; the synchronous route, `POST /api/v1/b2b/ocena`, stays
  closed in production (`404 nie_znaleziono`) until a decision of its own. The sections
  describe both routes as the gateway documented them on 2026-10-01.
- `vectors/signature.json`, the gateway's signature vector, byte for byte.
- `mock-gateway/`, a local stand-in for both routes and for the delivery worker, to develop
  plugins against. It never assesses content: the verdict comes from markers in the
  comment.

### Known differences from the gateway

**The empty-secret guard is the caller's.** `Signature::verify`, like the reference
verifier it copies, takes any secret, an empty one included, and anyone can sign with an
empty secret. A receiver refuses a delivery when no secret is stored, before it verifies;
the README's example shows how.

**The contract copy, and the mock that follows it, describe the gateway as of 2026-10-01.**
Not yet in this copy (planned for 0.2.0):

- the optional conversation context of a comment (`kontekst`), its refusals
  `400 bledny_kontekst` and `413 za_duzy_kontekst`, and the higher body ceilings that fit
  it: 1,727,104 bytes for a batch and 101,920 for the synchronous route;
- the personal-data note in a verdict (`dane_osobowe`), for a comment sent with that
  context; `parse` ignores it;
- personal data replaced before the engine reads a comment, and a new cause of
  `nieocenione` when that step cannot vouch for a text;
- `wsparcie` also for a crisis the gateway cannot name a category for;
- the fixed list of profiles a B2B key may use (the forum profiles are on it):
  `403 profil_niedozwolony` for any other, and `nieocenione` for a queued comment whose
  profile is no longer allowed;
- the queue: 350 comments and about 30 assessments a minute (the mock's queue holds 500
  by default, and the mock does not pace its verdicts);
- the synchronous route's own switch: the mock serves the route, the gateway keeps it
  closed.

A plugin built on this copy keeps working: it sends no context, a key it does not know is
ignored, and every new `nieocenione` goes to its fail-open or fail-closed setting. The
contract's status says why, item by item.

The mock also differs by design, as the README lists: it keeps its queue as plain JSON on
disk, delivers to any URL, does not simulate the rate limits and answers the synchronous
route at once.

## Version policy

Until 1.0.0, the minor number carries the changes a plugin may have to follow: a new or
changed public method, or a contract copy brought up to the gateway's documentation (0.2.0,
0.3.0, …). A patch (0.1.1, …) only fixes or narrows: a change that makes the library
refuse more, failing closed, is a patch, because a plugin that follows the contract never
depends on what was accepted before. From 0.2.0 the PHP plugins require `^0.2`, that is at
least 0.2.0 and below 0.3.0: they take every patch, and a minor version only in a change of
their own.
