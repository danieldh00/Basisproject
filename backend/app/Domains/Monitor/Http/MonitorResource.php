<?php

namespace App\Domains\Monitor\Http;

use App\Domains\Monitor\Monitor;
use App\Domains\Monitor\MonitorCredential;
use App\Domains\Project\ProjectWork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The fields of monitors in API answers (ADR 0071), chosen explicitly. The owner gets everything except secrets; a
 * member (who only sees monitors of projects shared with them) gets state and figures, not the address, the
 * mail addresses or the details of the health API.
 */
final class MonitorResource
{
    /**
     * @param  list<Monitor>  $monitors
     * @return list<array<string, mixed>>
     */
    public static function collection(array $monitors, bool $owner, ProjectWork $work): array
    {
        $ids = array_map(static fn (Monitor $monitor): string => $monitor->id, $monitors);
        $projects = $work->labels(array_values(array_filter(array_map(static fn (Monitor $monitor): ?string => $monitor->project_id, $monitors))));
        $uptime = self::uptime($ids);
        $tokens = $owner ? MonitorCredential::query()->select(['monitor_id', 'token_hint', 'updated_at'])->whereIn('monitor_id', $ids)->get()->keyBy('monitor_id') : collect();

        return array_map(static function (Monitor $monitor) use ($owner, $projects, $uptime, $tokens): array {
            $label = $monitor->project_id === null ? null : ($projects[$monitor->project_id] ?? null);
            $data = [
                'id' => $monitor->id,
                'name' => $monitor->name,
                'kind' => $monitor->kind,
                'project' => $monitor->project_id === null || $label === null ? null : ['id' => $monitor->project_id, 'label' => $label],
                'state' => $monitor->state,
                'state_since' => $monitor->state_since?->utc()->toIso8601ZuluString(),
                'last_checked_at' => $monitor->last_checked_at?->utc()->toIso8601ZuluString(),
                'last_ok_at' => $monitor->last_ok_at?->utc()->toIso8601ZuluString(),
                'last_error' => $monitor->last_error,
                'last_latency_ms' => $monitor->last_latency_ms,
                'app_version' => $monitor->app_version,
                'uptime_24h' => $uptime[$monitor->id]['day'] ?? null,
                'uptime_7d' => $uptime[$monitor->id]['week'] ?? null,
                'muted_until' => $monitor->muted() ? $monitor->muted_until?->utc()->toIso8601ZuluString() : null,
                'ssl_expires_at' => $monitor->ssl_expires_at?->utc()->toIso8601ZuluString(),
            ];
            if (! $owner) {
                return $data;
            }
            $token = $tokens->get($monitor->id);

            return [
                ...$data,
                'url' => $monitor->url,
                'enabled' => $monitor->enabled,
                'expected_status' => $monitor->expected_status,
                'min_level' => $monitor->min_level,
                'notify_emails' => $monitor->notify_emails,
                'last_status' => $monitor->last_status,
                'details' => $monitor->details,
                'logs_error' => $monitor->logs_error,
                'token' => $token === null ? null : ['hint' => $token->token_hint, 'updated_at' => $token->updated_at->utc()->toIso8601ZuluString()],
                'created_at' => $monitor->created_at->utc()->toIso8601ZuluString(),
            ];
        }, $monitors);
    }

    /**
     * Percentage of checks that were fine over the last 24 hours and 7 days, one decimal; null without checks.
     *
     * @param  list<string>  $ids
     * @return array<string, array{day: float|null, week: float|null}>
     */
    private static function uptime(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $dayAgo = CarbonImmutable::now()->subDay();
        $rows = DB::table('monitor_checks')
            ->selectRaw('monitor_id, count(*) filter (where checked_at > ?) as day_total, count(*) filter (where checked_at > ? and ok) as day_ok, count(*) as week_total, count(*) filter (where ok) as week_ok', [$dayAgo, $dayAgo])
            ->whereIn('monitor_id', $ids)
            ->where('checked_at', '>', CarbonImmutable::now()->subDays(7))
            ->groupBy('monitor_id')
            ->get();
        $result = [];
        foreach ($rows as $row) {
            $result[self::text($row->monitor_id)] = [
                'day' => self::percent(self::number($row->day_ok), self::number($row->day_total)),
                'week' => self::percent(self::number($row->week_ok), self::number($row->week_total)),
            ];
        }

        return $result;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function percent(int $ok, int $total): ?float
    {
        return $total === 0 ? null : round($ok / $total * 100, 1);
    }
}
