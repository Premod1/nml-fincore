<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Enums\RecognitionLineStatus;
use Nml\FinCore\Enums\RecognitionMethod;
use Nml\FinCore\Enums\RecognitionScheduleStatus;
use Nml\FinCore\Enums\RecognitionType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\JournalEntry;
use Nml\FinCore\Models\RecognitionSchedule;
use Nml\FinCore\Models\RecognitionScheduleLine;

class RevenueRecognitionEngine
{
    /**
     * Create a new Revenue Recognition (IFRS 15 / ASC 606) or Prepaid Expense Amortization schedule
     * and pre-generate its schedule lines.
     *
     * @throws AccountingException
     */
    public function createSchedule(array $data): RecognitionSchedule
    {
        $type = $this->resolveType($data['type'] ?? null);
        $method = $this->resolveMethod($data['method'] ?? RecognitionMethod::STRAIGHT_LINE->value);

        $totalAmount = round((float) ($data['total_amount'] ?? 0), 2);
        if ($totalAmount <= 0) {
            throw new AccountingException('Recognition schedule total_amount must be greater than zero.');
        }

        $deferredAccountId = (int) ($data['deferred_account_id'] ?? 0);
        $pnlAccountId = (int) ($data['pnl_account_id'] ?? 0);

        if (!$deferredAccountId || !Account::find($deferredAccountId)) {
            throw new AccountingException('A valid deferred_account_id (Deferred Revenue or Prepaid Expense) is required.');
        }

        if (!$pnlAccountId || !Account::find($pnlAccountId)) {
            throw new AccountingException('A valid pnl_account_id (Revenue or Expense) is required.');
        }

        if ($deferredAccountId === $pnlAccountId) {
            throw new AccountingException('deferred_account_id and pnl_account_id must be distinct accounts.');
        }

        if (empty($data['start_date']) || empty($data['end_date'])) {
            throw new AccountingException('Both start_date and end_date are required for a recognition schedule.');
        }

        $startDate = Carbon::parse($data['start_date'])->startOfDay();
        $endDate = Carbon::parse($data['end_date'])->startOfDay();

        if ($endDate->lt($startDate)) {
            throw new AccountingException('Schedule end_date cannot be earlier than start_date.');
        }

        $currency = $data['currency'] ?? config('accounting.currency', 'LKR');
        $exchangeRate = isset($data['exchange_rate']) ? (float) $data['exchange_rate'] : 1.0;

        if ($exchangeRate <= 0) {
            throw new AccountingException('Exchange rate must be greater than zero.');
        }

        return DB::transaction(function () use (
            $data,
            $type,
            $method,
            $totalAmount,
            $deferredAccountId,
            $pnlAccountId,
            $startDate,
            $endDate,
            $currency,
            $exchangeRate
        ) {
            $code = $data['code'] ?? $this->generateScheduleCode($type);

            $schedule = RecognitionSchedule::create([
                'code'                => $code,
                'name'                => $data['name'] ?? ($type === RecognitionType::DEFERRED_REVENUE ? 'Revenue Recognition Schedule' : 'Expense Amortization Schedule'),
                'type'                => $type->value,
                'method'              => $method->value,
                'status'              => RecognitionScheduleStatus::ACTIVE->value,
                'deferred_account_id' => $deferredAccountId,
                'pnl_account_id'      => $pnlAccountId,
                'total_amount'        => $totalAmount,
                'recognized_amount'   => 0.00,
                'remaining_amount'    => $totalAmount,
                'currency'            => $currency,
                'exchange_rate'       => $exchangeRate,
                'start_date'          => $startDate->toDateString(),
                'end_date'            => $endDate->toDateString(),
                'watermark_date'      => null,
                'sbu_code'            => $data['sbu_code'] ?? null,
                'sourceable_type'     => $data['sourceable_type'] ?? null,
                'sourceable_id'       => $data['sourceable_id'] ?? null,
                'partnerable_type'    => $data['partnerable_type'] ?? null,
                'partnerable_id'      => $data['partnerable_id'] ?? null,
                'metadata'            => $data['metadata'] ?? null,
                'created_by'          => $data['created_by'] ?? null,
            ]);

            $linesPayload = $this->buildScheduleLines(
                $method,
                $totalAmount,
                $startDate,
                $endDate,
                $data['milestones'] ?? [],
                1
            );

            foreach ($linesPayload as $lineData) {
                $schedule->lines()->create($lineData);
            }

            return $schedule->load('lines');
        });
    }

    /**
     * Process and post all due recognition schedule lines as of a given date.
     *
     * @return array{
     *   as_of_date: string,
     *   processed_count: int,
     *   total_recognized: float,
     *   entries: array<int, JournalEntry>,
     *   schedules_completed: array<int, int>
     * }
     */
    public function processDueRecognitions(
        ?string $asOfDate = null,
        ?int $userId = null,
        ?int $scheduleId = null
    ): array {
        $referenceDate = $asOfDate ? Carbon::parse($asOfDate)->toDateString() : now()->toDateString();

        $query = RecognitionSchedule::with(['lines'])
            ->where('status', RecognitionScheduleStatus::ACTIVE->value);

        if ($scheduleId !== null) {
            $query->where('id', $scheduleId);
        }

        $schedules = $query->get();

        $entries = [];
        $totalRecognized = 0.0;
        $schedulesCompleted = [];

        foreach ($schedules as $schedule) {
            $dueLines = $schedule->lines
                ->where('status', RecognitionLineStatus::PENDING)
                ->filter(function (RecognitionScheduleLine $line) use ($schedule, $referenceDate) {
                    if ($schedule->method === RecognitionMethod::MILESTONE) {
                        return $line->is_milestone_completed
                            && $line->scheduled_date->toDateString() <= $referenceDate;
                    }

                    // Watermark guard: never re-process a period already at or before watermark
                    if ($schedule->watermark_date && $line->period_end->lte($schedule->watermark_date)) {
                        return false;
                    }

                    return $line->scheduled_date->toDateString() <= $referenceDate;
                })
                ->sortBy('sequence');

            foreach ($dueLines as $line) {
                $entry = $this->postScheduleLine($schedule, $line, $userId);
                $entries[] = $entry;
                $totalRecognized = round($totalRecognized + $line->amount, 2);
            }

            $schedule->refresh();
            if ($schedule->status === RecognitionScheduleStatus::COMPLETED) {
                $schedulesCompleted[] = $schedule->id;
            }
        }

        return [
            'as_of_date'          => $referenceDate,
            'processed_count'     => count($entries),
            'total_recognized'    => $totalRecognized,
            'entries'             => $entries,
            'schedules_completed' => $schedulesCompleted,
        ];
    }

    /**
     * Mark a milestone schedule line as completed, optionally posting its recognition entry immediately.
     *
     * @throws AccountingException
     */
    public function completeMilestone(
        RecognitionScheduleLine|int $line,
        ?string $completionDate = null,
        bool $autoPost = true,
        ?int $userId = null
    ): RecognitionScheduleLine {
        $lineModel = $line instanceof RecognitionScheduleLine
            ? $line->load('schedule')
            : RecognitionScheduleLine::with('schedule')->findOrFail($line);

        $schedule = $lineModel->schedule;

        if ($schedule->method !== RecognitionMethod::MILESTONE) {
            throw new AccountingException('Only milestone-based recognition schedules support milestone completion.');
        }

        if ($schedule->status !== RecognitionScheduleStatus::ACTIVE) {
            throw new AccountingException("Cannot complete a milestone on a schedule with status '{$schedule->status->value}'.");
        }

        if ($lineModel->status !== RecognitionLineStatus::PENDING) {
            throw new AccountingException("Milestone line #{$lineModel->id} is not pending (current status: '{$lineModel->status->value}').");
        }

        return DB::transaction(function () use ($lineModel, $schedule, $completionDate, $autoPost, $userId) {
            $updates = ['is_milestone_completed' => true];
            if ($completionDate !== null) {
                $dateStr = Carbon::parse($completionDate)->toDateString();
                $updates['scheduled_date'] = $dateStr;
                $updates['period_end'] = $dateStr;
            }

            $lineModel->update($updates);
            $lineModel->refresh();

            if ($autoPost) {
                $this->postScheduleLine($schedule, $lineModel, $userId);
                $lineModel->refresh();
            }

            return $lineModel;
        });
    }

    /**
     * Prospectively modify an active/paused contract schedule (ASC 606 / IFRS 15 contract modification).
     * Already-posted lines and watermark are preserved; future pending lines are recalculated for the
     * remaining unrecognized balance.
     *
     * @throws AccountingException
     */
    public function modifySchedule(
        RecognitionSchedule|int $schedule,
        array $changes,
        ?string $effectiveDate = null
    ): RecognitionSchedule {
        $scheduleModel = $schedule instanceof RecognitionSchedule
            ? RecognitionSchedule::with('lines')->findOrFail($schedule->id)
            : RecognitionSchedule::with('lines')->findOrFail($schedule);

        if (in_array($scheduleModel->status, [RecognitionScheduleStatus::COMPLETED, RecognitionScheduleStatus::TERMINATED], true)) {
            throw new AccountingException("Cannot modify a recognition schedule with status '{$scheduleModel->status->value}'.");
        }

        $tolerance = (float) config('accounting.rounding_tolerance', 0.005);

        $newTotal = isset($changes['total_amount'])
            ? round((float) $changes['total_amount'], 2)
            : $scheduleModel->total_amount;

        if ($newTotal <= 0) {
            throw new AccountingException('Modified total_amount must be greater than zero.');
        }

        if ($newTotal + $tolerance < $scheduleModel->recognized_amount) {
            throw new AccountingException(
                "Modified total_amount ({$newTotal}) cannot be less than the already recognized amount ({$scheduleModel->recognized_amount})."
            );
        }

        $newEndDate = isset($changes['end_date'])
            ? Carbon::parse($changes['end_date'])->startOfDay()
            : $scheduleModel->end_date->copy()->startOfDay();

        $remainingAmount = round($newTotal - $scheduleModel->recognized_amount, 2);

        return DB::transaction(function () use (
            $scheduleModel,
            $changes,
            $effectiveDate,
            $newTotal,
            $newEndDate,
            $remainingAmount,
            $tolerance
        ) {
            // Cancel existing unposted pending lines while keeping full audit history
            $scheduleModel->pendingLines()->update([
                'status' => RecognitionLineStatus::CANCELLED->value,
                'notes'  => 'Superseded by contract modification',
            ]);

            $maxSequence = (int) $scheduleModel->lines()->max('sequence');

            $metadata = $scheduleModel->metadata ?? [];
            $metadata['modifications'] = $metadata['modifications'] ?? [];
            $metadata['modifications'][] = [
                'modified_at'          => now()->toIso8601String(),
                'effective_date'       => $effectiveDate,
                'previous_total'       => $scheduleModel->total_amount,
                'new_total'            => $newTotal,
                'previous_end_date'    => $scheduleModel->end_date->toDateString(),
                'new_end_date'         => $newEndDate->toDateString(),
                'reason'               => $changes['reason'] ?? 'Contract modification',
            ];

            if ($remainingAmount <= $tolerance) {
                $scheduleModel->update([
                    'total_amount'     => $newTotal,
                    'remaining_amount' => 0.00,
                    'end_date'         => $newEndDate->toDateString(),
                    'status'           => RecognitionScheduleStatus::COMPLETED->value,
                    'metadata'         => $metadata,
                ]);

                return $scheduleModel->fresh(['lines']);
            }

            // Determine start date for the remaining unrecognized balance
            if ($effectiveDate !== null) {
                $remainingStart = Carbon::parse($effectiveDate)->startOfDay();
            } elseif ($scheduleModel->watermark_date !== null) {
                $remainingStart = $scheduleModel->watermark_date->copy()->addDay()->startOfDay();
            } else {
                $remainingStart = $scheduleModel->start_date->copy()->startOfDay();
            }

            if ($newEndDate->lt($remainingStart)) {
                throw new AccountingException(
                    "Modified end_date ({$newEndDate->toDateString()}) cannot be earlier than the remaining recognition start date ({$remainingStart->toDateString()})."
                );
            }

            $method = isset($changes['method'])
                ? $this->resolveMethod($changes['method'])
                : $scheduleModel->method;

            $newLines = $this->buildScheduleLines(
                $method,
                $remainingAmount,
                $remainingStart,
                $newEndDate,
                $changes['milestones'] ?? [],
                $maxSequence + 1
            );

            foreach ($newLines as $lineData) {
                $scheduleModel->lines()->create($lineData);
            }

            $scheduleModel->update([
                'method'           => $method->value,
                'total_amount'     => $newTotal,
                'remaining_amount' => $remainingAmount,
                'end_date'         => $newEndDate->toDateString(),
                'metadata'         => $metadata,
            ]);

            return $scheduleModel->fresh(['lines']);
        });
    }

    /**
     * Handle early contract termination / cancellation.
     *
     * - Cancels all future pending schedule lines.
     * - Optionally accelerates remaining unrecognized balance into P&L (`$accelerateRemaining = true`),
     *   OR posts a refund/reversal settlement entry against `$refundAccountId`.
     *
     * @return array{
     *   schedule: RecognitionSchedule,
     *   cancelled_lines_count: int,
     *   remaining_amount_handled: float,
     *   settlement_entry: JournalEntry|null
     * }
     * @throws AccountingException
     */
    public function terminateSchedule(
        RecognitionSchedule|int $schedule,
        string $terminationDate,
        string $reason,
        bool $accelerateRemaining = false,
        ?int $refundAccountId = null,
        ?int $userId = null
    ): array {
        $scheduleModel = $schedule instanceof RecognitionSchedule
            ? RecognitionSchedule::with('lines')->findOrFail($schedule->id)
            : RecognitionSchedule::with('lines')->findOrFail($schedule);

        if ($scheduleModel->status === RecognitionScheduleStatus::TERMINATED) {
            throw new AccountingException("Recognition schedule #{$scheduleModel->id} is already terminated.");
        }

        if ($scheduleModel->status === RecognitionScheduleStatus::COMPLETED) {
            throw new AccountingException("Cannot terminate an already completed recognition schedule #{$scheduleModel->id}.");
        }

        if ($accelerateRemaining && $refundAccountId !== null) {
            throw new AccountingException('Cannot both accelerate remaining balance to P&L and refund to a settlement account simultaneously.');
        }

        if ($refundAccountId !== null && !Account::find($refundAccountId)) {
            throw new AccountingException("Invalid refundAccountId ({$refundAccountId}).");
        }

        $termDate = Carbon::parse($terminationDate)->toDateString();
        $tolerance = (float) config('accounting.rounding_tolerance', 0.005);

        return DB::transaction(function () use (
            $scheduleModel,
            $termDate,
            $reason,
            $accelerateRemaining,
            $refundAccountId,
            $userId,
            $tolerance
        ) {
            $cancelledCount = $scheduleModel->pendingLines()->update([
                'status' => RecognitionLineStatus::CANCELLED->value,
                'notes'  => "Cancelled on early termination ({$termDate}): {$reason}",
            ]);

            $remaining = round((float) $scheduleModel->remaining_amount, 2);
            $settlementEntry = null;
            $handledAmount = 0.0;

            if ($remaining > $tolerance) {
                if ($accelerateRemaining) {
                    $settlementEntry = $this->createAndPostJournalEntry(
                        $scheduleModel,
                        $termDate,
                        $remaining,
                        $scheduleModel->deferred_account_id,
                        $scheduleModel->pnl_account_id,
                        "{$scheduleModel->code}-TERM",
                        "Accelerated recognition on early termination of '{$scheduleModel->name}': {$reason}",
                        $userId
                    );

                    $scheduleModel->recognized_amount = round($scheduleModel->recognized_amount + $remaining, 2);
                    $scheduleModel->remaining_amount = 0.00;
                    $scheduleModel->watermark_date = $termDate;
                    $handledAmount = $remaining;
                } elseif ($refundAccountId !== null) {
                    // Refund/reverse remaining deferred balance against Bank/Cash/AR/AP
                    $settlementEntry = $this->createAndPostJournalEntry(
                        $scheduleModel,
                        $termDate,
                        $remaining,
                        $scheduleModel->deferred_account_id,
                        $refundAccountId,
                        "{$scheduleModel->code}-REFUND",
                        "Deferred balance refund/settlement on early termination of '{$scheduleModel->name}': {$reason}",
                        $userId
                    );

                    $scheduleModel->remaining_amount = 0.00;
                    $handledAmount = $remaining;
                }
            }

            $scheduleModel->status = RecognitionScheduleStatus::TERMINATED;
            $scheduleModel->terminated_at = $termDate;
            $scheduleModel->termination_reason = $reason;
            $scheduleModel->save();

            return [
                'schedule'                 => $scheduleModel->fresh(['lines']),
                'cancelled_lines_count'    => $cancelledCount,
                'remaining_amount_handled' => $handledAmount,
                'settlement_entry'         => $settlementEntry,
            ];
        });
    }

    /**
     * Generate a monthly recognition/amortization waterfall report (Posted vs Pending)
     * across active and completed schedules for CFO / ERP dashboards.
     *
     * @return array{
     *   start_date: string,
     *   end_date: string,
     *   type: string|null,
     *   sbu_code: string|null,
     *   total_posted: float,
     *   total_pending: float,
     *   total_scheduled: float,
     *   months: array<string, array{month: string, posted: float, pending: float, total: float}>
     * }
     */
    public function getRecognitionWaterfall(
        string $startDate,
        string $endDate,
        ?string $type = null,
        ?string $sbuCode = null
    ): array {
        $start = Carbon::parse($startDate)->toDateString();
        $end = Carbon::parse($endDate)->toDateString();

        $query = RecognitionScheduleLine::with('schedule')
            ->whereIn('status', [
                RecognitionLineStatus::POSTED->value,
                RecognitionLineStatus::PENDING->value,
            ])
            ->whereDate('scheduled_date', '>=', $start)
            ->whereDate('scheduled_date', '<=', $end)
            ->whereHas('schedule', function ($q) use ($type, $sbuCode) {
                if ($type !== null) {
                    $q->where('type', $type);
                }
                if ($sbuCode !== null) {
                    $q->where('sbu_code', $sbuCode);
                }
            })
            ->orderBy('scheduled_date');

        $lines = $query->get();

        $months = [];
        $totalPosted = 0.0;
        $totalPending = 0.0;

        foreach ($lines as $line) {
            $monthKey = $line->scheduled_date->format('Y-m');
            if (!isset($months[$monthKey])) {
                $months[$monthKey] = [
                    'month'   => $monthKey,
                    'posted'  => 0.0,
                    'pending' => 0.0,
                    'total'   => 0.0,
                ];
            }

            $amt = round((float) $line->amount, 2);
            if ($line->status === RecognitionLineStatus::POSTED) {
                $months[$monthKey]['posted'] = round($months[$monthKey]['posted'] + $amt, 2);
                $totalPosted = round($totalPosted + $amt, 2);
            } else {
                $months[$monthKey]['pending'] = round($months[$monthKey]['pending'] + $amt, 2);
                $totalPending = round($totalPending + $amt, 2);
            }

            $months[$monthKey]['total'] = round($months[$monthKey]['posted'] + $months[$monthKey]['pending'], 2);
        }

        ksort($months);

        return [
            'start_date'      => $start,
            'end_date'        => $end,
            'type'            => $type,
            'sbu_code'        => $sbuCode,
            'total_posted'    => $totalPosted,
            'total_pending'   => $totalPending,
            'total_scheduled' => round($totalPosted + $totalPending, 2),
            'months'          => $months,
        ];
    }

    /**
     * Post a single schedule line to the General Ledger atomically and update schedule watermark.
     */
    protected function postScheduleLine(
        RecognitionSchedule $schedule,
        RecognitionScheduleLine $line,
        ?int $userId = null
    ): JournalEntry {
        return DB::transaction(function () use ($schedule, $line, $userId) {
            $freshLine = RecognitionScheduleLine::lockForUpdate()->findOrFail($line->id);
            if ($freshLine->status !== RecognitionLineStatus::PENDING) {
                throw new AccountingException("Schedule line #{$freshLine->id} has already been processed.");
            }

            $postingDate = $freshLine->scheduled_date->toDateString();
            $label = $freshLine->milestone_name
                ? "Milestone '{$freshLine->milestone_name}'"
                : "Period {$freshLine->period_start->toDateString()} to {$freshLine->period_end->toDateString()}";

            $actionLabel = $schedule->isDeferredRevenue() ? 'Revenue Recognition' : 'Expense Amortization';
            $reference = "{$schedule->code}-{$freshLine->sequence}";
            $description = "{$actionLabel}: {$schedule->name} ({$label})";

            $entry = $this->createAndPostJournalEntry(
                $schedule,
                $postingDate,
                (float) $freshLine->amount,
                $schedule->deferred_account_id,
                $schedule->pnl_account_id,
                $reference,
                $description,
                $userId
            );

            $freshLine->update([
                'status'           => RecognitionLineStatus::POSTED->value,
                'journal_entry_id' => $entry->id,
                'posted_at'        => now(),
            ]);

            $schedule->refresh();
            $newRecognized = round($schedule->recognized_amount + $freshLine->amount, 2);
            $newRemaining = max(0.0, round($schedule->total_amount - $newRecognized, 2));

            $newWatermark = $schedule->watermark_date;
            if ($newWatermark === null || $freshLine->period_end->gt($newWatermark)) {
                $newWatermark = $freshLine->period_end;
            }

            $tolerance = (float) config('accounting.rounding_tolerance', 0.005);
            $hasPending = $schedule->pendingLines()->exists();
            $newStatus = (!$hasPending || $newRemaining <= $tolerance)
                ? RecognitionScheduleStatus::COMPLETED->value
                : $schedule->status->value;

            $schedule->update([
                'recognized_amount' => $newRecognized,
                'remaining_amount'  => $newRemaining,
                'watermark_date'    => $newWatermark->toDateString(),
                'status'            => $newStatus,
            ]);

            return $entry;
        });
    }

    /**
     * Create and post a balanced double-entry JournalEntry through LedgerEngine.
     *
     * - Deferred Revenue: Debit deferred_account_id, Credit counterAccountId (Revenue or Refund)
     * - Prepaid Expense:  Debit counterAccountId (Expense or Refund), Credit deferred_account_id
     */
    protected function createAndPostJournalEntry(
        RecognitionSchedule $schedule,
        string $date,
        float $amount,
        int $deferredAccountId,
        int $counterAccountId,
        string $reference,
        string $description,
        ?int $userId = null
    ): JournalEntry {
        $ledgerEngine = app(LedgerEngine::class);
        $baseCurrency = config('accounting.currency', 'LKR');
        $isForeignCurrency = $schedule->currency !== $baseCurrency || abs($schedule->exchange_rate - 1.0) > 0.000001;

        if ($schedule->isDeferredRevenue()) {
            $debitAccountId = $deferredAccountId;
            $creditAccountId = $counterAccountId;
        } else {
            $debitAccountId = $counterAccountId;
            $creditAccountId = $deferredAccountId;
        }

        $debitLine = [
            'account_id'  => $debitAccountId,
            'type'        => 'debit',
            'description' => $description,
        ];
        $creditLine = [
            'account_id'  => $creditAccountId,
            'type'        => 'credit',
            'description' => $description,
        ];

        if ($isForeignCurrency) {
            $debitLine['fc_amount'] = $amount;
            $creditLine['fc_amount'] = $amount;
        } else {
            $debitLine['amount'] = $amount;
            $creditLine['amount'] = $amount;
        }

        if ($schedule->partnerable_type && $schedule->partnerable_id) {
            $debitLine['partnerable_type'] = $schedule->partnerable_type;
            $debitLine['partnerable_id'] = $schedule->partnerable_id;
            $creditLine['partnerable_type'] = $schedule->partnerable_type;
            $creditLine['partnerable_id'] = $schedule->partnerable_id;
        }

        $entryData = [
            'date'             => $date,
            'reference'        => $reference,
            'type'             => JvType::ADJUSTMENT->value,
            'description'      => $description,
            'sbu_code'         => $schedule->sbu_code,
            'currency'         => $schedule->currency,
            'exchange_rate'    => $schedule->exchange_rate,
            'journalable_type' => RecognitionSchedule::class,
            'journalable_id'   => $schedule->id,
            'created_by'       => $userId ?? $schedule->created_by,
            'lines'            => [$debitLine, $creditLine],
        ];

        $entry = $ledgerEngine->createJournalEntry($entryData);
        $entry->post();

        return $entry->fresh(['lines']);
    }

    /**
     * Build schedule line arrays for straight-line, daily pro-rata, or milestone methods.
     *
     * @return array<int, array<string, mixed>>
     * @throws AccountingException
     */
    protected function buildScheduleLines(
        RecognitionMethod $method,
        float $amount,
        Carbon $startDate,
        Carbon $endDate,
        array $milestones,
        int $startingSequence
    ): array {
        if ($method === RecognitionMethod::MILESTONE) {
            return $this->buildMilestoneLines($amount, $startDate, $milestones, $startingSequence);
        }

        $slices = $this->sliceIntoMonthlyPeriods($startDate, $endDate);
        $count = count($slices);
        $lines = [];

        if ($method === RecognitionMethod::STRAIGHT_LINE) {
            $baseAmount = round($amount / $count, 2);
            $allocated = 0.0;

            foreach ($slices as $index => $slice) {
                $isLast = ($index === $count - 1);
                $lineAmount = $isLast ? round($amount - $allocated, 2) : $baseAmount;
                $allocated = round($allocated + $lineAmount, 2);

                $lines[] = [
                    'sequence'               => $startingSequence + $index,
                    'period_start'           => $slice['start']->toDateString(),
                    'period_end'             => $slice['end']->toDateString(),
                    'scheduled_date'         => $slice['end']->toDateString(),
                    'days_count'             => $slice['days'],
                    'milestone_name'         => null,
                    'milestone_percentage'   => null,
                    'is_milestone_completed' => false,
                    'amount'                 => $lineAmount,
                    'status'                 => RecognitionLineStatus::PENDING->value,
                ];
            }

            return $lines;
        }

        // Daily Pro-Rata
        $totalDays = array_sum(array_column($slices, 'days'));
        $allocated = 0.0;

        foreach ($slices as $index => $slice) {
            $isLast = ($index === $count - 1);
            $lineAmount = $isLast
                ? round($amount - $allocated, 2)
                : round($amount * ($slice['days'] / $totalDays), 2);
            $allocated = round($allocated + $lineAmount, 2);

            $lines[] = [
                'sequence'               => $startingSequence + $index,
                'period_start'           => $slice['start']->toDateString(),
                'period_end'             => $slice['end']->toDateString(),
                'scheduled_date'         => $slice['end']->toDateString(),
                'days_count'             => $slice['days'],
                'milestone_name'         => null,
                'milestone_percentage'   => null,
                'is_milestone_completed' => false,
                'amount'                 => $lineAmount,
                'status'                 => RecognitionLineStatus::PENDING->value,
            ];
        }

        return $lines;
    }

    /**
     * Build lines for milestone-based recognition schedules.
     *
     * @return array<int, array<string, mixed>>
     * @throws AccountingException
     */
    protected function buildMilestoneLines(
        float $amount,
        Carbon $startDate,
        array $milestones,
        int $startingSequence
    ): array {
        if (empty($milestones)) {
            throw new AccountingException('Milestone recognition method requires a non-empty milestones array.');
        }

        $tolerance = (float) config('accounting.rounding_tolerance', 0.005);
        $count = count($milestones);
        $lines = [];
        $allocated = 0.0;
        $usesPercentage = isset($milestones[0]['percentage']);

        if ($usesPercentage) {
            $pctSum = 0.0;
            foreach ($milestones as $m) {
                $pctSum += (float) ($m['percentage'] ?? 0);
            }
            if (abs($pctSum - 100.0) > 0.01) {
                throw new AccountingException("Milestone percentages must sum to 100% (got {$pctSum}%).");
            }
        }

        foreach ($milestones as $index => $m) {
            if (empty($m['name']) || empty($m['scheduled_date'])) {
                throw new AccountingException('Each milestone must include a name and scheduled_date.');
            }

            $isLast = ($index === $count - 1);
            $percentage = isset($m['percentage']) ? (float) $m['percentage'] : null;

            if ($usesPercentage) {
                $lineAmount = $isLast
                    ? round($amount - $allocated, 2)
                    : round($amount * ($percentage / 100.0), 2);
            } else {
                $lineAmount = round((float) ($m['amount'] ?? 0), 2);
                if ($lineAmount <= 0) {
                    throw new AccountingException("Milestone '{$m['name']}' must have a positive amount.");
                }
                $percentage = round(($lineAmount / $amount) * 100.0, 4);
            }

            $allocated = round($allocated + $lineAmount, 2);
            $schedDate = Carbon::parse($m['scheduled_date'])->toDateString();

            $lines[] = [
                'sequence'               => $startingSequence + $index,
                'period_start'           => $startDate->toDateString(),
                'period_end'             => $schedDate,
                'scheduled_date'         => $schedDate,
                'days_count'             => 0,
                'milestone_name'         => $m['name'],
                'milestone_percentage'   => $percentage,
                'is_milestone_completed' => (bool) ($m['is_completed'] ?? false),
                'amount'                 => $lineAmount,
                'status'                 => RecognitionLineStatus::PENDING->value,
            ];
        }

        if (abs($allocated - $amount) > $tolerance) {
            throw new AccountingException(
                "Total milestone amounts ({$allocated}) must equal the schedule amount ({$amount})."
            );
        }

        return $lines;
    }

    /**
     * Split a date range into inclusive calendar-month slices.
     *
     * @return array<int, array{start: Carbon, end: Carbon, days: int}>
     */
    protected function sliceIntoMonthlyPeriods(Carbon $startDate, Carbon $endDate): array
    {
        $slices = [];
        $cursor = $startDate->copy()->startOfDay();

        while ($cursor->lte($endDate)) {
            $monthEnd = $cursor->copy()->endOfMonth()->startOfDay();
            $sliceEnd = $monthEnd->lt($endDate) ? $monthEnd : $endDate->copy()->startOfDay();

            $days = (int) $cursor->diffInDays($sliceEnd) + 1;

            $slices[] = [
                'start' => $cursor->copy(),
                'end'   => $sliceEnd->copy(),
                'days'  => $days,
            ];

            $cursor = $sliceEnd->copy()->addDay()->startOfDay();
        }

        return $slices;
    }

    protected function resolveType(?string $value): RecognitionType
    {
        $enum = $value ? RecognitionType::tryFrom($value) : null;
        if (!$enum) {
            throw new AccountingException("Invalid recognition type '{$value}'. Expected 'deferred_revenue' or 'prepaid_expense'.");
        }

        return $enum;
    }

    protected function resolveMethod(?string $value): RecognitionMethod
    {
        $enum = $value ? RecognitionMethod::tryFrom($value) : null;
        if (!$enum) {
            throw new AccountingException("Invalid recognition method '{$value}'. Expected 'straight_line', 'daily_pro_rata', or 'milestone'.");
        }

        return $enum;
    }

    protected function generateScheduleCode(RecognitionType $type): string
    {
        $prefix = $type === RecognitionType::DEFERRED_REVENUE ? 'REC-REV' : 'REC-EXP';
        $nextNumber = RecognitionSchedule::count() + 1;

        do {
            $code = sprintf('%s-%04d', $prefix, $nextNumber);
            $exists = RecognitionSchedule::where('code', $code)->exists();
            $nextNumber++;
        } while ($exists);

        return $code;
    }
}
