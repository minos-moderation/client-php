<?php

declare(strict_types=1);

namespace Minos\Tests\Mock;

use Minos\Mock\Scenario;

/**
 * The mock-only scenario file: its steps are taken one per request and per route, and a file
 * that is not a scenario is never read as "nothing planned". What a step does to an answer is
 * tested over HTTP ({@see EndToEndTest}).
 */
final class ScenarioTest extends MockTestCase
{
    /** @var string */
    private $file;

    protected function setUp(): void
    {
        parent::setUp();
        mkdir($this->dir, 0700, true);
        $this->file = $this->config()->scenarioPath();
    }

    public function testAListGivesOneStepToEachRequestOfItsRouteAndTheFileSaysWhatIsLeft(): void
    {
        file_put_contents($this->file, '{"zgloszenia": ["a", "", "b"], "wycofanie": ["c"]}');
        $scenario = new Scenario($this->file);
        self::assertSame('a', $scenario->take('zgloszenia'));
        self::assertSame(['zgloszenia' => ['', 'b'], 'wycofanie' => ['c']], $this->left());
        self::assertSame('', $scenario->take('zgloszenia'), 'an empty step is a request answered as usual');
        self::assertSame('c', $scenario->take('wycofanie'));
        self::assertSame('b', $scenario->take('zgloszenia'));
        self::assertNull($scenario->take('zgloszenia'));
        self::assertNull($scenario->take('oceny'), 'a route the file does not name');
        self::assertSame(['zgloszenia' => [], 'wycofanie' => []], $this->left());
    }

    public function testAStringGivesTheSameStepUntilTheFileChanges(): void
    {
        file_put_contents($this->file, '{"wycofanie": "brak_klucza"}');
        $scenario = new Scenario($this->file);
        for ($i = 0; $i < 3; $i++) {
            self::assertSame('brak_klucza', $scenario->take('wycofanie'));
        }
        file_put_contents($this->file, '{}');
        self::assertNull($scenario->take('wycofanie'));
    }

    public function testNoFilePlansNothingAndReadingCreatesNone(): void
    {
        self::assertNull((new Scenario($this->file))->take('oceny'));
        self::assertFileDoesNotExist($this->file);
    }

    /**
     * Four processes take from one list at once: every step is taken, and none twice.
     */
    public function testTwoRequestsAtOnceNeverShareAStep(): void
    {
        $steps = array_map('strval', range(1, 400));
        file_put_contents($this->file, json_encode(['wycofanie' => $steps]));
        // Each says it is ready and waits for the start, so none empties the list alone.
        $code = 'require $argv[1]; $scenario = new Minos\Mock\Scenario($argv[2]);'
            . ' touch($argv[3]); while (!file_exists($argv[4])) { usleep(100); clearstatcache(); }'
            . ' while (($step = $scenario->take("wycofanie")) !== null) { echo $step, "\n"; }';
        $running = [];
        for ($i = 0; $i < 4; $i++) {
            // To a file: a pipe nobody reads yet could fill and stop its process.
            $out = $this->dir . "/taken-{$i}";
            $process = proc_open([PHP_BINARY, '-r', $code, '--', __DIR__ . '/../../mock-gateway/autoload.php',
                $this->file, $this->dir . "/ready-{$i}", $this->dir . '/start'],
                [1 => ['file', $out, 'w'], 2 => ['file', $this->dir . "/errors-{$i}", 'w']], $pipes);
            self::assertIsResource($process);
            $running[$out] = $process;
        }
        for ($wait = 0; $wait < 1000 && count(glob($this->dir . '/ready-*') ?: []) < 4; $wait++) {
            usleep(10000);
        }
        touch($this->dir . '/start');
        $taken = [];
        $takers = 0;
        foreach ($running as $out => $process) {
            self::assertSame(0, proc_close($process), (string)file_get_contents(str_replace('taken-', 'errors-', $out)));
            $lines = file($out, FILE_IGNORE_NEW_LINES) ?: [];
            $takers += $lines === [] ? 0 : 1;
            $taken = array_merge($taken, $lines);
        }
        sort($taken, SORT_NUMERIC);
        self::assertSame($steps, $taken);
        self::assertGreaterThan(1, $takers, 'the processes never ran at once: the test proves nothing');
    }

    /**
     * @dataProvider notScenarios
     */
    public function testAFileThatIsNoScenarioIsRefusedOnEveryRouteAndLeftAsItIs(string $content): void
    {
        file_put_contents($this->file, $content);
        foreach (Scenario::ROUTES as $route) {
            try {
                (new Scenario($this->file))->take($route);
                self::fail("{$route} read it as a plan");
            } catch (\UnexpectedValueException $e) {
                self::assertStringEqualsFile($this->file, $content);
            }
        }
    }

    /** @return array<string,array{0:string}> */
    public function notScenarios(): array
    {
        return [
            'nothing, as a plain write leaves it for a moment' => [''],
            'not JSON'              => ['{"wycofanie": ['],
            'a list'                => ['["brak_klucza"]'],
            'a route misspelt'      => ['{"wycofania": ["brak_klucza"]}'],
            'a full path'           => ['{"zgloszenia/wycofanie": ["brak_klucza"]}'],
            'steps in an object'    => ['{"wycofanie": {"0": "brak_klucza"}}'],
            'a step that is no string' => ['{"wycofanie": ["brak_klucza", 401]}'],
        ];
    }

    public function testASlowAnswerIsBoundedAndNeverShortened(): void
    {
        self::assertSame([1, 60], [Scenario::slowS('wolno:1'), Scenario::slowS('wolno:60')]);
        foreach (['wolno', 'wolno:', 'wolno:0', 'wolno:61', 'wolno:600', 'wolno:-1', 'wolno:1.5', "wolno:1\n", ' wolno:1'] as $step) {
            self::assertNull(Scenario::slowS($step), $step);
        }
    }

    /** @return array<string,mixed> */
    private function left(): array
    {
        return json_decode((string)file_get_contents($this->file), true);
    }
}
