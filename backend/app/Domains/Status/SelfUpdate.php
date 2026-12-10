<?php

namespace App\Domains\Status;

use Carbon\CarbonImmutable;

/**
 * The app's side of "Nu updaten" (ADR 0046). The app never updates itself: it has no Docker access and no rights on the
 * host. It only drops a small request file in a folder shared with the host; a systemd path unit starts servertaak 0002,
 * which pulls the newest images, migrates, restarts and rolls back on failure, and reports progress in `run.json`.
 * The request carries no data from a user besides a yes/no (`force`: try images that failed before once more), so the
 * host has nothing to trust or to validate beyond that. What the host writes is sanitised here before it is shown.
 */
final class SelfUpdate
{
    public const string REQUEST_FILE = 'request.json';

    public const string RUN_FILE = 'run.json';

    private const int MAX_FILE_BYTES = 4096;

    /** A run that says "bezig" for longer than this has been cut off (host restart, killed script). */
    private const int STALE_AFTER_SECONDS = 30 * 60;

    private const array STATES = ['bezig', 'geslaagd', 'mislukt', 'ongewijzigd'];

    private const array STEPS = ['ophalen', 'starten', 'terugzetten', 'klaar'];

    private const array TRIGGERS = ['aanvraag', 'timer'];

    /** Whether this host has the folders mounted; false in development and CI. */
    public function supported(): bool
    {
        $request = config()->string('update.request_dir');
        $status = config()->string('update.status_dir');

        return $request !== '' && $status !== '' && is_dir($request) && is_writable($request) && is_dir($status);
    }

    /** Whether a request is waiting for the host to pick it up. */
    public function pending(): bool
    {
        return $this->supported() && file_exists($this->requestPath());
    }

    /**
     * The host's last report, or null when there is none (yet) or it is unreadable.
     *
     * @return array{state: string, step: string, trigger: string, started_at: string|null, finished_at: string|null, message: string}|null
     */
    public function run(): ?array
    {
        if (! $this->supported()) {
            return null;
        }
        $path = config()->string('update.status_dir').'/'.self::RUN_FILE;
        if (is_link($path) || ! is_file($path) || filesize($path) > self::MAX_FILE_BYTES) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || ! is_string($data['state'] ?? null) || ! in_array($data['state'], self::STATES, true)) {
            return null;
        }

        $step = $data['step'] ?? null;
        $trigger = $data['trigger'] ?? null;
        $startedAt = self::time($data['startedAt'] ?? null);
        $run = [
            'state' => $data['state'],
            'step' => is_string($step) && in_array($step, self::STEPS, true) ? $step : 'klaar',
            'trigger' => is_string($trigger) && in_array($trigger, self::TRIGGERS, true) ? $trigger : 'timer',
            'started_at' => $startedAt,
            'finished_at' => self::time($data['finishedAt'] ?? null),
            'message' => self::text($data['message'] ?? null),
        ];
        if ($run['state'] === 'bezig' && ($startedAt === null || CarbonImmutable::parse($startedAt)->addSeconds(self::STALE_AFTER_SECONDS)->isPast())) {
            $run['state'] = 'mislukt';
            $run['message'] = 'Geen voortgang meer gemeld; de update is waarschijnlijk onderbroken. Controleer de server.';
        }

        return $run;
    }

    /** Whether a run is going on right now (a stale one does not count). */
    public function busy(): bool
    {
        return $this->pending() || ($this->run()['state'] ?? null) === 'bezig';
    }

    /**
     * Drops the request for the host. Written to a temp file and renamed, so the host never sees half a file; the path
     * unit fires on the final name only.
     */
    public function request(bool $force): void
    {
        $dir = config()->string('update.request_dir');
        $temp = $dir.'/.request.'.bin2hex(random_bytes(6)).'.tmp';
        file_put_contents($temp, json_encode(['requested_at' => now()->utc()->toIso8601ZuluString(), 'force' => $force], JSON_THROW_ON_ERROR));
        @chmod($temp, 0644);
        rename($temp, $this->requestPath());
    }

    private function requestPath(): string
    {
        return config()->string('update.request_dir').'/'.self::REQUEST_FILE;
    }

    private static function time(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $value) !== 1) {
            return null;
        }

        return $value;
    }

    private static function text(mixed $value): string
    {
        $text = is_string($value) ? (string) preg_replace('/[\x00-\x1f\x7f]/u', ' ', $value) : '';

        return mb_substr($text, 0, 300);
    }
}
