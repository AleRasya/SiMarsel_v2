<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Option;
use App\Policies\ContentPolicy;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContentWorkflowService
{
    /**
     * Status Produksi semantics that mark production completion (production_done_at).
     *
     * @var list<string>
     */
    private const PRODUCTION_DONE_SEMANTICS = ['Ready', 'Posted'];

    /**
     * Status Produksi semantic of the first stage; leaving it marks the script as ready.
     */
    private const SCRIPT_STAGE_SEMANTIC = 'Script';

    public function __construct(private readonly ContentPolicy $contentPolicy = new ContentPolicy) {}

    /**
     * Active SiMarsel accounts in Marketing or Creative divisions eligible for PIC Produksi assignment.
     *
     * @return Collection<int, Account>
     */
    public function picCandidates(?int $divisionId = null): Collection
    {
        $query = Account::query()
            ->with('division')
            ->where('is_active', true)
            ->orderBy('fullname')
            ->orderBy('id');

        if ($divisionId !== null) {
            return $query->where('division_id', $divisionId)->get();
        }

        $eligibleDivisionIds = Division::query()
            ->get(['id', 'code_division', 'name'])
            ->filter(fn (Division $division): bool => $this->isEligiblePicDivision($division))
            ->pluck('id')
            ->all();

        if ($eligibleDivisionIds === []) {
            return new Collection;
        }

        return $query->whereIn('division_id', $eligibleDivisionIds)->get();
    }

    public function isEligiblePicDivision(?Division $division): bool
    {
        if ($division === null) {
            return false;
        }

        return CreativeDeskDashboardFilter::isMarketingDivision($division->code_division)
            || CreativeDeskDashboardFilter::isCreativeDivision($division->code_division);
    }

    public function isEligiblePicAccount(?Account $account): bool
    {
        if ($account === null || ! $account->is_active || $account->division_id === null) {
            return false;
        }

        $division = $account->relationLoaded('division') ? $account->division : $account->division()->first();

        return $this->isEligiblePicDivision($division);
    }

    public function show(Content $content): Content
    {
        return $this->loadWorkflowRelations($content);
    }

    public function assignPic(Content $content, int $picDivisionId, int $picAccountId, Account $actor): Content
    {
        return DB::transaction(function () use ($content, $picDivisionId, $picAccountId, $actor): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);
            $this->assertPicChangeAllowed($locked, $picDivisionId, $picAccountId);

            $previousDivisionId = (int) $locked->pic_division_id;
            $previousPicId = (int) $locked->pic_account_id;

            if ($previousDivisionId !== $picDivisionId || $previousPicId !== $picAccountId) {
                $locked->forceFill([
                    'pic_division_id' => $picDivisionId,
                    'pic_account_id' => $picAccountId,
                ])->save();

                if ($previousPicId !== $picAccountId) {
                    $this->recordPicAssignment($locked, $previousPicId, $picAccountId, $actor);
                }

                $this->recordChange($locked, 'pic_division_id', $previousDivisionId ?: null, $picDivisionId, $actor);
                if ($previousPicId !== $picAccountId) {
                    app(NotificationService::class)->send([$picAccountId], 'content.assigned', $this->notificationPayload($locked, 'Konten ditugaskan'), $actor);
                }
            }

            return $this->loadWorkflowRelations($locked->fresh());
        });
    }

    /**
     * PIC Marketing: an active account of the Marketing division.
     */
    public function isEligibleMarketingPicAccount(?Account $account): bool
    {
        return $account !== null
            && $account->is_active
            && CreativeDeskDashboardFilter::isMarketingDivision($account->division?->code_division);
    }

    public function assignMarketingPic(Content $content, int $marketingUserId, Account $actor): Content
    {
        return DB::transaction(function () use ($content, $marketingUserId, $actor): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);

            $previousId = $locked->marketing_user_id === null ? null : (int) $locked->marketing_user_id;

            if ($previousId !== $marketingUserId) {
                $locked->forceFill(['marketing_user_id' => $marketingUserId])->save();

                $this->recordChange($locked, 'marketing_user_id', $previousId, $marketingUserId, $actor);
                app(NotificationService::class)->send([$marketingUserId], 'content.assigned', $this->notificationPayload($locked, 'Konten ditugaskan'), $actor);
            }

            return $this->loadWorkflowRelations($locked->fresh());
        });
    }

    /**
     * One History row per changed value. Null and an empty string are the same value, so a resave adds nothing.
     * Call inside the transaction that saves the change.
     */
    public function recordChange(Content $content, string $field, mixed $from, mixed $to, Account $actor): void
    {
        $from = $from === null || $from === '' ? null : (string) $from;
        $to = $to === null || $to === '' ? null : (string) $to;

        if ($from === $to) {
            return;
        }

        ContentEvent::create([
            'content_id' => $content->id,
            'user_id' => $actor->id,
            'field' => $field,
            'from_value' => $from,
            'to_value' => $to,
            'reason' => null,
            'at' => now(),
        ]);
    }

    /**
     * Log a PIC change in events; the PIC contribution counts assignments from these rows.
     */
    public function recordPicAssignment(Content $content, ?int $fromPicId, ?int $toPicId, Account $actor): void
    {
        ContentEvent::create([
            'content_id' => $content->id,
            'user_id' => $actor->id,
            'field' => 'pic_account_id',
            'from_value' => $fromPicId === null ? null : (string) $fromPicId,
            'to_value' => $toPicId === null ? null : (string) $toPicId,
            'reason' => null,
            'at' => now(),
        ]);
    }

    /**
     * Prevent PIC or PIC division changes while the content is in Posted status.
     */
    public function assertPicChangeAllowed(Content $locked, int $picDivisionId, int $picAccountId): void
    {
        $previousDivisionId = (int) $locked->pic_division_id;
        $previousPicId = (int) $locked->pic_account_id;

        if ($previousDivisionId === $picDivisionId && $previousPicId === $picAccountId) {
            return;
        }

        if ($this->isPostedStatus($locked->production_status)) {
            $field = $previousPicId !== $picAccountId ? 'pic_account_id' : 'pic_division_id';

            throw ValidationException::withMessages([
                $field => ['PIC Produksi dan divisi PIC tidak dapat diubah saat konten berstatus Posted. Ubah status ke Revision terlebih dahulu.'],
            ]);
        }
    }

    public function updateTalent(Content $content, ?string $talentNameOptionId, Account $actor): Content
    {
        return DB::transaction(function () use ($content, $talentNameOptionId, $actor): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);
            $this->assertWorksOn($actor, $locked);

            $this->recordChange($locked, 'talent_name', $locked->talent_name, $talentNameOptionId, $actor);
            $updates = ['talent_name' => $talentNameOptionId];

            // Status Talent only applies while the content has a Talent; older rows may hold one without a Talent.
            if ($talentNameOptionId === null) {
                $this->recordChange($locked, 'talent_status', $locked->talent_status, null, $actor);
                $updates['talent_status'] = null;
            }

            $locked->forceFill($updates)->save();

            return $this->loadWorkflowRelations($locked->fresh());
        });
    }

    public function updateResultLink(Content $content, string $link, Account $actor): Content
    {
        return DB::transaction(function () use ($content, $link, $actor): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);
            $this->assertWorksOn($actor, $locked);

            $previousLink = $locked->link;

            if ($previousLink !== $link) {
                $now = now();

                $locked->forceFill([
                    'link' => $link,
                    'link_at' => $now,
                ])->save();

                ContentEvent::create([
                    'content_id' => $locked->id,
                    'user_id' => $actor->id,
                    'field' => 'link',
                    'from_value' => $previousLink,
                    'to_value' => $link,
                    'reason' => null,
                    'at' => $now,
                ]);
            }

            return $this->loadWorkflowRelations($locked->fresh());
        });
    }

    public function updateDeadline(Content $content, string $uploadDate, ?string $reason, Account $actor, bool $notify = true): Content
    {
        return DB::transaction(function () use ($content, $uploadDate, $reason, $actor, $notify): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);

            $previousUploadDate = $locked->upload_date?->toDateString();

            if ($previousUploadDate === $uploadDate) {
                return $this->loadWorkflowRelations($locked->fresh());
            }

            $storedReason = null;

            if ($previousUploadDate !== null) {
                $trimmedReason = $reason === null ? '' : trim($reason);

                if ($trimmedReason === '') {
                    throw ValidationException::withMessages([
                        'reason' => ['Alasan perubahan deadline wajib diisi.'],
                    ]);
                }

                $storedReason = $trimmedReason;
            }

            $locked->forceFill([
                'upload_date' => $uploadDate,
            ])->save();

            ContentEvent::create([
                'content_id' => $locked->id,
                'user_id' => $actor->id,
                'field' => 'upload_date',
                'from_value' => $previousUploadDate,
                'to_value' => $uploadDate,
                'reason' => $storedReason,
                'at' => now(),
            ]);

            if ($notify) {
                app(NotificationService::class)->send(array_filter([$locked->pic_account_id, $locked->marketing_user_id]), 'content.deadline_changed', $this->notificationPayload($locked, 'Deadline konten berubah', $uploadDate.($storedReason ? ': '.$storedReason : '')), $actor);
            }

            return $this->loadWorkflowRelations($locked->fresh());
        });
    }

    public function updateProductionStatus(Content $content, string $productionStatusOptionId, Account $actor, ?string $publishedDate = null): Content
    {
        return DB::transaction(function () use ($content, $productionStatusOptionId, $actor, $publishedDate): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);

            $previousStatus = $locked->production_status;
            $previousPublishedDate = $locked->published_date?->toDateString();

            $semantic = (string) Option::query()
                ->where('key', 'creative')
                ->whereKey($productionStatusOptionId)
                ->value('semantic');

            $authorization = $this->contentPolicy->changeProductionStatus($actor, $locked);

            if ($authorization->denied()) {
                throw new AuthorizationException($authorization->message());
            }

            $isPosted = $productionStatusOptionId === 'creative:7' || $semantic === 'Posted';

            if ($isPosted && ($publishedDate === null || trim($publishedDate) === '')) {
                throw ValidationException::withMessages([
                    'published_date' => ['Tanggal publikasi wajib diisi saat Status Produksi diubah ke Posted.'],
                ]);
            }

            $statusChanged = $previousStatus !== $productionStatusOptionId;
            $publishedDateChanged = $isPosted && $publishedDate !== null && $previousPublishedDate !== $publishedDate;

            if ($statusChanged || $publishedDateChanged) {
                $now = now();
                $updates = [];

                if ($statusChanged) {
                    $isDoneStage = in_array((string) $semantic, self::PRODUCTION_DONE_SEMANTICS, true)
                        || in_array($productionStatusOptionId, ['creative:6', 'creative:7'], true);

                    // Preserve first completion timestamp across Ready -> Posted; clear when returning to Script..Revision.
                    $updates['production_status'] = $productionStatusOptionId;
                    $this->syncScriptReadyAt($locked, $semantic);
                    $updates['script_ready_at'] = $locked->script_ready_at;
                    $updates['production_done_at'] = $isDoneStage
                        ? ($locked->production_done_at ?? $now)
                        : null;
                }

                if ($publishedDateChanged) {
                    $updates['published_date'] = $publishedDate;
                    $updates['published_by'] = $actor->id;
                }

                $locked->forceFill($updates)->save();

                if ($statusChanged) {
                    ContentEvent::create([
                        'content_id' => $locked->id,
                        'user_id' => $actor->id,
                        'field' => 'production_status',
                        'from_value' => $previousStatus,
                        'to_value' => $productionStatusOptionId,
                        'reason' => null,
                        'at' => $now,
                    ]);

                    $recipientIds = match ($semantic) {
                        'QC' => $this->qcNotificationRecipients($locked),
                        'Revision' => [$locked->pic_account_id, $locked->marketing_user_id],
                        'Ready' => [$locked->marketing_user_id],
                        default => [],
                    };
                    $event = match ($semantic) {
                        'QC' => 'content.qc_requested', 'Revision' => 'content.revision_requested', 'Ready' => 'content.ready_to_post', default => null
                    };
                    if ($event !== null) {
                        [$title, $body] = match ($semantic) {
                            'QC' => ['Konten masuk QC: '.$locked->title, 'PIC: '.($locked->picAccount?->fullname ?? 'Belum ditugaskan')],
                            'Revision' => ['Revisi diminta: '.$locked->title, 'PIC: '.($locked->picAccount?->fullname ?? 'Belum ditugaskan')],
                            'Ready' => ['Siap diposting: '.$locked->title, 'PIC Marketing: '.($locked->marketingUser?->fullname ?? 'Belum ditugaskan')],
                            default => ['', null],
                        };
                        app(NotificationService::class)->send(array_filter($recipientIds), $event, $this->notificationPayload($locked, $title, $body), $actor);
                    }
                }

                if ($publishedDateChanged) {
                    ContentEvent::create([
                        'content_id' => $locked->id,
                        'user_id' => $actor->id,
                        'field' => 'published_date',
                        'from_value' => $previousPublishedDate,
                        'to_value' => $publishedDate,
                        'reason' => null,
                        'at' => $now,
                    ]);
                }
            }

            return $this->loadWorkflowRelations($locked->fresh());
        });
    }

    private function notificationPayload(Content $content, string $title, ?string $body = null): array
    {
        return ['title' => $title, 'body' => $body, 'action_url' => '/creative-desk/create-konten?content='.$content->id,
            'subject' => ['type' => 'content', 'id' => $content->id, 'label' => $content->title, 'platform_name' => $content->platform?->name]];
    }

    /** @return array<int, int> */
    private function qcNotificationRecipients(Content $content): array
    {
        $marketingDivisionId = (int) Account::query()->whereKey($content->marketing_user_id)->value('division_id');

        return array_values(array_unique(array_merge(
            [(int) $content->marketing_user_id],
            app(NotificationService::class)->activeSupervisorIds(array_values(array_unique(array_filter([$marketingDivisionId, (int) $content->pic_division_id])))),
            app(NotificationService::class)->activeReviewManagerIds(array_values(array_unique(array_filter([$marketingDivisionId, (int) $content->pic_division_id])))),
        )));
    }

    public function updateTalentStatus(Content $content, ?string $talentStatusOptionId, Account $actor): Content
    {
        return DB::transaction(function () use ($content, $talentStatusOptionId, $actor): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);
            $this->assertWorksOn($actor, $locked);

            // Checked on the locked row: a Talent cleared meanwhile must not leave a status behind.
            if ($talentStatusOptionId !== null && $locked->talent_name === null) {
                throw ValidationException::withMessages([
                    'talent_status' => ['Status Talent hanya dapat diisi bila konten sudah memiliki Talent.'],
                ]);
            }

            if ($locked->talent_status !== $talentStatusOptionId) {
                $this->recordChange($locked, 'talent_status', $locked->talent_status, $talentStatusOptionId, $actor);
                $locked->forceFill([
                    'talent_status' => $talentStatusOptionId,
                ])->save();
            }

            return $this->loadWorkflowRelations($locked->fresh());
        });
    }

    /**
     * Re-check the assignment on the locked row; the Form Request checked a copy read before the lock.
     */
    public function assertWorksOn(Account $actor, Content $locked): void
    {
        $authorization = $this->contentPolicy->update($actor, $locked);

        if ($authorization->denied()) {
            throw new AuthorizationException($authorization->message());
        }
    }

    /**
     * Sync script_ready_at on an already-locked Content model from the Status Produksi semantic.
     * The script counts as ready once the content leaves the Script stage; the first timestamp is kept
     * while it stays out of Script and cleared when it returns to Script.
     * Caller owns the DB transaction, lockForUpdate(), and save().
     */
    public function syncScriptReadyAt(Content $locked, ?string $creativeSemantic): void
    {
        $leftScript = $creativeSemantic !== null
            && $creativeSemantic !== ''
            && $creativeSemantic !== self::SCRIPT_STAGE_SEMANTIC;

        $locked->forceFill([
            'script_ready_at' => $leftScript
                ? ($locked->script_ready_at ?? now())
                : null,
        ]);
    }

    private function isPostedStatus(?string $statusOptionId): bool
    {
        if ($statusOptionId === null || $statusOptionId === '') {
            return false;
        }

        if ($statusOptionId === 'creative:7') {
            return true;
        }

        $semantic = Option::query()
            ->where('key', 'creative')
            ->where('id', $statusOptionId)
            ->value('semantic');

        return (string) $semantic === 'Posted';
    }

    private function assertNotArchived(Content $content): void
    {
        if ($content->archived) {
            throw ValidationException::withMessages([
                'content' => ['Konten sudah diarsipkan dan tidak dapat diubah.'],
            ]);
        }
    }

    private function loadWorkflowRelations(Content $content): Content
    {
        $content->load([
            'marketingUser',
            'pic.division',
            'picDivision',
            'publisher',
            'talentNameOption',
            'talentStatusOption',
            'productionStatusOption',
            'events' => fn ($query) => $query
                ->where('field', 'pic_account_id')
                ->with('actor')
                ->orderByDesc('at')
                ->orderByDesc('id'),
        ]);

        // Loaded separately from the filtered events relation so assignment_history stays isolated.
        $deadlineEvents = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'upload_date')
            ->with('actor')
            ->orderByDesc('at')
            ->orderByDesc('id')
            ->get();

        $content->setRelation('deadlineEvents', $deadlineEvents);

        $productionStatusEvents = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'production_status')
            ->with('actor')
            ->orderByDesc('at')
            ->orderByDesc('id')
            ->get();

        $content->setRelation('productionStatusEvents', $productionStatusEvents);

        $publishedDateEvents = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'published_date')
            ->with('actor')
            ->orderByDesc('at')
            ->orderByDesc('id')
            ->get();

        $content->setRelation('publishedDateEvents', $publishedDateEvents);

        $content->setRelation('changeEvents', ContentEvent::query()
            ->where('content_id', $content->id)
            ->whereNotIn('field', ['pic_account_id', 'upload_date', 'production_status', 'published_date'])
            ->with('actor')
            ->orderByDesc('at')
            ->orderByDesc('id')
            ->get());

        return $content;
    }
}
