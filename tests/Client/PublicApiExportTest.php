<?php

declare(strict_types=1);

namespace Minos\Tests\Client;

use Minos\Client\WebhookPayload;
use Minos\Mock\Config;
use Minos\Mock\Intake;
use PHPUnit\Framework\TestCase;

/**
 * `vectors/public-api.v1.json` is the gateway's own export of its public API, kept byte for
 * byte. What the contract's copy says about the report and withdrawal routes is held to it:
 * every code and status, every `przekazanie` value, the shape of both answers, and the
 * category labels the library knows.
 */
final class PublicApiExportTest extends TestCase
{
    /** @var \stdClass The export's `body`. */
    private $api;

    /** @var string */
    private $document;

    protected function setUp(): void
    {
        $raw = json_decode((string)file_get_contents(__DIR__ . '/../../vectors/public-api.v1.json'));
        self::assertSame('public-api/v1', $raw->schema);
        $this->api = $raw->body;
        $this->document = (string)file_get_contents(__DIR__ . '/../../docs/contract.md');
    }

    /** The file's digest is the one it states, so a hand edit or a truncation shows. */
    public function testTheExportIsIntactAndTheContractNamesItsDigest(): void
    {
        $raw = json_decode((string)file_get_contents(__DIR__ . '/../../vectors/public-api.v1.json'));
        self::assertSame($raw->sha256, hash('sha256', (string)json_encode(
            self::sortedKeys($raw->body), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
        self::assertStringContainsString($raw->sha256, $this->document);
    }

    public function testEveryCodeOfTheTwoNewRoutesIsInTheExportWithItsStatus(): void
    {
        $exported = [];
        foreach ($this->api->{'x-errors'} as $error) {
            $exported[$error->kod] = $error->status;
        }
        foreach (['`POST /api/v1/b2b/zgloszenia`', '`POST /api/v1/b2b/zgloszenia/wycofanie`'] as $heading) {
            $rows = $this->errorRows($heading);
            self::assertGreaterThanOrEqual(3, count($rows), $heading . ': the error table must be found');
            foreach ($rows as $code => $status) {
                self::assertArrayHasKey($code, $exported, $code);
                self::assertSame([$status], $exported[$code], $code);
            }
        }
    }

    public function testTheCodesTheMockForcesOnTheNewRoutesAreTheDocumentedOnes(): void
    {
        $report = array_keys($this->errorRows('`POST /api/v1/b2b/zgloszenia`'));
        $withdrawal = array_keys($this->errorRows('`POST /api/v1/b2b/zgloszenia/wycofanie`'));
        // The documented tables, plus what the contract says before them: the key and the key store.
        $common = ['brak_klucza', 'nie_ta_powierzchnia', 'nie_znaleziono', 'klucz_odtwarzany',
            'magazyn_kluczy_nieuzgodniony', 'magazyn_niedostepny'];
        $mockReport = Intake::reportCodes();
        $mockWithdrawal = Intake::withdrawalCodes();
        sort($mockReport);
        sort($mockWithdrawal);
        $expectedReport = array_unique(array_merge($report, $common));
        $expectedWithdrawal = array_unique(array_merge($withdrawal, $common));
        sort($expectedReport);
        sort($expectedWithdrawal);
        self::assertSame($expectedReport, $mockReport);
        self::assertSame($expectedWithdrawal, $mockWithdrawal);
    }

    public function testThePrzekazanieValuesAreTheExportsAndTheMocksAnswersAreItsShape(): void
    {
        $exported = $this->api->{'$defs'}->B2bReportRelay->enum;
        self::assertSame(1, preg_match('/^### Response `200`\n\n```json\n\{ "zliczone": true.*?\n\| `przekazanie` \| Meaning[^\n]*\n\|---[^\n]*\n((?:\| `[a-z_]+` \|[^\n]*\n)+)/ms',
            substr($this->document, (int)strpos($this->document, '## `POST /api/v1/b2b/zgloszenia`')), $m));
        preg_match_all('/^\| `([a-z_]+)` \|/m', $m[1], $documented);
        $sorted = $documented[1];
        sort($sorted);
        self::assertSame($exported, $sorted);

        // What the mock can answer is those four, and its answer has the export's keys.
        $mock = [Config::RELAY_TAKEN, Config::RELAY_OFF, Config::RELAY_REFUSED, 'bez_tresci'];
        sort($mock);
        self::assertSame($exported, $mock);
        $report = $this->api->{'$defs'}->B2bReportAnswer;
        $keys = array_keys(get_object_vars($report->properties));
        sort($keys);
        self::assertSame($keys, ['przekazanie', 'zliczone']);
        self::assertSame($keys, array_values(array_intersect($keys, $report->required)));
        self::assertSame(['wycofano'], array_keys(get_object_vars($this->api->{'$defs'}->B2bWithdrawalAnswer->properties)));
    }

    /** The library's category labels are the gateway's, as a set. */
    public function testTheLibrarysCategoriesAreTheExportsB2bCategories(): void
    {
        $ours = WebhookPayload::CATEGORIES;
        sort($ours);
        self::assertSame($this->api->{'$defs'}->B2bCategory->enum, $ours);
    }

    /**
     * @return array<string,int> Code → status, from the error table of a route's section.
     */
    private function errorRows(string $heading): array
    {
        $start = strpos($this->document, '## ' . $heading . "\n");
        self::assertNotFalse($start, $heading);
        $section = substr($this->document, $start + 3);
        $end = strpos($section, "\n## ");
        $section = $end === false ? $section : substr($section, 0, $end);
        self::assertSame(1, preg_match('/^### Errors\n(.*)\z/ms', $section, $errors));
        preg_match_all('/^\| (\d{3}) \| `([a-z_]+)` \|/m', $errors[1], $rows, PREG_SET_ORDER);
        $codes = [];
        foreach ($rows as $row) {
            $codes[$row[2]] = (int)$row[1];
        }
        return $codes;
    }

    /**
     * @param mixed $value A decoded JSON value (objects as \stdClass).
     * @return mixed The value with every object's keys sorted, the form the export's digest covers.
     */
    private static function sortedKeys($value)
    {
        if ($value instanceof \stdClass) {
            $fields = get_object_vars($value);
            ksort($fields, SORT_STRING);
            return (object)array_map([self::class, 'sortedKeys'], $fields);
        }
        return is_array($value) ? array_map([self::class, 'sortedKeys'], $value) : $value;
    }
}
