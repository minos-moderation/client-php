<?php

declare(strict_types=1);

namespace Minos\Mock;

/**
 * What the mock received, one JSON object a line, in the order the requests were handled, so
 * that a test can ask what a client sent, when and in what order (`MINOS_MOCK_REQUESTS=1`).
 *
 * The real gateway keeps no such record. The bodies are plain JSON on the developer's disk,
 * which is why real comments must never be sent to the mock. The key is never written, only
 * whether it was the mock's.
 */
final class RequestLog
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
     * Appends one request.
     *
     * @param array{received_at:float,path:string,route:?string,key:string,scenario:?string,body:mixed,status:?int,kod:?string,delay_s:int} $entry
     *     The request and its answer: `status` is null when none was sent, `delay_s` is how
     *     long the answer is held back after this line is written.
     * @return void
     * @throws \RuntimeException When the file cannot be written.
     */
    public function append(array $entry): void
    {
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('The mock cannot create its data directory.');
        }
        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
        if ($line === false || file_put_contents($this->path, $line . "\n", FILE_APPEND | LOCK_EX) === false) {
            throw new \RuntimeException('The mock cannot write its requests file.');
        }
    }
}
