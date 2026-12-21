<?php

namespace App\Domains\Monitor\Client;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Reads the answers of a health API as described in the contract (ADR 0071, docs/features/status-monitor.md) and
 * refuses everything else with a short code. Pure: no network, so every deviation is testable.
 */
final class HealthParser
{
    public const int CONTRACT = 1;

    private const array STATUSES = ['ok', 'degraded', 'down'];

    private const array LEVELS = ['error', 'critical', 'alert', 'emergency'];

    /**
     * `GET /health`: `{"contract":1,"status":"ok|degraded|down","version":"1.2.3","checks":[{"name","status","detail"}]}`.
     *
     * @return array{state: 'up'|'degraded'|'down', version: string|null, details: list<array{name: string, status: string, detail: string|null}>}
     *
     * @throws MonitorFailure
     */
    public static function health(mixed $json): array
    {
        if (! is_array($json) || array_is_list($json)) {
            throw new MonitorFailure('invalid_response');
        }
        if (($json['contract'] ?? null) !== self::CONTRACT) {
            throw new MonitorFailure('unsupported_contract');
        }
        $status = $json['status'] ?? null;
        if (! is_string($status) || ! in_array($status, self::STATUSES, true)) {
            throw new MonitorFailure('invalid_response');
        }
        $version = $json['version'] ?? null;
        $details = [];
        $checks = $json['checks'] ?? [];
        if (! is_array($checks) || ! array_is_list($checks) || count($checks) > 30) {
            throw new MonitorFailure('invalid_response');
        }
        foreach ($checks as $check) {
            if (! is_array($check) || ! is_string($check['name'] ?? null) || ! is_string($check['status'] ?? null) || ! in_array($check['status'], self::STATUSES, true)) {
                throw new MonitorFailure('invalid_response');
            }
            $detail = $check['detail'] ?? null;
            $details[] = [
                'name' => LogText::clean($check['name'], 60),
                'status' => $check['status'],
                'detail' => is_string($detail) && $detail !== '' ? LogText::clean($detail, 200) : null,
            ];
        }

        return [
            'state' => match ($status) {
                'ok' => 'up',
                'degraded' => 'degraded',
                default => 'down',
            },
            'version' => is_string($version) && $version !== '' ? LogText::clean($version, 40) : null,
            'details' => $details,
        ];
    }

    /**
     * `GET /health/logs`: `{"contract":1,"entries":[{"id","level","time","message","fingerprint?","context?"}],"next_cursor":"…"|null}`.
     * An entry below the monitor's lowest level is skipped here, as a second line of defence.
     *
     * @throws MonitorFailure
     */
    public static function logs(mixed $json, string $minLevel, string $previousCursor = ''): LogPage
    {
        if (! is_array($json) || array_is_list($json)) {
            throw new MonitorFailure('invalid_response');
        }
        if (($json['contract'] ?? null) !== self::CONTRACT) {
            throw new MonitorFailure('unsupported_contract');
        }
        $entries = $json['entries'] ?? null;
        if (! is_array($entries) || ! array_is_list($entries) || count($entries) > 200) {
            throw new MonitorFailure('invalid_response');
        }
        $minimum = (int) array_search($minLevel, self::LEVELS, true);
        $result = [];
        foreach ($entries as $entry) {
            $parsed = self::entry($entry, $minimum);
            if ($parsed !== null) {
                $result[] = $parsed;
            }
        }
        $cursor = $json['next_cursor'] ?? null;
        if ($cursor !== null && (! is_string($cursor) || strlen($cursor) > 200 || preg_match('/^[\x21-\x7E]*$/', $cursor) !== 1)) {
            throw new MonitorFailure('invalid_response');
        }

        return new LogPage($result, $cursor === null || $cursor === '' ? ($previousCursor === '' ? null : $previousCursor) : $cursor);
    }

    private static function entry(mixed $entry, int $minimum): ?LogEntry
    {
        if (! is_array($entry) || ! is_string($entry['level'] ?? null) || ! is_string($entry['message'] ?? null) || ! is_string($entry['time'] ?? null)) {
            throw new MonitorFailure('invalid_response');
        }
        $level = strtolower($entry['level']);
        $index = array_search($level, self::LEVELS, true);
        if ($index === false || $index < $minimum) {
            return null;
        }
        try {
            $time = CarbonImmutable::parse($entry['time'])->utc();
        } catch (Throwable) {
            throw new MonitorFailure('invalid_response');
        }
        $message = LogText::clean($entry['message'], 500);
        $given = $entry['fingerprint'] ?? null;
        $context = $entry['context'] ?? null;
        $contextText = null;
        if (is_array($context) && $context !== []) {
            $encoded = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
            $contextText = $encoded === false ? null : LogText::clean($encoded, 1500);
        }
        $id = $entry['id'] ?? null;

        return new LogEntry(
            is_string($id) ? mb_substr($id, 0, 100) : '',
            $level,
            $time,
            $message,
            LogText::fingerprint($message, is_string($given) ? $given : null),
            $contextText,
        );
    }
}
