<?php

declare(strict_types=1);

namespace Minos\Mock;

/**
 * What the mock's stand-in for the review holds: the texts of reports sent with consent,
 * by report id, in one JSON file read and written under an exclusive lock.
 *
 * The real gateway keeps none of this (the review it relays to does, and deletes it on a
 * withdrawal); the mock keeps the texts as plain JSON on the developer's disk so that a
 * test can see a withdrawal take effect, which is why real comments must never be sent to it.
 *
 * A key withdraws only what it relayed, as with the gateway, also when the mock was restarted
 * with another key on the same directory. Which keys hold an id is kept beside the texts, in
 * `relayed-keys.json`, as SHA-256 digests; a text no key is recorded for is anyone's.
 */
final class Relayed
{
    /** @var string */
    private $path;

    /** @var string The digest of the key that reports or withdraws. */
    private $holder;

    /**
     * @param string $path The file; its directory is created when missing.
     * @param string $key  The key of the request.
     */
    public function __construct(string $path, string $key = '')
    {
        $this->path = $path;
        $this->holder = hash('sha256', $key);
    }

    /**
     * Keeps a relayed text (a second report with the same id replaces the first).
     *
     * @param string $id   The report's item id.
     * @param string $text The consented text.
     * @return void
     */
    public function put(string $id, string $text): void
    {
        $this->mutate(function (array $texts, array $holders) use ($id, $text): array {
            $texts[$id] = $text;
            $holders[$id] = array_values(array_unique(array_merge($holders[$id] ?? [], [$this->holder])));
            return [$texts, $holders];
        });
    }

    /**
     * Withdraws one report's text, or every text, of this key. A text another key relayed too
     * stays.
     *
     * @param string|null $id The report's item id, or null for all of them.
     * @return void
     */
    public function withdraw(?string $id): void
    {
        $this->mutate(function (array $texts, array $holders) use ($id): array {
            foreach ($id === null ? array_keys($texts) : [$id] as $one) {
                $left = array_values(array_diff($holders[$one] ?? [], [$this->holder]));
                if ($left === []) {
                    unset($texts[$one], $holders[$one]);
                } else {
                    $holders[$one] = $left;
                }
            }
            return [$texts, $holders];
        });
    }

    /**
     * The texts held, by report id, whichever key relayed them.
     *
     * @return array<string,string> The texts.
     */
    public function all(): array
    {
        return $this->mutate(static function (array $texts, array $holders): array {
            return [$texts, $holders];
        });
    }

    /**
     * Changes both files under the lock of the texts' one.
     *
     * @param callable(array<string,string>,array<string,array<int,string>>):array{0:array<string,string>,1:array<string,array<int,string>>} $change
     *     The change, from the texts and the digests of the keys that hold each.
     * @return array<string,string> The texts after it.
     */
    private function mutate(callable $change): array
    {
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('The mock cannot create its data directory.');
        }
        $handle = fopen($this->path, 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new \RuntimeException('The mock cannot lock its reports file.');
        }
        $keysPath = $dir . DIRECTORY_SEPARATOR . 'relayed-keys.json';
        $decoded = json_decode((string)stream_get_contents($handle), true);
        $texts = is_array($decoded) ? $decoded : [];
        $decoded = is_file($keysPath) ? json_decode((string)file_get_contents($keysPath), true) : null;
        // A test may delete the texts' file alone: a holder of no text holds nothing.
        [$texts, $holders] = $change($texts, array_intersect_key(is_array($decoded) ? $decoded : [], $texts));
        file_put_contents($keysPath, (string)json_encode($holders));
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, (string)json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);
        return $texts;
    }
}
