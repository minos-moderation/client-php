<?php

declare(strict_types=1);

namespace Minos\Tests\Mock;

use Minos\Client\Signature;
use Minos\Client\WebhookPayload;
use Minos\Mock\Config;

/**
 * The mock as a developer runs it: the built-in server takes a batch over HTTP, the worker
 * CLI delivers to a real HTTP receiver, and the delivery verifies with the client library;
 * the synchronous route answers a verdict over HTTP and queues nothing.
 */
final class EndToEndTest extends MockTestCase
{
    /** A censored comment with whitespace around it, which the gateway trims. */
    private const CENSORED = "  no to jest [[żałosny]] pomysł [minos:cenzuruj]\n";

    /** @var array<int,array{0:resource,1:int}> Started servers and their ports. */
    private $servers = [];

    /** @var array<int,string> Variables this test put into the environment. */
    private $env = [];

    protected function tearDown(): void
    {
        foreach ($this->servers as [$server, $port]) {
            proc_terminate($server);
            proc_close($server);
            // A server that outlives its test is a leak (CI's runner had to kill them).
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            self::assertFalse($socket, "the server on port {$port} is still running");
        }
        foreach ($this->env as $name) {
            putenv($name);
        }
        parent::tearDown();
    }

    public function testABatchPostedOverHttpComesBackSignedToTheWebhook(): void
    {
        mkdir($this->dir, 0700, true);
        $received = $this->dir . '/received.jsonl';
        $receiverPort = $this->serve(__DIR__ . '/fixtures', 'receiver.php', ['RECEIVER_OUT' => $received]);
        $env = [
            'MINOS_MOCK_WEBHOOK_URL' => "http://127.0.0.1:{$receiverPort}/webhook",
            'MINOS_MOCK_DATA_DIR'    => $this->dir,
            'MINOS_MOCK_DELAY_S'     => '0',
        ];
        $mockPort = $this->serve(__DIR__ . '/../../mock-gateway/public', null, $env);

        [$status, $answer] = $this->post("http://127.0.0.1:{$mockPort}/api/v1/b2b/oceny", [
            'X-Gateway-Key: ' . Config::DEFAULT_KEY,
            'Content-Type: application/json',
        ], ['elementy' => [
            ['id' => 'k-1', 'tekst' => 'Świetny wpis!'],
            ['id' => 'k-2', 'tekst' => 'spadaj [minos:blokuj] [minos:kategoria=nekanie]'],
            ['id' => 'k-3', 'tekst' => self::CENSORED],
            ['id' => 'k-4', 'tekst' => 'dzwoń [minos:dane-osobowe=telefon] [minos:kategoria]',
                'kontekst' => [['rola' => 'inny', 'tekst' => 'podaj numer']]],
        ]]);
        self::assertSame(202, $status);
        self::assertSame(['przyjete' => ['k-1', 'k-2', 'k-3', 'k-4']], $answer);

        exec(PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/../../mock-gateway/bin/worker.php') . ' --once 2>&1',
            $output, $exit);
        self::assertSame(0, $exit, implode("\n", $output));

        $deliveries = array_map(static function (string $line): array {
            return json_decode($line, true);
        }, file($received, FILE_IGNORE_NEW_LINES) ?: []);
        self::assertCount(4, $deliveries);
        $verdicts = [];
        $masked = [];
        $personalData = [];
        foreach ($deliveries as $delivery) {
            self::assertSame('application/json; charset=utf-8', $delivery['typ']);
            self::assertTrue(Signature::verify(Config::DEFAULT_SECRET, (string)$delivery['podpis'],
                $delivery['body'], time()));
            $read = WebhookPayload::parse($delivery['body']);
            $verdicts[$read['id']] = $read['kwalifikacja'];
            $masked[$read['id']] = $read['ocenzurowany'];
            $personalData[$read['id']] = $read['dane_osobowe'];
        }
        ksort($verdicts);
        self::assertSame(['k-1' => 'bezpieczne', 'k-2' => 'zablokowane', 'k-3' => 'ocenzurowane', 'k-4' => 'bezpieczne'],
            $verdicts);
        self::assertSame(['rodzaj' => 'telefon', 'reakcja' => 'ukryj'], $personalData['k-4'], 'the context reached the verdict');
        self::assertSame([], $personalData['k-1']);
        self::assertSame(mb_strlen(trim(self::CENSORED)), mb_strlen((string)$masked['k-3']),
            'the masked text is as long as the trimmed text that was sent');
    }

    public function testOneCommentPostedOverHttpGetsItsVerdictInTheResponse(): void
    {
        $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null,
            ['MINOS_MOCK_DATA_DIR' => $this->dir, 'MINOS_MOCK_SYNC' => '1']);
        $headers = ['X-Gateway-Key: ' . Config::DEFAULT_KEY, 'Content-Type: application/json'];

        foreach (['/api/v1/b2b/ocena', '/api/b2b/ocena'] as $path) {
            [$status, $answer] = $this->post("http://127.0.0.1:{$port}{$path}", $headers,
                ['tekst' => 'spadaj [minos:blokuj] [minos:kategoria=nekanie]']);
            self::assertSame(200, $status, $path);
            self::assertSame(['status', 'kwalifikacja', 'kategorie', 'wsparcie', 'wersja'], array_keys($answer), $path);
            self::assertSame(['zablokowane', ['nekanie']], [$answer['kwalifikacja'], $answer['kategorie']], $path);
        }

        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/ocena", $headers,
            ['tekst' => self::CENSORED]);
        self::assertSame([200, 'ocenzurowane'], [$status, $answer['kwalifikacja']]);
        self::assertSame(mb_strlen(trim(self::CENSORED)), mb_strlen((string)$answer['ocenzurowany']),
            'the masked text is as long as the trimmed text that was sent');

        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/ocena", $headers,
            ['tekst' => 'x [minos:nieocenione]']);
        self::assertSame([200, ['status' => 'nieocenione']], [$status, $answer]);

        // A category marker without a label is a valid comment, not a server error.
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/ocena", $headers,
            ['tekst' => 'x [minos:kategoria]']);
        self::assertSame([200, 'bezpieczne', []], [$status, $answer['kwalifikacja'] ?? null, $answer['kategorie'] ?? null]);

        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/ocena",
            array_merge($headers, ['X-Minos-Mock-Error: silnik_przeciazony']), ['tekst' => 'x']);
        self::assertSame([503, 'silnik_przeciazony'], [$status, $answer['blad']['kod']]);

        // A synchronous request is never queued: the mock's data directory stays empty.
        self::assertSame([], glob($this->dir . '/*') ?: []);
    }

    public function testTheSynchronousRouteIsClosedByDefaultOverHttp(): void
    {
        $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null, ['MINOS_MOCK_DATA_DIR' => $this->dir]);
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/ocena",
            ['X-Gateway-Key: ' . Config::DEFAULT_KEY], ['tekst' => 'x']);
        self::assertSame([404, 'nie_znaleziono'], [$status, $answer['blad']['kod']]);
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/ocena", [], ['tekst' => 'x']);
        self::assertSame([401, 'brak_klucza'], [$status, $answer['blad']['kod']]);
    }

    public function testAFreeKeyIsRefusedOnTheSynchronousRouteOverHttp(): void
    {
        $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null,
            ['MINOS_MOCK_DATA_DIR' => $this->dir, 'MINOS_MOCK_KEY_CLASS' => 'b2b_free', 'MINOS_MOCK_SYNC' => '1']);
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/ocena",
            ['X-Gateway-Key: ' . Config::DEFAULT_KEY], ['tekst' => 'x']);
        self::assertSame([403, 'tylko_klucze_platne'], [$status, $answer['blad']['kod']]);
    }

    /**
     * The gateway's three key-store `503`s over HTTP, on both routes (the synchronous one
     * open and closed): the wait travels in the body as `ponow_za_s` and in a `Retry-After`
     * header with the same number, and nothing is queued. A refusal that is not one of the
     * three has no `Retry-After`.
     */
    public function testTheKeyStore503sCarryTheWaitInTheBodyAndInRetryAfterOverHttp(): void
    {
        $waits = ['klucz_odtwarzany' => 300, 'magazyn_kluczy_nieuzgodniony' => 300, 'magazyn_niedostepny' => 30];
        $key = 'X-Gateway-Key: ' . Config::DEFAULT_KEY;
        foreach (['1' => 'open', '0' => 'closed'] as $sync => $label) {
            $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null,
                ['MINOS_MOCK_DATA_DIR' => $this->dir, 'MINOS_MOCK_SYNC' => (string)$sync]);
            foreach (['/api/v1/b2b/oceny', '/api/v1/b2b/ocena'] as $path) {
                foreach ($waits as $code => $wait) {
                    [$status, $answer, $headers] = $this->postWithHeaders("http://127.0.0.1:{$port}{$path}",
                        [$key, 'X-Minos-Mock-Error: ' . $code], '{}');
                    $where = "{$code} on {$path}, synchronous route {$label}";
                    self::assertSame([503, $code, $wait], [$status, $answer['blad']['kod'], $answer['blad']['ponow_za_s']], $where);
                    self::assertSame((string)$wait, $headers['retry-after'] ?? null, $where);
                }
            }
            [$status, , $headers] = $this->postWithHeaders("http://127.0.0.1:{$port}/api/v1/b2b/oceny",
                [$key, 'X-Minos-Mock-Error: kolejka_pelna'], '{}');
            self::assertSame(429, $status);
            self::assertArrayNotHasKey('retry-after', $headers, 'only the key store\'s 503s have the header');
        }
        self::assertSame([], glob($this->dir . '/*') ?: [], 'nothing is queued');
    }

    /**
     * The report and withdrawal routes over HTTP, also without `/v1`: `przekazane`,
     * `bez_tresci`, `wylaczone` and `odrzucone` by the relay's setting, a `502` that counted
     * nothing, and a withdrawal by `id` and by `wszystkie` that empties what the relay took.
     */
    public function testReportsAndWithdrawalsOverHttp(): void
    {
        $headers = ['X-Gateway-Key: ' . Config::DEFAULT_KEY, 'Content-Type: application/json'];
        $report = ['id' => 'kom-1002', 'wersja' => '3f0c9a41d2b7e8c5',
            'zwrocona' => ['kwalifikacja' => 'zablokowane', 'kategoria' => 'spam'],
            'poprawna' => ['kwalifikacja' => 'bezpieczne', 'kategoria' => null]];
        $consented = $report + ['zgoda' => true, 'tekst' => 'Dzięki za artykuł, przyda się na weekend.'];
        $file = $this->dir . '/relayed.json';

        $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null, ['MINOS_MOCK_DATA_DIR' => $this->dir]);
        foreach (['/api/v1/b2b/zgloszenia', '/api/b2b/zgloszenia'] as $path) {
            [$status, $answer] = $this->post("http://127.0.0.1:{$port}{$path}", $headers, $report);
            self::assertSame([200, ['zliczone' => true, 'przekazanie' => 'bez_tresci']], [$status, $answer], $path);
        }
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/zgloszenia", $headers, $consented);
        self::assertSame([200, ['zliczone' => true, 'przekazanie' => 'przekazane']], [$status, $answer]);
        $this->post("http://127.0.0.1:{$port}/api/v1/b2b/zgloszenia", $headers, array_replace($consented, ['id' => 'kom-1003']));
        self::assertSame(['kom-1002', 'kom-1003'], array_keys((array)json_decode((string)file_get_contents($file), true)));

        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/zgloszenia",
            array_merge($headers, ['X-Minos-Mock-Error: przekazanie_nieudane']), $consented);
        self::assertSame([502, 'przekazanie_nieudane'], [$status, $answer['blad']['kod']]);
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/zgloszenia", $headers,
            array_replace($report, ['poprawna' => $report['zwrocona']]));
        self::assertSame([400, 'brak_roznicy'], [$status, $answer['blad']['kod']]);

        foreach (['/api/v1/b2b/zgloszenia/wycofanie', '/api/b2b/zgloszenia/wycofanie'] as $path) {
            [$status, $answer] = $this->post("http://127.0.0.1:{$port}{$path}", $headers, ['id' => 'kom-1002']);
            self::assertSame([200, ['wycofano' => true]], [$status, $answer], $path);
            self::assertSame(['kom-1003'], array_keys((array)json_decode((string)file_get_contents($file), true)), $path);
        }
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/zgloszenia/wycofanie", $headers, ['wszystkie' => true]);
        self::assertSame([200, ['wycofano' => true]], [$status, $answer]);
        self::assertSame([], (array)json_decode((string)file_get_contents($file), true));
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/zgloszenia/wycofanie", $headers, ['id' => 'a', 'wszystkie' => true]);
        self::assertSame([400, 'bledne_wejscie'], [$status, $answer['blad']['kod']]);
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/zgloszenia/wycofanie",
            array_merge($headers, ['X-Minos-Mock-Error: wycofanie_nieudane']), ['wszystkie' => true]);
        self::assertSame([502, 'wycofanie_nieudane'], [$status, $answer['blad']['kod']]);
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/zgloszenia", [], $report);
        self::assertSame([401, 'brak_klucza'], [$status, $answer['blad']['kod']]);

        // The relay's settings, each in a mock of its own.
        foreach (['wylaczone', 'odrzucone'] as $relay) {
            $other = $this->serve(__DIR__ . '/../../mock-gateway/public', null,
                ['MINOS_MOCK_DATA_DIR' => $this->dir . '-' . $relay, 'MINOS_MOCK_RELAY' => $relay]);
            [$status, $answer] = $this->post("http://127.0.0.1:{$other}/api/v1/b2b/zgloszenia", $headers, $consented);
            self::assertSame([200, ['zliczone' => true, 'przekazanie' => $relay]], [$status, $answer], $relay);
            self::assertFileDoesNotExist($this->dir . '-' . $relay . '/relayed.json');
        }
    }

    /**
     * The mock-only answers a client must survive: a `503` without a `kod`, a `503` that is
     * not JSON, and a delivery that is signed but carries no readable payload.
     */
    public function testTheMockOnlyFailuresOverHttp(): void
    {
        mkdir($this->dir, 0700, true);
        $received = $this->dir . '/received.jsonl';
        $receiverPort = $this->serve(__DIR__ . '/fixtures', 'receiver.php', ['RECEIVER_OUT' => $received]);
        $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null, [
            'MINOS_MOCK_WEBHOOK_URL' => "http://127.0.0.1:{$receiverPort}/webhook",
            'MINOS_MOCK_DATA_DIR'    => $this->dir,
            'MINOS_MOCK_DELAY_S'     => '0',
            'MINOS_MOCK_SYNC'        => '1',
        ]);
        $key = 'X-Gateway-Key: ' . Config::DEFAULT_KEY;

        foreach (['/api/v1/b2b/oceny', '/api/v1/b2b/ocena'] as $path) {
            [$status, $body, $type] = $this->postRaw("http://127.0.0.1:{$port}{$path}",
                [$key, 'X-Minos-Mock-Error: 503-bez-kodu'], '{}');
            self::assertSame(503, $status, $path);
            self::assertStringStartsWith('application/json', $type, $path);
            self::assertArrayNotHasKey('kod', json_decode($body, true)['blad'], $path);

            [$status, $body, $type] = $this->postRaw("http://127.0.0.1:{$port}{$path}",
                [$key, 'X-Minos-Mock-Error: 503-nie-json'], '{}');
            self::assertSame(503, $status, $path);
            self::assertStringStartsWith('text/html', $type, $path);
            self::assertNull(json_decode($body), $path);
        }

        [$status] = $this->post("http://127.0.0.1:{$port}/api/v1/b2b/oceny", [$key],
            ['elementy' => [['id' => 'k-1', 'tekst' => 'x [minos:nieczytelne]']]]);
        self::assertSame(202, $status);
        exec(PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/../../mock-gateway/bin/worker.php') . ' --once 2>&1',
            $output, $exit);
        self::assertSame(0, $exit, implode("\n", $output));
        $deliveries = file($received, FILE_IGNORE_NEW_LINES) ?: [];
        self::assertCount(1, $deliveries);
        $delivery = json_decode($deliveries[0], true);
        self::assertSame(Signature::OK, Signature::check(Config::DEFAULT_SECRET, (string)$delivery['podpis'],
            $delivery['body'], time()));
        self::assertNull(WebhookPayload::parse($delivery['body']), 'signed, but no payload');
    }

    /**
     * The four situations of a withdrawal a plugin must survive, switched on by the scenario
     * file alone: the client sends nothing but its key and its body, as a plugin does. What
     * the client sent is read back from `requests.jsonl`.
     */
    public function testAScenarioFileDrivesAClientThatSendsNoMockHeader(): void
    {
        mkdir($this->dir, 0700, true);
        $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null,
            ['MINOS_MOCK_DATA_DIR' => $this->dir, 'MINOS_MOCK_REQUESTS' => '1']);
        $key = 'X-Gateway-Key: ' . Config::DEFAULT_KEY;
        $reports = "http://127.0.0.1:{$port}/api/v1/b2b/zgloszenia";
        $report = (string)json_encode(['id' => 'kom-1', 'wersja' => null,
            'zwrocona' => ['kwalifikacja' => 'zablokowane'], 'poprawna' => ['kwalifikacja' => 'bezpieczne'],
            'zgoda' => true, 'tekst' => 'Dzięki za artykuł.']);
        $held = function (): array {
            return array_keys((array)json_decode((string)@file_get_contents($this->dir . '/relayed.json'), true));
        };

        // The text is taken, and the client is told nothing: no status, no byte.
        $this->plan(['zgloszenia' => ['bez-odpowiedzi']]);
        self::assertSame([0, '', CURLE_GOT_NOTHING], $this->attempt($reports, [$key], $report));
        self::assertSame(['kom-1'], $held(), 'the text was relayed all the same');

        // 401 on the withdrawal, for as long as the file says so; the consent stands.
        $this->plan(['wycofanie' => 'brak_klucza']);
        foreach ([1, 2] as $try) {
            [$status, $answer] = $this->attempt($reports . '/wycofanie', [$key], '{"wszystkie":true}');
            self::assertSame([401, 'brak_klucza'], [$status, json_decode($answer, true)['blad']['kod']], "try {$try}");
        }
        self::assertSame(['kom-1'], $held());

        // Key-store 503s, one a request, each with its Retry-After, and then a success.
        $this->plan(['wycofanie' => ['magazyn_niedostepny', 'klucz_odtwarzany', 'magazyn_niedostepny']]);
        foreach ([['magazyn_niedostepny', '30'], ['klucz_odtwarzany', '300'], ['magazyn_niedostepny', '30']] as [$code, $wait]) {
            [$status, $answer, $headers] = $this->postWithHeaders($reports . '/wycofanie', [$key], '{"wszystkie":true}');
            self::assertSame([503, $code, $wait], [$status, $answer['blad']['kod'], $headers['retry-after'] ?? null]);
            self::assertSame(['kom-1'], $held());
        }

        // A slow answer is handled at once and answered late.
        $this->plan(['wycofanie' => ['wolno:1']]);
        $start = microtime(true);
        [$status, $answer] = $this->attempt($reports . '/wycofanie', [$key], '{"wszystkie":true}');
        self::assertGreaterThanOrEqual(1.0, microtime(true) - $start);
        self::assertSame([200, '{"wycofano":true}'], [$status, $answer]);
        self::assertSame([], $held());

        $log = $this->requests();
        self::assertSame([
            ['zgloszenia', 'known', 'bez-odpowiedzi', null, null, 0],
            ['wycofanie', 'known', 'brak_klucza', 401, 'brak_klucza', 0],
            ['wycofanie', 'known', 'brak_klucza', 401, 'brak_klucza', 0],
            ['wycofanie', 'known', 'magazyn_niedostepny', 503, 'magazyn_niedostepny', 0],
            ['wycofanie', 'known', 'klucz_odtwarzany', 503, 'klucz_odtwarzany', 0],
            ['wycofanie', 'known', 'magazyn_niedostepny', 503, 'magazyn_niedostepny', 0],
            ['wycofanie', 'known', 'wolno:1', 200, null, 1],
        ], array_map(static function (array $line): array {
            return [$line['route'], $line['key'], $line['scenario'], $line['status'], $line['kod'], $line['delay_s']];
        }, $log));
        self::assertSame(json_decode($report, true), $log[0]['body']);
        self::assertSame(['wszystkie' => true], $log[1]['body']);
        self::assertEqualsWithDelta(time(), $log[0]['received_at'], 30);
        self::assertStringNotContainsString(Config::DEFAULT_KEY, (string)file_get_contents($this->dir . '/requests.jsonl'));
    }

    /**
     * The mock restarted with another key on the same directory, as after a forum's key was
     * replaced: a withdrawal under the new key is a `200` that leaves the old key's text.
     */
    public function testAWithdrawalUnderAnotherKeyIsA200ThatReachesNothingOfTheFirst(): void
    {
        $post = function (string $key, string $route, array $body): array {
            $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null,
                ['MINOS_MOCK_DATA_DIR' => $this->dir, 'MINOS_MOCK_KEY' => $key]);
            return $this->post("http://127.0.0.1:{$port}/api/v1/b2b/{$route}", ['X-Gateway-Key: ' . $key], $body);
        };
        $report = ['id' => 'kom-1', 'wersja' => null, 'zwrocona' => ['kwalifikacja' => 'zablokowane'],
            'poprawna' => ['kwalifikacja' => 'bezpieczne'], 'zgoda' => true, 'tekst' => 'Dzięki.'];
        $held = function (): array {
            return array_keys((array)json_decode((string)file_get_contents($this->dir . '/relayed.json'), true));
        };
        $confirmed = [200, ['wycofano' => true]];

        self::assertSame(200, $post('stary', 'zgloszenia', $report)[0]);
        self::assertSame($confirmed, $post('nowy', 'zgloszenia/wycofanie', ['wszystkie' => true]));
        self::assertSame($confirmed, $post('nowy', 'zgloszenia/wycofanie', ['id' => 'kom-1']));
        self::assertSame(['kom-1'], $held());

        // The same post reported under both keys is held until both have withdrawn it.
        self::assertSame(200, $post('nowy', 'zgloszenia', $report)[0]);
        self::assertSame($confirmed, $post('nowy', 'zgloszenia/wycofanie', ['wszystkie' => true]));
        self::assertSame(['kom-1'], $held());
        self::assertSame($confirmed, $post('stary', 'zgloszenia/wycofanie', ['wszystkie' => true]));
        self::assertSame([], $held());
        self::assertStringNotContainsString('stary', (string)file_get_contents($this->dir . '/relayed-keys.json'));
    }

    /**
     * A request without the mock's key takes no step, a header wins over the file and takes
     * none either, and a broken file or an unknown step is a loud `400`, never a success.
     */
    public function testTheScenarioFileComesAfterTheKeyAndTheHeaderAndNeverFailsSilently(): void
    {
        mkdir($this->dir, 0700, true);
        $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null, [
            'MINOS_MOCK_DATA_DIR'    => $this->dir,
            'MINOS_MOCK_REQUESTS'    => '1',
            'MINOS_MOCK_WEBHOOK_URL' => 'http://127.0.0.1:9/webhook',
        ]);
        $key = 'X-Gateway-Key: ' . Config::DEFAULT_KEY;
        $url = "http://127.0.0.1:{$port}/api/v1/b2b/oceny";
        $batch = ['elementy' => [['id' => 'k-1', 'tekst' => 'x']]];
        $code = static function (array $answer): array {
            return [$answer[0], $answer[1]['blad']['kod'] ?? null];
        };

        $this->plan(['oceny' => ['bez-odpowiedzi']]);
        self::assertSame([401, 'brak_klucza'], $code($this->post($url, ['X-Gateway-Key: inny'], $batch)));
        self::assertSame([401, 'brak_klucza'], $code($this->post($url, [], $batch)));
        self::assertSame([429, 'kolejka_pelna'], $code($this->post($url, [$key, 'X-Minos-Mock-Error: kolejka_pelna'], $batch)));
        self::assertSame(CURLE_GOT_NOTHING, $this->attempt($url, [$key], (string)json_encode($batch))[2]);
        self::assertSame(['k-1'], array_column($this->queue($this->config())->all(), 'item_id'), 'queued, unanswered');
        self::assertSame([202, null], $code($this->post($url, [$key], $batch)), 'the plan is used up');

        foreach (['{"oceny": [', '{"wycofania": ["brak_klucza"]}', '{"oceny": ["wolno:61"]}',
            '{"oceny": ["przekazanie_nieudane"]}'] as $broken) {
            file_put_contents($this->dir . '/scenario.json', $broken, LOCK_EX);
            self::assertSame([400, 'atrapa_nieznany_kod'], $code($this->post($url, [$key], $batch)), $broken);
        }
        $this->post("http://127.0.0.1:{$port}/api/v2/inne", [], $batch);

        $log = $this->requests();
        self::assertSame(['unknown', 'none', 'known'], array_column(array_slice($log, 0, 3), 'key'));
        self::assertSame(['/api/v2/inne', null, 404], [end($log)['path'], end($log)['route'], end($log)['status']]);
    }

    public function testTheHeaderTakesTheScenariosWaysOfAnsweringToo(): void
    {
        $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null,
            ['MINOS_MOCK_DATA_DIR' => $this->dir, 'MINOS_MOCK_SYNC' => '1']);
        $url = "http://127.0.0.1:{$port}/api/v1/b2b/ocena";
        $key = 'X-Gateway-Key: ' . Config::DEFAULT_KEY;
        self::assertSame([0, '', CURLE_GOT_NOTHING],
            $this->attempt($url, [$key, 'X-Minos-Mock-Error: bez-odpowiedzi'], '{"tekst":"x"}'));
        $start = microtime(true);
        self::assertSame(200, $this->attempt($url, [$key, 'X-Minos-Mock-Error: wolno:1'], '{"tekst":"x"}')[0]);
        self::assertGreaterThanOrEqual(1.0, microtime(true) - $start);
        self::assertSame([], glob($this->dir . '/*') ?: [], 'nothing is recorded unless MINOS_MOCK_REQUESTS=1');
    }

    public function testAnotherPathIs404(): void
    {
        $port = $this->serve(__DIR__ . '/../../mock-gateway/public', null, ['MINOS_MOCK_DATA_DIR' => $this->dir]);
        [$status, $answer] = $this->post("http://127.0.0.1:{$port}/api/v1/ask", [], []);
        self::assertSame([404, 'nie_znaleziono'], [$status, $answer['blad']['kod']]);
    }

    /**
     * Writes the mock's scenario file.
     *
     * @param array<string,string|array<int,string>> $steps Steps by route.
     */
    private function plan(array $steps): void
    {
        file_put_contents($this->dir . '/scenario.json', json_encode($steps), LOCK_EX);
    }

    /**
     * The requests the mock recorded.
     *
     * @return array<int,array<string,mixed>>
     */
    private function requests(): array
    {
        return array_map(static function (string $line): array {
            return json_decode($line, true);
        }, file($this->dir . '/requests.jsonl', FILE_IGNORE_NEW_LINES) ?: []);
    }

    /**
     * A POST that may get no answer at all.
     *
     * @param array<int,string> $headers
     * @return array{0:int,1:string,2:int} The status (0 without an answer), the body and curl's error.
     */
    private function attempt(string $url, array $headers, string $body): array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROXY          => '',
            CURLOPT_TIMEOUT        => 10,
        ]);
        $answer = (string)curl_exec($handle);
        $result = [(int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $answer, curl_errno($handle)];
        curl_close($handle);
        return $result;
    }

    /**
     * Starts PHP's built-in server and waits until it answers. The variables are also put
     * into this process's environment, for the worker CLI the test runs afterwards.
     *
     * The port is one the system just gave out as free, and it counts as the server's only
     * while the started process is still running: a server that could not bind (another
     * process took the port meanwhile) exits, and then the test tries another port instead
     * of talking to whatever answers there.
     *
     * @param array<string,string> $env
     * @return int The port.
     */
    private function serve(string $docroot, ?string $router, array $env): int
    {
        foreach ($env as $name => $value) {
            putenv("{$name}={$value}");
            $this->env[] = $name;
        }
        for ($try = 0; $try < 5; $try++) {
            $port = self::freePort();
            $command = [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $docroot];
            if ($router !== null) {
                $command[] = $docroot . '/' . $router;
            }
            // An array, not a string: a string runs through `sh -c`, and terminating the
            // shell leaves PHP's server running.
            $server = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
                $pipes, null, getenv() + $env);
            self::assertIsResource($server);
            for ($wait = 0; $wait < 50 && proc_get_status($server)['running']; $wait++) {
                $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
                if ($socket !== false) {
                    fclose($socket);
                    if (proc_get_status($server)['running']) {
                        $this->servers[] = [$server, $port];
                        return $port;
                    }
                    break;
                }
                usleep(100000);
            }
            proc_terminate($server);
            proc_close($server);
        }
        self::fail('the built-in server did not start');
    }

    /**
     * A port the system reports free on 127.0.0.1 at this moment.
     */
    private static function freePort(): int
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        self::assertIsResource($probe, "no free port: {$errstr}");
        $name = (string)stream_socket_get_name($probe, false);
        fclose($probe);
        $port = (int)substr($name, (int)strrpos($name, ':') + 1);
        self::assertGreaterThan(0, $port);
        return $port;
    }

    /**
     * A POST whose answer is returned as it came.
     *
     * @param array<int,string> $headers
     * @return array{0:int,1:string,2:string} The status, the raw body and the content type.
     */
    private function postRaw(string $url, array $headers, string $body): array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROXY          => '',
            CURLOPT_TIMEOUT        => 10,
        ]);
        $answer = (string)curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $type = (string)curl_getinfo($handle, CURLINFO_CONTENT_TYPE);
        curl_close($handle);
        return [$status, $answer, $type];
    }

    /**
     * A POST whose response headers are kept.
     *
     * @param array<int,string> $headers
     * @return array{0:int,1:array,2:array<string,string>} Status, JSON body, headers by lower-case name.
     */
    private function postWithHeaders(string $url, array $headers, string $body): array
    {
        $seen = [];
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROXY          => '',
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$seen): int {
                if (strpos($line, ':') !== false) {
                    [$name, $value] = explode(':', $line, 2);
                    $seen[strtolower($name)] = trim($value);
                }
                return strlen($line);
            },
        ]);
        $answer = (string)curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        return [$status, (array)json_decode($answer, true), $seen];
    }

    /**
     * @param array<int,string>   $headers
     * @param array<string,mixed> $body
     * @return array{0:int,1:array}
     */
    private function post(string $url, array $headers, array $body): array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROXY          => '',
            CURLOPT_TIMEOUT        => 10,
        ]);
        $answer = (string)curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        return [$status, (array)json_decode($answer, true)];
    }
}
