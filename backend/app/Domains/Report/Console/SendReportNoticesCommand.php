<?php

namespace App\Domains\Report\Console;

use App\Domains\Report\ReportNotices;
use Illuminate\Console\Command;

final class SendReportNoticesCommand extends Command
{
    protected $signature = 'reports:send-notices';

    protected $description = 'Sends the bundled notices about questions and tests whose window is over (ADR 0091)';

    public function handle(ReportNotices $notices): int
    {
        $notices->release();

        return self::SUCCESS;
    }
}
