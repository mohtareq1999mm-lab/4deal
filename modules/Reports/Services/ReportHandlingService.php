<?php

namespace Modules\Reports\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Services\SuspensionService;
use Modules\Audit\Actions\AuditLogger;
use Modules\Reports\Enums\ReportOutcome;
use Modules\Reports\Enums\ReportStatus;
use Modules\Reports\Models\Report;
use Modules\Reports\Repositories\ReportRepository;

/**
 * What the Admin does with reports (Epic 9 D18, D19): read the queue, dismiss a report, or suspend its ad. Only an open
 * report is handled. Every status change is audited in its transaction; the reporter is never notified.
 */
class ReportHandlingService
{
    public function __construct(private ReportRepository $reports, private SuspensionService $suspensions, private AuditLogger $audit) {}

    /**
     * @param  array{status?: string|null, reason_id?: int|null, ad_id?: int|null}  $filters
     * @return LengthAwarePaginator<int, Report>
     */
    public function queue(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = array_filter([
            'status' => $filters['status'] ?? null,
            'report_reason_id' => isset($filters['reason_id']) ? (int) $filters['reason_id'] : null,
            'ad_id' => isset($filters['ad_id']) ? (int) $filters['ad_id'] : null,
        ], fn (mixed $value): bool => $value !== null);

        return $this->reports->paginateForAdmin($query, $perPage);
    }

    /**
     * @throws ApiException 404 unknown report; 409 `ads.invalid_state` when the report is already handled
     */
    public function dismiss(Admin $actor, int $reportId, ?string $note): Report
    {
        DB::transaction(function () use ($actor, $reportId, $note): void {
            $this->handle($actor, $this->lockOpen($reportId), ReportOutcome::Dismissed, $note, $note);
        });

        return $this->show($reportId);
    }

    /**
     * Suspends the report's ad through the Epic 3 suspension (its rules, audit and owner message), then closes every open
     * report of that ad with outcome `ad_suspended`, one audit entry each. All in one transaction: if the ad cannot be
     * suspended, no report changes.
     *
     * @param  'correction'|'final'  $mode
     *
     * @throws ApiException 404 unknown report or ad; 409 `ads.invalid_state` when the report is handled or the ad is not live or paused
     */
    public function suspendAd(Admin $actor, int $reportId, string $reason, string $mode): Report
    {
        DB::transaction(function () use ($actor, $reportId, $reason, $mode): void {
            $adId = $this->lockOpen($reportId)->ad_id;
            $this->suspensions->suspend($actor, $adId, $reason, $mode);

            foreach ($this->reports->openForAdForUpdate($adId) as $report) {
                $this->handle($actor, $report, ReportOutcome::AdSuspended, null, $reason);
            }
        });

        return $this->show($reportId);
    }

    /**
     * @throws ApiException
     */
    private function lockOpen(int $reportId): Report
    {
        $report = $this->reports->findForUpdate($reportId) ?? throw new ApiException(ErrorCode::NotFound);

        // shortcut: no report-specific code in the plan's list (D18), so a handled report reuses `ads.invalid_state`.
        if ($report->status !== ReportStatus::Open) {
            throw new ApiException(ErrorCode::AdsInvalidState);
        }

        return $report;
    }

    /**
     * Marks a locked open report handled and audits the status change with the outcome.
     */
    private function handle(Admin $actor, Report $report, ReportOutcome $outcome, ?string $adminNote, ?string $auditReason): void
    {
        $this->reports->update($report, [
            'status' => ReportStatus::Handled,
            'outcome' => $outcome,
            'handled_by_admin_id' => $actor->id,
            'admin_note' => $adminNote,
            'handled_at' => now(),
        ]);
        $this->audit->log(
            'report.'.$outcome->value,
            $report,
            ['status' => ReportStatus::Open->value],
            ['status' => ReportStatus::Handled->value, 'outcome' => $outcome->value],
            reason: $auditReason,
            actor: $actor,
        );
    }

    /**
     * @throws ApiException
     */
    private function show(int $reportId): Report
    {
        return $this->reports->findForAdmin($reportId) ?? throw new ApiException(ErrorCode::NotFound);
    }
}
