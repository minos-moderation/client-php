<?php

declare(strict_types=1);

namespace Minos\Mock;

/**
 * What the mock's stand-in for the walidator holds: the texts of reports sent with consent,
 * by report id, in one JSON file read and written under an exclusive lock.
 *
 * The real gateway keeps none of this (the walidator it relays to does, and deletes it on a
 * withdrawal); the mock keeps the texts as plain JSON on the developer's disk so that a
 * test can see a withdrawal take effect, which is why real comments must never be sent to it.
 */
final class Relayed
{
    /** @var string */
    private $path;

    /**
     * @param string $path The file; its directory is created when missing.
     */
    public function __construct(string $path)
    {
        $this->path = $path;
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
        $this->mutate(static function (array $all) use ($id, $text): array {
            $all[$id] = $text;
            return $all;
        });
    }

    /**
     * Deletes one report's text, or every text.
     *
     * @param string|null $id The report's item id, or null for all of them.
     * @return void
     */
    public function withdraw(?string $id): void
    {
        $this->mutate(static function (array $all) use ($id): array {
            if ($id === null) {
                return [];
            }
            unset($all[$id]);
            return $all;
        });
    }

    /**
     * The texts held, by report id.
     *
     * @return array<string,string> The texts.
     */
    public function all(): array
    {
        return $this->mutate(static function (array $all): array {
            return $all;
        });
    }

    /**
     * @param callable(array<string,string>):array<string,string> $change The change.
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
        $decoded = json_decode((string)stream_get_contents($handle), true);
        $all = $change(is_array($decoded) ? $decoded : []);
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, (string)json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);
        return $all;
    }
}
