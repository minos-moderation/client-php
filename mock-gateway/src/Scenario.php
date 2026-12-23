<?php

declare(strict_types=1);

namespace Minos\Mock;

/**
 * The mock-only scenario file: what the next requests of each route get, for a client under
 * test that cannot send {@see Intake::FORCE_HEADER} itself.
 *
 * `scenario.json` in the data directory is a JSON object from a route's name to its steps: a
 * list gives one step to each request, in order, and then the route answers as usual; a
 * string gives the same step to every request until the file changes. The mock reads the file
 * at every request and removes the step it took, so the file always says what is left.
 *
 * A step is any value the header takes: a refusal of the route, one of
 * {@see Intake::MOCK_SCENARIOS}, {@see NO_ANSWER} or `wolno:<seconds>` ({@see slowS}).
 */
final class Scenario
{
    /** The last segment of each route's path: the names the file uses. */
    public const ROUTES = ['oceny', 'ocena', 'zgloszenia', 'wycofanie'];

    /**
     * The request is handled in full (a comment queued, a consented text relayed, a consent
     * withdrawn), and the connection is then closed without a byte of an answer.
     */
    public const NO_ANSWER = 'bez-odpowiedzi';

    /** The longest `wolno:<seconds>`: a longer one is refused, never shortened. */
    public const MAX_SLOW_S = 60;

    /** @var string */
    private $path;

    /**
     * @param string $path The scenario file; it need not exist.
     */
    public function __construct(string $path)
    {
        $this->path = $path;
    }

    /**
     * Takes the next step of a route, under an exclusive lock, so two requests at once never
     * share one.
     *
     * @param string $route One of {@see ROUTES}.
     * @return string|null The step, or null: no file, an empty one, or nothing left for the route.
     * @throws \UnexpectedValueException When the file is not a scenario: a typo must never
     *     read as "nothing planned", or a test would pass without its scenario.
     * @throws \RuntimeException When the file cannot be opened or locked.
     */
    public function take(string $route): ?string
    {
        clearstatcache(true, $this->path);
        if (!is_file($this->path)) {
            return null;
        }
        $handle = fopen($this->path, 'r+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new \RuntimeException('The mock cannot lock its scenario file.');
        }
        try {
            $raw = trim((string)stream_get_contents($handle));
            if ($raw === '') {
                return null;
            }
            $plan = self::checked(json_decode($raw));
            $steps = $plan->$route ?? null;
            if ($steps === null || is_string($steps) || $steps === []) {
                return $steps === [] ? null : $steps;
            }
            $step = array_shift($steps);
            $plan->$route = $steps;
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string)json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            fflush($handle);
            return $step;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * The seconds a `wolno:<seconds>` step holds the answer back.
     *
     * @param string $step A step.
     * @return int|null 1 to {@see MAX_SLOW_S}, or null for any other step.
     */
    public static function slowS(string $step): ?int
    {
        if (!preg_match('/^wolno:([1-9][0-9]?)\z/', $step, $m) || (int)$m[1] > self::MAX_SLOW_S) {
            return null;
        }
        return (int)$m[1];
    }

    /**
     * @param mixed $plan The decoded file.
     * @return \stdClass The same plan, its shape checked.
     * @throws \UnexpectedValueException When it is not an object from the routes' names to a
     *     string or a list of strings.
     */
    private static function checked($plan): \stdClass
    {
        if (!$plan instanceof \stdClass) {
            throw new \UnexpectedValueException('to nie jest obiekt JSON');
        }
        foreach (get_object_vars($plan) as $route => $steps) {
            if (!in_array($route, self::ROUTES, true)) {
                throw new \UnexpectedValueException('nieznana trasa (dozwolone: ' . implode(', ', self::ROUTES) . ')');
            }
            if (!is_string($steps) && (!is_array($steps) || array_filter($steps, 'is_string') !== $steps)) {
                throw new \UnexpectedValueException('kroki trasy to napis albo lista napisów');
            }
        }
        return $plan;
    }
}
