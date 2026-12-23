<?php

declare(strict_types=1);

namespace Minos\Mock;

/**
 * Settings of the mock gateway, read from `MINOS_MOCK_*` environment variables.
 *
 * The defaults are the gateway's (20 items, 3000 characters, a 900 s TTL, a queue of 350, a
 * 10 s delivery, the synchronous route closed), so a plugin that works against the mock
 * meets the same limits in production. The mock has ONE key and ONE webhook, both set here —
 * the real gateway keeps them in its key store, one record per client, with its class.
 */
final class Config
{
    /** @var string The only B2B key the mock accepts (`X-Gateway-Key`). */
    public $key;

    /**
     * @var string The key's class. Only {@see KEY_CLASS_PAID} may use the synchronous route;
     *     `b2b_free`, or any other value, gets `403 tylko_klucze_platne` there.
     */
    public $keyClass;

    /**
     * @var array<int,string> Profiles the key's record lists; the first is the default. Only
     *     those on {@see B2B_PROFILES} can be used ({@see allowsProfile}).
     */
    public $profiles;

    /** @var string|null Where verdicts go; null makes every batch `403 brak_webhooka`. */
    public $webhookUrl;

    /** @var string The secret deliveries are signed with. */
    public $webhookSecret;

    /** @var int Items one request may carry. */
    public $maxItems;

    /** @var int Characters one item may have. */
    public $maxChars;

    /** @var int Entries the queue holds at most; above it `429 kolejka_pelna`. */
    public $queueMax;

    /** @var int Seconds an entry lives; after that it disappears, delivered or not. */
    public $ttlS;

    /** @var int Seconds between accepting an item and its first delivery attempt. */
    public $delayS;

    /** @var int The first retry pause, in seconds; it doubles up to {@see MAX_BACKOFF_S}. */
    public $backoffS;

    /** @var int Timeout of one delivery, in seconds. */
    public $webhookTimeoutS;

    /** @var string Directory of the queue file. */
    public $dataDir;

    /**
     * @var bool Whether the synchronous route is open. Closed (the default, as the gateway
     *     keeps it in production), it answers `404 nie_znaleziono` to the key.
     */
    public $syncOpen;

    /**
     * @var string What the stand-in for the review does with a consented report text:
     *     {@see RELAY_TAKEN} (the default), {@see RELAY_OFF} or {@see RELAY_REFUSED}.
     */
    public $relay;

    /** @var bool Whether every request is appended to {@see requestsPath}. */
    public $logRequests;

    /** The relay takes the text: `przekazanie: przekazane`. */
    public const RELAY_TAKEN = 'przekazane';

    /** The relay is off on this gateway: `przekazanie: wylaczone`, the text dropped. */
    public const RELAY_OFF = 'wylaczone';

    /** The relay refuses the text for good: `przekazanie: odrzucone`, counted all the same. */
    public const RELAY_REFUSED = 'odrzucone';

    /** The longest pause between two delivery attempts (the real gateway's 2 min). */
    public const MAX_BACKOFF_S = 120;

    /** The class of a paid key, the only one the synchronous route accepts. */
    public const KEY_CLASS_PAID = 'b2b_paid';

    /** The default key: recognisably a mock, shaped like a real one (`wgb2b_…`). */
    public const DEFAULT_KEY = 'wgb2b_atrapa_minos_0000000000000000';

    /** The default webhook secret — for local work only, like everything here. */
    public const DEFAULT_SECRET = 'atrapa-minos-sekret-webhooka-tylko-lokalnie';

    /**
     * The profiles a B2B key may use at all (`docs/contract.md` → The key): any other is
     * refused with `403 profil_niedozwolony`, even when the key's record lists it.
     */
    public const B2B_PROFILES = ['forum_adult', 'forum_teen', 'blog_comments', 'ig_comments', 'api_generic'];

    /** Entries a comment's conversation context (`kontekst`) may have. */
    public const MAX_CONTEXT_ENTRIES = 8;

    /** Characters one context entry may have. */
    public const MAX_CONTEXT_CHARS = 500;

    /**
     * Reads the configuration.
     *
     * @param array<string,string>|null $env Variables to read instead of the process
     *     environment (tests).
     * @return self The configuration.
     */
    public static function fromEnv(?array $env = null): self
    {
        $get = static function (string $name, string $default) use ($env): string {
            $value = $env !== null ? ($env[$name] ?? false) : getenv($name);
            return is_string($value) && trim($value) !== '' ? trim($value) : $default;
        };
        $int = static function (string $name, int $default) use ($get): int {
            $value = $get($name, (string)$default);
            return ctype_digit($value) ? (int)$value : $default;
        };

        $cfg = new self();
        $cfg->key = $get('MINOS_MOCK_KEY', self::DEFAULT_KEY);
        $cfg->keyClass = $get('MINOS_MOCK_KEY_CLASS', self::KEY_CLASS_PAID);
        $cfg->profiles = array_values(array_filter(array_map('trim',
            explode(',', $get('MINOS_MOCK_PROFILES', 'forum_adult,forum_teen'))), 'strlen'));
        $url = $get('MINOS_MOCK_WEBHOOK_URL', '');
        $cfg->webhookUrl = $url === '' ? null : $url;
        $cfg->webhookSecret = $get('MINOS_MOCK_WEBHOOK_SECRET', self::DEFAULT_SECRET);
        $cfg->maxItems = $int('MINOS_MOCK_MAX_ITEMS', 20);
        $cfg->maxChars = $int('MINOS_MOCK_MAX_CHARS', 3000);
        $cfg->queueMax = $int('MINOS_MOCK_QUEUE_MAX', 350);
        $cfg->ttlS = $int('MINOS_MOCK_TTL_S', 900);
        $cfg->delayS = $int('MINOS_MOCK_DELAY_S', 2);
        $cfg->backoffS = max(1, $int('MINOS_MOCK_BACKOFF_S', 5));
        $cfg->webhookTimeoutS = max(1, $int('MINOS_MOCK_WEBHOOK_TIMEOUT_S', 10));
        $cfg->dataDir = $get('MINOS_MOCK_DATA_DIR',
            rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'minos-mock');
        $cfg->syncOpen = $get('MINOS_MOCK_SYNC', '0') === '1';
        $relay = $get('MINOS_MOCK_RELAY', self::RELAY_TAKEN);
        $cfg->relay = in_array($relay, [self::RELAY_TAKEN, self::RELAY_OFF, self::RELAY_REFUSED], true)
            ? $relay : self::RELAY_TAKEN;
        $cfg->logRequests = $get('MINOS_MOCK_REQUESTS', '0') === '1';
        return $cfg;
    }

    /**
     * Whether the key is a paid one. An unknown class is not: a typo in
     * `MINOS_MOCK_KEY_CLASS` shows up as a refusal, not as a quietly paid key.
     *
     * @return bool True for {@see KEY_CLASS_PAID} alone.
     */
    public function isPaidKey(): bool
    {
        return $this->keyClass === self::KEY_CLASS_PAID;
    }

    /**
     * What a request's key is to the mock, without the key itself.
     *
     * @param string|null $key The `X-Gateway-Key` header, or null.
     * @return string `known` for the configured key alone, `unknown`, or `none`.
     */
    public function keyState(?string $key): string
    {
        if ($key === null || $key === '') {
            return 'none';
        }
        return hash_equals($this->key, $key) ? 'known' : 'unknown';
    }

    /**
     * Whether a comment may be assessed under a profile: one on the B2B list AND on the key's
     * own list, as the gateway checks it on every request and again before it assesses a
     * queued comment.
     *
     * @param string $profile The profile.
     * @return bool True when both lists name it.
     */
    public function allowsProfile(string $profile): bool
    {
        return in_array($profile, self::B2B_PROFILES, true) && in_array($profile, $this->profiles, true);
    }

    /**
     * The file of the texts the relay took.
     *
     * @return string Its path.
     */
    public function relayedPath(): string
    {
        return $this->dataDir . DIRECTORY_SEPARATOR . 'relayed.json';
    }

    /**
     * The scenario file ({@see Scenario}), which a test writes and the mock consumes.
     *
     * @return string Its path.
     */
    public function scenarioPath(): string
    {
        return $this->dataDir . DIRECTORY_SEPARATOR . 'scenario.json';
    }

    /**
     * The file of the requests received ({@see RequestLog}).
     *
     * @return string Its path.
     */
    public function requestsPath(): string
    {
        return $this->dataDir . DIRECTORY_SEPARATOR . 'requests.jsonl';
    }

    /**
     * The queue file.
     *
     * @return string Its path.
     */
    public function queuePath(): string
    {
        return $this->dataDir . DIRECTORY_SEPARATOR . 'queue.json';
    }
}
