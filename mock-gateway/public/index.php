<?php

declare(strict_types=1);

/*
 * The mock gateway's routes, for PHP's built-in server:
 *
 *   php -S 127.0.0.1:8100 -t mock-gateway/public
 *
 * `POST /api/v1/b2b/oceny` (a batch) and `POST /api/v1/b2b/ocena` (one comment,
 * synchronously) answer like the real ones, also without `/v1` (`/api/b2b/…`), the alias
 * the gateway documents for its routes; everything else is `404 nie_znaleziono`. A batch's
 * verdicts are delivered by `bin/worker.php`, not here — as in the real gateway, the
 * request only queues. The synchronous route, once opened (`MINOS_MOCK_SYNC=1`), answers
 * the verdict itself and queues nothing. `POST /api/v1/b2b/zgloszenia` (a wrong-verdict
 * report) and `POST /api/v1/b2b/zgloszenia/wycofanie` (a consent withdrawn) answer like the
 * gateway's, also without `/v1`.
 *
 * Mock-only, for tests: `X-Minos-Mock-Error` or the next step of `scenario.json`
 * ({@see \Minos\Mock\Scenario}) chooses what a request gets, and `MINOS_MOCK_REQUESTS=1`
 * records every request ({@see \Minos\Mock\RequestLog}).
 */

require __DIR__ . '/../autoload.php';

use Minos\Mock\Config;
use Minos\Mock\Connection;
use Minos\Mock\Intake;
use Minos\Mock\RequestLog;
use Minos\Mock\Scenario;

$receivedAt = microtime(true);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$key = isset($_SERVER['HTTP_X_GATEWAY_KEY']) ? (string)$_SERVER['HTTP_X_GATEWAY_KEY'] : null;
$force = isset($_SERVER['HTTP_X_MINOS_MOCK_ERROR']) ? (string)$_SERVER['HTTP_X_MINOS_MOCK_ERROR'] : '';
$body = (string)file_get_contents('php://input');
$cfg = Config::fromEnv();

// `oceny`, `ocena`, `zgloszenia` or `wycofanie`; null for any other path or method.
$route = $method === 'POST' && preg_match('~^/api/(?:v1/)?b2b/(oceny|ocena|zgloszenia|zgloszenia/wycofanie)\z~', $path, $m)
    ? basename($m[1]) : null;

// The mock-only surface comes after the key, as the header always did: a request without the
// mock's key gets its `401`, and takes no step of the scenario file.
$step = '';
$refusal = null;
if ($route !== null && $cfg->keyState($key) === 'known') {
    try {
        $step = $force !== '' ? $force : (string)(new Scenario($cfg->scenarioPath()))->take($route);
    } catch (\UnexpectedValueException $e) {
        $refusal = Intake::badScenario($e->getMessage());
    }
}
$noAnswer = $step === Scenario::NO_ANSWER;
$delayS = (int)Scenario::slowS($step);
// Neither changes how the request is handled, only what becomes of its answer.
$code = $noAnswer || $delayS > 0 ? null : $step;

$intake = new Intake($cfg);
if ($route === null) {
    $answer = ['status' => 404, 'body' => ['blad' => ['kod' => 'nie_znaleziono', 'komunikat' => 'Nie ma tu nic.']]];
} elseif ($refusal !== null) {
    $answer = $refusal;
} elseif ($route === 'oceny') {
    $answer = $intake->handle($key, $code, $body, time());
} elseif ($route === 'ocena') {
    $answer = $intake->handleSync($key, $code, $body);
} elseif ($route === 'zgloszenia') {
    $answer = $intake->handleReport($key, $code, $body);
} else {
    $answer = $intake->handleWithdrawal($key, $code, $body);
}

if ($cfg->logRequests) {
    $decoded = json_decode($body);
    (new RequestLog($cfg->requestsPath()))->append([
        'received_at' => round($receivedAt, 3),
        'path'        => $path,
        'route'       => $route,
        'key'         => $cfg->keyState($key),
        'scenario'    => $step === '' ? null : $step,
        'body'        => $decoded instanceof \stdClass ? $decoded : $body,
        'status'      => $noAnswer ? null : $answer['status'],
        'kod'         => $noAnswer ? null : ($answer['body']['blad']['kod'] ?? null),
        'delay_s'     => $delayS,
    ]);
}
if ($noAnswer) {
    if (Connection::close((string)$_SERVER['REMOTE_ADDR'], (string)$_SERVER['REMOTE_PORT'])) {
        return;
    }
    $answer = Intake::badScenario('ten system nie pozwala zamknąć połączenia bez odpowiedzi');
}
if ($delayS > 0) {
    sleep($delayS);
}

http_response_code($answer['status']);
header('Cache-Control: no-store');
foreach ($answer['headers'] ?? [] as $name => $value) {
    header($name . ': ' . $value);
}
if (isset($answer['raw'])) {
    // A mock-only scenario: a body that is not JSON (`X-Minos-Mock-Error: 503-nie-json`).
    header('Content-Type: text/html; charset=utf-8');
    echo $answer['raw'];
} else {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($answer['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
