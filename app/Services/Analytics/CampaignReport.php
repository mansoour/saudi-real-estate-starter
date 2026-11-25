<?php

namespace App\Services\Analytics;

use App\Models\Payment;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * What tagged visits brought in a period (Members → Campaign links), by their UTM tags
 * "source|medium|campaign": visits, visitors, the accounts made after such a visit, the checkouts
 * opened during one, those paid, and what was paid. Three grouped queries whatever the number of links.
 */
class CampaignReport
{
    /** A visit's tags, compared in lower case. */
    private const TAGS = [
        'lower(analytics_sessions.utm_source)',
        "lower(coalesce(analytics_sessions.utm_medium, ''))",
        "lower(coalesce(analytics_sessions.utm_campaign, ''))",
    ];

    /**
     * @return array<string, array{visits: int, visitors: int, signups: int, checkouts: int, paid: int, revenue: float}>
     */
    public function byTags(CarbonInterface $since): array
    {
        $tags = implode(', ', self::TAGS);
        $key = fn (object $row) => $row->s.'|'.$row->m.'|'.$row->c;
        $rows = [];
        $add = function (object $row, array $values) use (&$rows, $key) {
            $rows[$key($row)] = array_merge($rows[$key($row)] ?? ['visits' => 0, 'visitors' => 0, 'signups' => 0, 'checkouts' => 0, 'paid' => 0, 'revenue' => 0.0], $values);
        };
        $sessions = fn () => DB::table('analytics_sessions')->whereNotNull('analytics_sessions.utm_source')->where('analytics_sessions.started_at', '>=', $since);

        foreach ($sessions()->selectRaw("{$this->select()}, count(*) as visits, count(distinct visitor_id) as visitors")->groupByRaw($tags)->get() as $row) {
            $add($row, ['visits' => (int) $row->visits, 'visitors' => (int) $row->visitors]);
        }

        // An account made at or after such a visit, by the same visitor.
        foreach ($sessions()->join('analytics_visitors', 'analytics_visitors.id', '=', 'analytics_sessions.visitor_id')
            ->join('users', 'users.id', '=', 'analytics_visitors.user_id')->whereColumn('users.created_at', '>=', 'analytics_sessions.started_at')
            ->selectRaw("{$this->select()}, count(distinct users.id) as signups")->groupByRaw($tags)->get() as $row) {
            $add($row, ['signups' => (int) $row->signups]);
        }

        // Checkouts opened during such a visit, those paid and what was paid.
        foreach ($sessions()->join('checkout_attempts', 'checkout_attempts.visit_uuid', '=', 'analytics_sessions.uuid')
            ->leftJoin('payments', fn ($join) => $join->on('payments.id', '=', 'checkout_attempts.payment_id')->where('payments.status', Payment::PAID))
            ->selectRaw("{$this->select()}, count(*) as checkouts, sum(case when checkout_attempts.completed_at is not null then 1 else 0 end) as paid, coalesce(sum(payments.amount), 0) as revenue")
            ->groupByRaw($tags)->get() as $row) {
            $add($row, ['checkouts' => (int) $row->checkouts, 'paid' => (int) $row->paid, 'revenue' => (float) $row->revenue]);
        }

        return $rows;
    }

    /**
     * The same, added up by platform (utm_source).
     *
     * @param  array<string, array<string, int|float>>  $byTags
     * @return array<string, array<string, int|float>>
     */
    public function bySource(array $byTags): array
    {
        $sources = [];
        foreach ($byTags as $key => $values) {
            $source = strtok($key, '|');
            foreach ($values as $name => $value) {
                $sources[$source][$name] = ($sources[$source][$name] ?? 0) + $value;
            }
        }
        uasort($sources, fn (array $a, array $b) => $b['visits'] <=> $a['visits']);

        return $sources;
    }

    private function select(): string
    {
        return self::TAGS[0].' as s, '.self::TAGS[1].' as m, '.self::TAGS[2].' as c';
    }
}
