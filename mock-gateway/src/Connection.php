<?php

declare(strict_types=1);

namespace Minos\Mock;

/**
 * Closes the current request's connection without an answer ({@see Scenario::NO_ANSWER}).
 *
 * PHP's built-in server always answers and gives a script no handle on its connection. A
 * child process inherits that connection, though, and the command-line PHP can open an
 * inherited descriptor: the child finds the socket whose peer is this request's client and
 * shuts it down for both processes. The client sees the connection end with no status and no
 * body; the server carries on with the next request.
 */
final class Connection
{
    /** The child: exits 0 once it has shut down the socket whose peer is its argument. */
    private const CHILD = <<<'PHP'
for ($fd = 3; $fd < 1024; $fd++) {
    $socket = @fopen("php://fd/$fd", "r+");
    if ($socket !== false && @stream_socket_get_name($socket, true) === $argv[1]) {
        exit(stream_socket_shutdown($socket, STREAM_SHUT_RDWR) ? 0 : 1);
    }
}
exit(1);
PHP;

    /**
     * Shuts the connection down.
     *
     * @param string $address The client's address (`REMOTE_ADDR`).
     * @param string $port    The client's port (`REMOTE_PORT`).
     * @return bool False when it could not (a system without inherited descriptors, such as
     *     Windows): the client then still waits for an answer.
     */
    public static function close(string $address, string $port): bool
    {
        $peer = (strpos($address, ':') === false ? $address : '[' . $address . ']') . ':' . $port;
        $null = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
        // An array, not a string: no shell in between. `-n`: no ini file, whose settings
        // could print or disable something.
        $child = proc_open([PHP_BINARY, '-n', '-r', self::CHILD, '--', $peer], [1 => $null, 2 => $null], $pipes);
        return is_resource($child) && proc_close($child) === 0;
    }
}
