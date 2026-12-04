<?php

namespace App\Console\Commands;

use App\Support\Audit\AuditAnchorStore;
use App\Support\Audit\AuditTrailService;
use App\Support\Audit\AuditVerificationService;
use App\Support\Audit\InactiveAuditAnchorStore;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/**
 * Extends the independent anchor forward. It never moves an anchor backward.
 * A missing file is enrolled only with --enroll, after the database chain verifies.
 */
class AuditAnchorCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'mediguide:audit-anchor {--execute : Write the anchor} {--enroll : Accept the current database chain when the anchor file is missing}';

    /**
     * @var string
     */
    protected $description = 'Extend the independent audit anchor to the current chain head';

    public function handle(AuditTrailService $trail, AuditVerificationService $verification): int
    {
        $store = app(AuditAnchorStore::class);
        $status = $store->status();
        $this->line('Anchor protection: '.$status->state);

        if ($status->state === 'inactive') {
            $this->error('Independent anchor protection is inactive.');

            return self::FAILURE;
        }

        if ($status->state === 'misconfigured') {
            $this->error($status->message);

            return self::FAILURE;
        }

        if (! $this->option('execute')) {
            $this->line('Dry run. No anchor was written.');

            return self::SUCCESS;
        }

        if ($status->state === 'missing') {
            if (! $this->option('enroll')) {
                $this->error('The anchor file is missing. Verification does not accept that as valid history.');
                $this->error('Enrollment requires --execute --enroll after the database chain is known to be the intended baseline.');

                return self::FAILURE;
            }

            $database = $verification->verify(anchorStore: new InactiveAuditAnchorStore);

            if (! $database['passed']) {
                $this->error('The database chain did not verify. No anchor was enrolled.');
                $this->error('Category: '.($database['category'] ?? 'invalid'));

                return self::FAILURE;
            }

            return $this->write($trail, 'enrolled');
        }

        if ($status->state !== 'ready') {
            $this->error($status->message !== '' ? $status->message : 'The independent anchor cannot be extended.');

            return self::FAILURE;
        }

        $current = $verification->verify();

        if ($current['passed']) {
            $this->line('The independent anchor already matches the chain head.');

            return self::SUCCESS;
        }

        if ($current['category'] !== 'anchor' || $current['message'] !== 'The audit chain is ahead of the independent anchor.') {
            $this->error($current['message'] ?? 'The independent anchor was not extended.');
            $this->error('Category: '.($current['category'] ?? 'invalid'));

            return self::FAILURE;
        }

        return $this->write($trail, 'extended');
    }

    private function write(AuditTrailService $trail, string $action): int
    {
        try {
            $result = $trail->anchorCurrentHead();
        } catch (Throwable $exception) {
            $message = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'The independent anchor could not be written.';
            $this->error($message);

            return self::FAILURE;
        }

        if ($result === 'ahead') {
            $this->error('The independent anchor is ahead of the audit chain. It was not moved backward.');

            return self::FAILURE;
        }

        $this->line('Independent anchor '.$action.'.');

        return self::SUCCESS;
    }
}
