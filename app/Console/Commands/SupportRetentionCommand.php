<?php

namespace App\Console\Commands;

use App\Services\SupportChat\SupportRetentionService;
use Illuminate\Console\Command;

/**
 * Previews or purges expired closed support conversations.
 *
 * Dry-run unless --execute is passed. --execute is refused while
 * support_chat.retention_enabled is false.
 */
class SupportRetentionCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'mediguide:support-retention
        {--execute : Delete eligible closed conversations. Refused until retention is enabled.}';

    /**
     * @var string
     */
    protected $description = 'Preview or purge closed support conversations past the retention window';

    public function handle(SupportRetentionService $retention): int
    {
        $execute = (bool) $this->option('execute');
        $count = $retention->eligibleCount();

        $this->line($execute ? 'Mode: EXECUTE' : 'Mode: DRY RUN (nothing deleted)');
        $this->line('Retention days: '.$retention->retentionDays());
        $this->line('Policy enabled: '.($retention->isEnabled() ? 'yes' : 'no'));
        $this->line('Eligible closed conversations: '.$count);
        $this->line('Open conversations are never eligible.');

        if (! $execute) {
            $this->comment('No conversations were deleted.');

            return self::SUCCESS;
        }

        if (! $retention->isEnabled()) {
            $this->error('Retention policy is not approved. Set SUPPORT_CHAT_RETENTION_ENABLED=true before executing.');

            return self::FAILURE;
        }

        $removed = $retention->purge();
        $this->info('Removed '.$removed.' closed support conversation(s).');

        return self::SUCCESS;
    }
}
