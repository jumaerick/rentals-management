<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\VideoAnalyticsReport;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class VideoAnalyticsReportCommand extends Command
{
    protected $signature = 'video-analytics:report
                            {account : Account id}
                            {--from= : Start date (Y-m-d)}
                            {--to= : End date (Y-m-d)}
                            {--sessions : Also list the raw sessions}';

    protected $description = 'Print video engagement metrics for an account';

    public function handle(): int
    {
        $account = Account::findOrFail($this->argument('account'));
        $report = new VideoAnalyticsReport(
            $account,
            $this->option('from') ? Carbon::parse($this->option('from')) : null,
            $this->option('to') ? Carbon::parse($this->option('to')) : null,
        );

        $s = $report->summary();
        $fmt = fn (int $sec) => sprintf('%d:%02d', intdiv($sec, 60), $sec % 60);

        $this->info("Account #{$account->id}: {$account->name}");
        $this->table(['Metric', 'Value'], [
            ['Plays (sessions)', $s['plays']],
            ['Unique viewers (device/day)', $s['unique_viewers']],
            ['Total watch time', $fmt($s['total_seconds_watched'])],
            ['Avg watch time per play', $fmt($s['avg_seconds_watched'])],
            ['Completed plays', $s['completed_plays']],
            ['Completion rate', $s['completion_rate'].'%'],
            ['Avg drop-off (non-completed)', $fmt($s['avg_drop_off_seconds'])],
            ['Video duration', $fmt($s['duration'])],
        ]);

        $retention = $report->retention();
        if ($retention) {
            $this->line('Retention (% of plays that watched each segment):');
            foreach ($retention as $r) {
                $bar = str_repeat('█', (int) round($r['percent'] / 2.5));
                $this->line(sprintf('  %6s-%-6s %-40s %5.1f%%', $fmt($r['start']), $fmt($r['end']), $bar, $r['percent']));
            }
        }

        $f = $report->feedback();
        $this->newLine();
        $this->info("Feedback ({$f['responses']} responses)");
        if ($f['responses'] > 0) {
            $this->table(['Metric', 'Value'], [
                ['Helpful', "{$f['helpful']} ({$f['helpful_rate']}%)"],
                ['Not helpful', $f['not_helpful']],
                ['Gave a star rating', "{$f['ratings']} of {$f['responses']}"],
                ['Average rating', $f['ratings'] ? $f['avg_rating'].' / 5' : '-'],
            ]);
            foreach (array_reverse($f['rating_distribution'], true) as $stars => $count) {
                $pct = $f['ratings'] ? $count / $f['ratings'] * 100 : 0;
                $this->line(sprintf('  %d★ %-40s %d', $stars, str_repeat('█', (int) round($pct / 2.5)), $count));
            }
            if ($f['latest_comments']) {
                $this->line('Latest "what could we improve" answers:');
                foreach ($f['latest_comments'] as $c) {
                    $this->line(sprintf('  [%s] %s %s  %s', $c['date'], $c['rating'] ? $c['rating'].'★' : 'no stars', $c['helpful'] ? 'helpful' : 'not helpful', $c['comment']));
                }
            }
        }

        if ($this->option('sessions')) {
            $this->table(
                ['session', 'device', 'date', 'watched', 'max pos', 'left at', 'segments', 'done'],
                $account->videoAnalytics()->latest()->limit(50)->get()->map(fn ($a) => [
                    substr($a->session_id, 0, 8),
                    substr($a->device_id, 0, 8),
                    $a->view_date->toDateString(),
                    $fmt($a->seconds_watched),
                    $fmt($a->max_position),
                    $fmt($a->last_position),
                    count($a->watched_buckets ?? []),
                    $a->completed ? 'yes' : 'no',
                ])
            );
        }

        return self::SUCCESS;
    }
}
