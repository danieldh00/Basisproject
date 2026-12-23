<?php

namespace App\Domains\House;

use App\Domains\Monitor\MonitorUrl;
use Carbon\CarbonImmutable;
use Closure;
use ErrorException;
use JsonException;
use Throwable;

/**
 * Asks Home Assistant what only its WebSocket API offers a user without admin rights (ADR 0080): which devices and rooms
 * there are, the energy settings, and long-term statistics. This speaks the small part of RFC 6455 that takes: connect,
 * log in, ask, read, close. TLS is verified as usual and the address passes the same check as every other call.
 */
final class HomeAssistantSocket
{
    private const int SECONDS = 15;

    private const int MAX_BYTES = 8 * 1024 * 1024;

    /** @var (Closure(): (resource|false))|null Replaces the connection in tests. */
    public static ?Closure $opener = null;

    /** Fixed handshake key in tests; random otherwise. */
    public static ?string $key = null;

    /**
     * Rooms, devices, entities and energy settings, as Home Assistant keeps them. The energy parts are empty when the
     * Energy dashboard was never set up.
     *
     * @return array{areas: list<array<array-key, mixed>>, devices: list<array<array-key, mixed>>, entities: list<array<array-key, mixed>>, energy: array<array-key, mixed>, costs: array<array-key, mixed>}
     *
     * @throws HouseFailure
     */
    public function registry(HouseConnection $connection): array
    {
        [$areas, $devices, $entities, $energy, $info] = self::ask($connection, [
            ['type' => 'config/area_registry/list'],
            ['type' => 'config/device_registry/list'],
            ['type' => 'config/entity_registry/list'],
            ['type' => 'energy/get_prefs'],
            ['type' => 'energy/info'],
        ]);
        if ($areas === null || $devices === null || $entities === null) {
            throw new HouseFailure('invalid_response');
        }
        $rows = static fn (array $list): array => array_values(array_filter($list, is_array(...)));

        return [
            'areas' => $rows($areas), 'devices' => $rows($devices), 'entities' => $rows($entities), 'energy' => $energy ?? [],
            'costs' => is_array($info['cost_sensors'] ?? null) ? $info['cost_sensors'] : [],
        ];
    }

    /**
     * The rows per sensor and, for a single day, every meter reading at the end of the last whole hour.
     *
     * @param  non-empty-list<string>  $sensors
     * @return array{array<string, list<array{start: int, change: float|null, mean: float|null, min: float|null, max: float|null}>>, array<string, float>}
     *
     * @throws HouseFailure
     */
    public function statistics(HouseConnection $connection, array $sensors, HouseHistory $history): array
    {
        $day = $history->device === null && $history->step === 'hour';
        [$answer] = self::ask($connection, [[
            'type' => 'recorder/statistics_during_period',
            // An hour earlier for a day: just after midnight the reading comes from yesterday.
            'start_time' => ($day ? $history->start->subHour() : $history->start)->toIso8601String(),
            // Home Assistant also returns the step that starts exactly at the end.
            'end_time' => $history->end->subSecond()->toIso8601String(),
            'statistic_ids' => $sensors,
            'period' => $history->step,
            'types' => [...['change', 'mean', 'min', 'max'], ...($day ? ['state'] : [])],
        ]]);
        if ($answer === null) {
            throw new HouseFailure('invalid_response');
        }
        $series = [];
        $readings = [];
        foreach ($sensors as $sensor) {
            $rows = is_array($answer[$sensor] ?? null) ? $answer[$sensor] : [];
            $series[$sensor] = array_values(array_filter(self::rows($rows), static fn (array $row): bool => $row['start'] >= $history->start->getTimestamp() || ! $day));
            $last = end($rows);
            if ($day && is_array($last) && is_numeric($last['state'] ?? null)) {
                $readings[$sensor] = (float) $last['state'];
            }
        }

        return [$series, $readings];
    }

    /**
     * The weather, the lamps and who was at home on one day, as Home Assistant recorded them. Empty where it remembers nothing.
     *
     * @param  list<string>  $lamps
     * @param  list<string>  $persons
     * @return array{weather: list<array<string, int|float|string>>, lamps: array<string, list<array{int, bool, int|null, int|null, list<int>|null}>>, persons: array<string, list<array{int, bool}>>}
     *
     * @throws HouseFailure
     */
    public function day(HouseConnection $connection, ?string $weather, array $lamps, array $persons, HouseDay $day): array
    {
        $entities = [...($weather === null ? [] : [$weather]), ...$lamps];
        // Of a person only the state is asked: the attributes hold where somebody was, and that is nobody's business here.
        $questions = array_values(array_filter([
            $entities === [] ? null : self::recorded($entities, $day, true),
            $persons === [] ? null : self::recorded($persons, $day, false),
        ]));
        if ($questions === []) {
            return ['weather' => [], 'lamps' => [], 'persons' => []];
        }
        $answer = [];
        foreach (self::ask($connection, $questions) as $part) {
            if ($part === null) {
                throw new HouseFailure('invalid_response');
            }
            $answer += $part;
        }

        return [
            'weather' => $weather === null ? [] : HouseDayLog::weather($answer[$weather] ?? null, $day),
            'lamps' => array_filter(array_combine($lamps, array_map(static fn (string $lamp): array => HouseDayLog::lamp($answer[$lamp] ?? null, $day), $lamps))),
            'persons' => array_filter(array_combine($persons, array_map(static fn (string $person): array => HouseDayLog::person($answer[$person] ?? null, $day), $persons))),
        ];
    }

    /**
     * @param  non-empty-list<string>  $entities
     * @return array<string, mixed>
     */
    private static function recorded(array $entities, HouseDay $day, bool $attributes): array
    {
        return [
            'type' => 'history/history_during_period',
            'start_time' => $day->start->toIso8601String(),
            'end_time' => $day->end->min(CarbonImmutable::now())->toIso8601String(),
            'entity_ids' => $entities,
            'include_start_time_state' => true,
            'significant_changes_only' => ! $attributes,
            'minimal_response' => ! $attributes,
            'no_attributes' => ! $attributes,
        ];
    }

    /**
     * Asks the questions one by one over one connection.
     *
     * @param  non-empty-list<array<string, mixed>>  $questions
     * @return non-empty-list<array<array-key, mixed>|null> null where Home Assistant answered with an error
     */
    private static function ask(HouseConnection $connection, array $questions): array
    {
        try {
            $stream = self::open($connection->base_url);
            try {
                self::expect($stream, 'auth_required');
                self::send($stream, ['type' => 'auth', 'access_token' => $connection->token]);
                self::expect($stream, 'auth_ok');
                $answers = [];
                foreach ($questions as $i => $question) {
                    self::send($stream, ['id' => $i + 1, ...$question]);
                    $answer = self::expect($stream, 'result');
                    $answers[] = ($answer['success'] ?? null) === true && is_array($answer['result'] ?? null) ? $answer['result'] : null;
                }

                return $answers;
            } finally {
                fclose($stream);
            }
        } catch (ErrorException) {
            // PHP warns when the other side hangs up halfway; Laravel turns that warning into this exception.
            throw new HouseFailure('unreachable');
        }
    }

    /**
     * @param  array<array-key, mixed>  $rows
     * @return list<array{start: int, change: float|null, mean: float|null, min: float|null, max: float|null}>
     */
    private static function rows(array $rows): array
    {
        $clean = [];
        foreach (array_slice($rows, 0, 400) as $row) {
            if (! is_array($row) || ! is_numeric($row['start'] ?? null)) {
                continue;
            }
            $number = static fn (string $key): ?float => is_numeric($row[$key] ?? null) ? round((float) $row[$key], 4) : null;
            $clean[] = ['start' => intdiv((int) $row['start'], 1000), 'change' => $number('change'), 'mean' => $number('mean'), 'min' => $number('min'), 'max' => $number('max')];
        }

        return $clean;
    }

    /**
     * @return resource
     */
    private static function open(string $baseUrl)
    {
        $addresses = MonitorUrl::addresses($baseUrl);
        if ($addresses === null || $addresses === []) {
            throw new HouseFailure($addresses === null ? 'blocked_url' : 'unreachable');
        }
        $host = (string) parse_url($baseUrl, PHP_URL_HOST);
        $port = parse_url($baseUrl, PHP_URL_PORT) ?: 443;
        if (self::$opener !== null) {
            $stream = (self::$opener)();
        } else {
            $context = stream_context_create(['ssl' => ['peer_name' => $host, 'SNI_enabled' => true]]);
            try {
                $stream = stream_socket_client('tls://'.MonitorUrl::bracketed($addresses[0]).":{$port}", $code, $message, 5, STREAM_CLIENT_CONNECT, $context);
            } catch (Throwable) {
                $stream = false;
            }
        }
        if ($stream === false) {
            throw new HouseFailure('unreachable');
        }
        stream_set_timeout($stream, self::SECONDS);
        $key = self::$key ?? base64_encode(random_bytes(16));
        $authority = $port === 443 ? $host : "{$host}:{$port}";
        self::write($stream, "GET /api/websocket HTTP/1.1\r\nHost: {$authority}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: {$key}\r\nSec-WebSocket-Version: 13\r\n\r\n");
        $head = '';
        while (! str_ends_with($head, "\r\n\r\n")) {
            $line = fgets($stream, 8192);
            if ($line === false || strlen($head) > 32768) {
                fclose($stream);
                throw new HouseFailure('unreachable');
            }
            $head .= $line;
        }
        // RFC 6455 section 4.2.2 prescribes SHA-1 here. It only proves that the other end speaks WebSocket; TLS and the token do the security.
        // nosemgrep: php.lang.security.weak-crypto
        $accept = base64_encode(sha1($key.'258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
        if (preg_match('/\AHTTP\/1\.1 101 /', $head) !== 1 || preg_match('/^sec-websocket-accept:\s*'.preg_quote($accept, '/').'\s*$/im', $head) !== 1) {
            fclose($stream);
            throw new HouseFailure('unreachable');
        }

        return $stream;
    }

    /**
     * Reads messages until the expected one arrives.
     *
     * @param  resource  $stream
     * @return array<array-key, mixed>
     */
    private static function expect($stream, string $type): array
    {
        for ($i = 0; $i < 10; $i++) {
            try {
                $message = json_decode(self::message($stream), true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new HouseFailure('invalid_response');
            }
            $got = is_array($message) ? ($message['type'] ?? null) : null;
            if ($got === 'auth_invalid') {
                throw new HouseFailure('unauthorized');
            }
            if (is_array($message) && $got === $type) {
                return $message;
            }
        }
        throw new HouseFailure('invalid_response');
    }

    /**
     * @param  resource  $stream
     * @param  array<string, mixed>  $message
     */
    private static function send($stream, array $message): void
    {
        self::frame($stream, 0x1, json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /**
     * One masked frame, as a client must send it.
     *
     * @param  resource  $stream
     * @param  int<0, 15>  $opcode
     */
    private static function frame($stream, int $opcode, string $body): void
    {
        $length = strlen($body);
        $head = chr(0x80 | $opcode).($length < 126 ? chr(0x80 | $length) : ($length < 65536 ? chr(0x80 | 126).pack('n', $length) : chr(0x80 | 127).pack('J', $length)));
        $mask = random_bytes(4);
        self::write($stream, $head.$mask.($body ^ str_pad('', $length, $mask)));
    }

    /**
     * One whole text message; answers a ping on the way.
     *
     * @param  resource  $stream
     */
    private static function message($stream): string
    {
        $text = '';
        while (true) {
            $head = self::read($stream, 2);
            $opcode = ord($head[0]) & 0x0F;
            $length = ord($head[1]) & 0x7F;
            if ($length > 125) {
                $size = unpack($length === 126 ? 'n' : 'J', self::read($stream, $length === 126 ? 2 : 8));
                $length = is_array($size) && is_int($size[1] ?? null) ? $size[1] : -1;
            }
            // A server never masks; an answer longer than any house needs is refused.
            if ((ord($head[1]) & 0x80) !== 0 || $length < 0 || strlen($text) + $length > self::MAX_BYTES) {
                throw new HouseFailure('invalid_response');
            }
            $body = self::read($stream, $length);
            if ($opcode === 0x8) {
                throw new HouseFailure('unreachable');
            }
            if ($opcode === 0x9) {
                self::frame($stream, 0xA, $body);
            }
            if ($opcode < 0x8) {
                $text .= $body;
                if ((ord($head[0]) & 0x80) !== 0) {
                    return $text;
                }
            }
        }
    }

    /**
     * @param  resource  $stream
     */
    private static function read($stream, int $length): string
    {
        $data = '';
        while (($missing = $length - strlen($data)) > 0) {
            $part = fread($stream, $missing);
            if ($part === false || $part === '') {
                throw new HouseFailure('unreachable');
            }
            $data .= $part;
        }

        return $data;
    }

    /**
     * @param  resource  $stream
     */
    private static function write($stream, string $data): void
    {
        while ($data !== '') {
            $written = fwrite($stream, $data);
            if ($written === false || $written === 0) {
                throw new HouseFailure('unreachable');
            }
            $data = substr($data, $written);
        }
    }
}
