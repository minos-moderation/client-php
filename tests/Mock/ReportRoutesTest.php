<?php

declare(strict_types=1);

namespace Minos\Tests\Mock;

use Minos\Mock\Config;
use Minos\Mock\Intake;
use Minos\Mock\Relayed;

/**
 * The report route (`POST /api/v1/b2b/zgloszenia`) and the withdrawal route
 * (`.../wycofanie`) as the contract's copy describes them, through the mock's intake.
 */
final class ReportRoutesTest extends MockTestCase
{
    private const VERSION = '3f0c9a41d2b7e8c5';
    private const TEXT = 'Dzięki za artykuł, przyda się na weekend.';

    /**
     * Every example the gateway's export gives for the two routes, replayed through the mock:
     * the same status and the same answer, whole.
     */
    public function testTheMockAnswersEveryExampleOfTheGatewaysExportExactly(): void
    {
        $export = json_decode((string)file_get_contents(__DIR__ . '/../../vectors/public-api.v1.json'), true);
        $replayed = 0;
        foreach ($export['body']['x-examples'] as $example) {
            if (!in_array($example['route'] ?? '', ['POST /api/v1/b2b/zgloszenia', 'POST /api/v1/b2b/zgloszenia/wycofanie'], true)) {
                continue;
            }
            $cfg = $this->config();
            $body = (string)json_encode($example['request']);
            $intake = new Intake($cfg);
            $answer = $example['route'] === 'POST /api/v1/b2b/zgloszenia'
                ? $intake->handleReport($cfg->key, null, $body)
                : $intake->handleWithdrawal($cfg->key, null, $body);
            self::assertSame($example['status'], $answer['status'], $example['name']);
            self::assertSame(self::keysSorted($example['answer']), self::keysSorted($answer['body']), $example['name']);
            $replayed++;
        }
        self::assertSame(5, $replayed, 'the export gives five examples for the two routes');
    }

    /**
     * The value with the keys of every object sorted, so that a strict comparison asks for the
     * same types and values and not for the same order of keys. A list keeps its order.
     *
     * @param mixed $value A decoded JSON value.
     * @return mixed
     */
    private static function keysSorted($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        if ($value !== [] && array_keys($value) !== range(0, count($value) - 1)) {
            ksort($value);
        }
        return array_map([self::class, 'keysSorted'], $value);
    }

    /** @return array<string,mixed> A report in the shape of the gateway's example (`b2b-report-false-block`). */
    private static function report(array $over = []): array
    {
        return $over + ['id' => 'kom-1002', 'wersja' => self::VERSION,
            'zwrocona' => ['kwalifikacja' => 'zablokowane', 'kategoria' => 'spam'],
            'poprawna' => ['kwalifikacja' => 'bezpieczne', 'kategoria' => null]];
    }

    /** @return array{status:int,body:array} */
    private function send(Config $cfg, array $body, ?string $force = null): array
    {
        return (new Intake($cfg))->handleReport($cfg->key, $force, (string)json_encode($body));
    }

    /** @return array{status:int,body:array} */
    private function withdraw(Config $cfg, $body, ?string $force = null): array
    {
        return (new Intake($cfg))->handleWithdrawal($cfg->key, $force, is_string($body) ? $body : (string)json_encode($body));
    }

    public function testAReportWithoutATextIsCountedAndRelaysNothing(): void
    {
        $cfg = $this->config();
        $answer = $this->send($cfg, self::report());
        self::assertSame([200, ['zliczone' => true, 'przekazanie' => 'bez_tresci']], [$answer['status'], $answer['body']]);
        self::assertSame([], (new Relayed($cfg->relayedPath()))->all());
        // `wersja: null` is a verdict that carried none, and a label may omit `kategoria`.
        $answer = $this->send($cfg, self::report(['wersja' => null, 'profil' => 'forum_teen',
            'poprawna' => ['kwalifikacja' => 'ocenzurowane']]));
        self::assertSame(200, $answer['status']);
    }

    /**
     * @dataProvider relays
     */
    public function testAConsentedTextIsRelayedAsTheGatewayConfigures(string $relay, string $expected, array $held): void
    {
        $cfg = $this->config(['MINOS_MOCK_RELAY' => $relay]);
        $answer = $this->send($cfg, self::report(['zgoda' => true, 'tekst' => '  ' . self::TEXT . ' ']));
        self::assertSame([200, ['zliczone' => true, 'przekazanie' => $expected]], [$answer['status'], $answer['body']]);
        self::assertSame($held, (new Relayed($cfg->relayedPath()))->all());
    }

    /** @return array<string,array{0:string,1:string,2:array<string,string>}> */
    public function relays(): array
    {
        return [
            'taken'   => ['przekazane', 'przekazane', ['kom-1002' => self::TEXT]],
            'off'     => ['wylaczone', 'wylaczone', []],
            'refused' => ['odrzucone', 'odrzucone', []],
            'typo'    => ['cos', 'przekazane', ['kom-1002' => self::TEXT]],
        ];
    }

    public function testAFailedRelayIsA502ThatCountedNothingAndKeptNothing(): void
    {
        $cfg = $this->config();
        $answer = $this->send($cfg, self::report(['zgoda' => true, 'tekst' => self::TEXT]), 'przekazanie_nieudane');
        self::assertSame([502, 'przekazanie_nieudane'], [$answer['status'], $answer['body']['blad']['kod']]);
        self::assertArrayNotHasKey('headers', $answer);
        self::assertSame([], (new Relayed($cfg->relayedPath()))->all());
    }

    /**
     * @dataProvider refusals
     */
    public function testTheShapeIsRefusedWithTheDocumentedCode(array $body, int $status, string $code): void
    {
        $cfg = $this->config();
        $answer = $this->send($cfg, $body);
        self::assertSame([$status, $code], [$answer['status'], $answer['body']['blad']['kod']]);
        self::assertArrayNotHasKey('element', $answer['body']['blad']);
        self::assertSame([], (new Relayed($cfg->relayedPath()))->all());
    }

    /** @return array<string,array{0:array,1:int,2:string}> */
    public function refusals(): array
    {
        $text = ['zgoda' => true, 'tekst' => self::TEXT];
        return [
            'no id'                      => [self::report(['id' => null]), 400, 'bledny_identyfikator'],
            'an id off its pattern'      => [self::report(['id' => 'a b']), 400, 'bledny_identyfikator'],
            'no wersja'                  => [array_diff_key(self::report(), ['wersja' => 1]), 400, 'bledna_wersja'],
            'an upper-case wersja'       => [self::report(['wersja' => '3F0C9A41D2B7E8C5']), 400, 'bledna_wersja'],
            'a label that is a string'   => [self::report(['zwrocona' => 'zablokowane']), 400, 'bledna_etykieta'],
            'an unknown qualification'   => [self::report(['poprawna' => ['kwalifikacja' => 'dobre']]), 400, 'bledna_etykieta'],
            'an unknown category'        => [self::report(['zwrocona' => ['kwalifikacja' => 'zablokowane', 'kategoria' => 'x']]), 400, 'bledna_etykieta'],
            'another key in a label'     => [self::report(['zwrocona' => ['kwalifikacja' => 'zablokowane', 'ile' => 1]]), 400, 'bledna_etykieta'],
            'the same labels'            => [self::report(['poprawna' => ['kwalifikacja' => 'zablokowane', 'kategoria' => 'spam']]), 400, 'brak_roznicy'],
            'a profile off the B2B list' => [self::report(['profil' => 'ask']), 403, 'profil_niedozwolony'],
            'a zgoda that is a string'   => [self::report(['zgoda' => 'true']), 400, 'bledne_wejscie'],
            'a tekst that is a number'   => [self::report(['zgoda' => true, 'tekst' => 5]), 400, 'bledne_wejscie'],
            'a text without consent'     => [self::report(['tekst' => self::TEXT]), 400, 'brak_zgody'],
            'a text with zgoda false'    => [self::report(['zgoda' => false, 'tekst' => self::TEXT]), 400, 'brak_zgody'],
            'a blank text'               => [self::report(['zgoda' => true, 'tekst' => "  \n"]), 400, 'brak_tekstu'],
            'a text over 3000'           => [self::report(['zgoda' => true, 'tekst' => str_repeat('a', 3001)]), 413, 'limit_dlugosci'],
            'a text, same qualification' => [self::report($text + ['poprawna' => ['kwalifikacja' => 'zablokowane', 'kategoria' => null]]), 400, 'tekst_bez_zmiany_kwalifikacji'],
        ];
    }

    public function testABodyThatIsNoObjectOrIsTooBigIsRefused(): void
    {
        $cfg = $this->config();
        $intake = new Intake($cfg);
        foreach (['[]', '"x"', 'nie json', ''] as $body) {
            self::assertSame([400, 'bledne_wejscie'], $this->codeOf($intake->handleReport($cfg->key, null, $body)), $body);
            self::assertSame([400, 'bledne_wejscie'], $this->codeOf($intake->handleWithdrawal($cfg->key, null, $body)), $body);
        }
        $padded = str_repeat('a', 101921);
        self::assertSame([413, 'za_duze_zadanie'], $this->codeOf($intake->handleReport($cfg->key, null, $padded)));
        self::assertSame([413, 'za_duze_zadanie'], $this->codeOf($intake->handleWithdrawal($cfg->key, null, $padded)));
        self::assertSame([401, 'brak_klucza'], $this->codeOf($intake->handleReport('inny', null, '{}')));
        self::assertSame([401, 'brak_klucza'], $this->codeOf($intake->handleWithdrawal(null, null, '{}')));
    }

    public function testAWithdrawalByIdRemovesThatReportsTextAndByWszystkieEveryText(): void
    {
        $cfg = $this->config();
        foreach (['kom-1', 'kom-2', 'kom-3'] as $id) {
            $this->send($cfg, self::report(['id' => $id, 'zgoda' => true, 'tekst' => self::TEXT]));
        }
        $relayed = new Relayed($cfg->relayedPath());
        self::assertSame(['kom-1', 'kom-2', 'kom-3'], array_keys($relayed->all()));

        self::assertSame([200, ['wycofano' => true]], $this->pair($this->withdraw($cfg, ['id' => 'kom-2'])));
        self::assertSame(['kom-1', 'kom-3'], array_keys($relayed->all()));
        // Idempotent, and an id that held nothing is the same 200.
        self::assertSame([200, ['wycofano' => true]], $this->pair($this->withdraw($cfg, ['id' => 'kom-2'])));
        self::assertSame([200, ['wycofano' => true]], $this->pair($this->withdraw($cfg, ['id' => 'nigdy'])));
        self::assertSame(['kom-1', 'kom-3'], array_keys($relayed->all()));

        self::assertSame([200, ['wycofano' => true]], $this->pair($this->withdraw($cfg, ['wszystkie' => true])));
        self::assertSame([], $relayed->all());
        self::assertSame([200, ['wycofano' => true]], $this->pair($this->withdraw($cfg, ['wszystkie' => true])));
    }

    /**
     * @dataProvider badWithdrawals
     */
    public function testAWithdrawalNeedsExactlyOneOfIdAndWszystkie(string $body, string $code): void
    {
        $cfg = $this->config();
        (new Relayed($cfg->relayedPath()))->put('kom-1', self::TEXT);
        self::assertSame([400, $code], $this->codeOf($this->withdraw($cfg, $body)));
        self::assertSame(['kom-1'], array_keys((new Relayed($cfg->relayedPath()))->all()), 'a refused withdrawal reaches nothing');
    }

    /** @return array<string,array{0:string,1:string}> */
    public function badWithdrawals(): array
    {
        return [
            'neither'              => ['{}', 'bledne_wejscie'],
            'both'                 => ['{"id":"kom-1","wszystkie":true}', 'bledne_wejscie'],
            'a null id and wszystkie' => ['{"id":null,"wszystkie":true}', 'bledne_wejscie'],
            'wszystkie false'      => ['{"wszystkie":false}', 'bledne_wejscie'],
            'wszystkie a string'   => ['{"wszystkie":"true"}', 'bledne_wejscie'],
            'another field'        => ['{"id":"kom-1","klucz_id":"x"}', 'bledne_wejscie'],
            'a null id'            => ['{"id":null}', 'bledny_identyfikator'],
            'an id off its pattern' => ['{"id":"a b"}', 'bledny_identyfikator'],
            'a numeric id'         => ['{"id":5}', 'bledny_identyfikator'],
        ];
    }

    public function testEveryDocumentedRefusalCanBeForcedOnItsRouteAndNoOther(): void
    {
        $cfg = $this->config();
        $intake = new Intake($cfg);
        foreach (Intake::reportCodes() as $code) {
            $answer = $intake->handleReport($cfg->key, $code, '{}');
            self::assertSame($code, $answer['body']['blad']['kod'], $code);
            self::assertStringNotContainsString('%d', $answer['body']['blad']['komunikat'], $code);
        }
        foreach (Intake::withdrawalCodes() as $code) {
            self::assertSame($code, $intake->handleWithdrawal($cfg->key, $code, '{}')['body']['blad']['kod'], $code);
        }
        // Another route's code is never sent here.
        foreach (['kolejka_pelna', 'tylko_klucze_platne', 'bledny_kontekst', 'limit_wycofan_klucza', 'cos_innego'] as $code) {
            self::assertSame([400, 'atrapa_nieznany_kod'], $this->codeOf($intake->handleReport($cfg->key, $code, '{}')), $code);
        }
        foreach (['kolejka_pelna', 'limit_zgloszen_klucza', 'brak_zgody'] as $code) {
            self::assertSame([400, 'atrapa_nieznany_kod'], $this->codeOf($intake->handleWithdrawal($cfg->key, $code, '{}')), $code);
        }
        // And the report codes are not the assessment routes' either.
        self::assertSame([], array_intersect(['limit_zgloszen_klucza', 'przekazanie_nieudane', 'brak_zgody', 'wycofanie_nieudane'],
            array_merge(Intake::batchCodes(), Intake::syncCodes())));
        // The key store's three 503s are answered on both new routes, with Retry-After.
        foreach (Intake::KEY_STORE_CODES as $code) {
            self::assertArrayHasKey('headers', $intake->handleReport($cfg->key, $code, '{}'), $code);
            self::assertArrayHasKey('headers', $intake->handleWithdrawal($cfg->key, $code, '{}'), $code);
        }
    }

    /** The refusals that tell the client the consent or the report still stands carry a wait where the gateway sends one. */
    public function testTheWaitsOfTheNewRefusals(): void
    {
        $cfg = $this->config();
        $intake = new Intake($cfg);
        self::assertSame(30, $intake->handleReport($cfg->key, 'limit_zgloszen_klucza', '{}')['body']['blad']['ponow_za_s']);
        self::assertSame(60, $intake->handleReport($cfg->key, 'licznik_niedostepny', '{}')['body']['blad']['ponow_za_s']);
        self::assertSame(30, $intake->handleWithdrawal($cfg->key, 'limit_wycofan_klucza', '{}')['body']['blad']['ponow_za_s']);
        self::assertArrayNotHasKey('ponow_za_s', $intake->handleWithdrawal($cfg->key, 'wycofanie_nieudane', '{}')['body']['blad']);
        self::assertArrayNotHasKey('ponow_za_s', $intake->handleWithdrawal($cfg->key, 'wycofanie_niedostepne', '{}')['body']['blad']);
    }

    /** @return array{0:int,1:string} */
    private function codeOf(array $answer): array
    {
        return [$answer['status'], $answer['body']['blad']['kod']];
    }

    /** @return array{0:int,1:array} */
    private function pair(array $answer): array
    {
        return [$answer['status'], $answer['body']];
    }
}
