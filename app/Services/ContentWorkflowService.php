<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Content;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Option;
use App\Policies\ContentPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContentWorkflowService
{
    /**
     * @var list<string>
     */
    public const ELIGIBLE_DIVISION_CODES = [Division::CODE_MARKETING, Division::CODE_CREATIVE];

    /**
     * @var list<string>
     */
    public const ELIGIBLE_DIVISION_NAMES = ['marketing', 'creative'];

    /**
     * Status Produksi semantics that mark production completion (production_done_at).
     *
     * @var list<string>
     */
    private const PRODUCTION_DONE_SEMANTICS = ['Ready', 'Posted'];

    public function __construct(private readonly ContentPolicy $contentPolicy = new ContentPolicy) {}

    /**
     * Active SiMarsel accounts in Marketing or Creative divisions eligible for Editor assignment.
     *
     * @return Collection<int, Account>
     */
    public function editorCandidates(): Collection
    {
        return Account::query()
            ->with('division')
            ->where('is_active', true)
            ->whereNotNull('division_id')
            ->whereHas('division', fn (Builder $query) => $this->applyEligibleDivisionFilter($query))
            ->orderBy('fullname')
            ->orderBy('id')
            ->get();
    }

    public function isEligibleEditorAccount(?Account $account): bool
    {
        if ($account === null || ! $account->is_active || $account->division_id === null) {
            return false;
        }

        $division = $account->relationLoaded('division') ? $account->division : $account->division()->first();

        return $division !== null && $this->isEligibleDivision($division);
    }

    public function show(Content $content): Content
    {
        return $this->loadWorkflowRelations($content);
    }

    public function assignEditor(Content $content, ?int $editorAccountId, Account $actor): Content
    {
        return DB::transaction(function () use ($content, $editorAccountId, $actor): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);

            $previousEditorId = $locked->editor_account_id;

            if ($previousEditorId !== $editorAccountId) {
                $locked->forceFill([
                    'editor_account_id' => $editorAccountId,
                ])->save();

                ContentEvent::create([
                    'content_id' => $locked->id,
                    'user_id' => $actor->id,
                    'field' => 'editor_account_id',
                    'from_value' => $previousEditorId === null ? null : (string) $previousEditorId,
                    'to_value' => $editorAccountId === null ? null : (string) $editorAccountId,
                    'reason' => null,
                    'at' => now(),
                ]);
            }

            return $this->loadWorkflowRelations($locked->fresh());
        });
    }

    public function updateTalent(Content $content, ?string $talentNameOptionId): Content
    {
        return DB::transaction(function () use ($content, $talentNameOptionId): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);

            if ($locked->talent_name !== $talentNameOptionId) {
                $locked->forceFill([
                    'talent_name' => $talentNameOptionId,
                ])->save();
            }

            return $this->loadWorkflowRelations($locked->fresh());
        });
    }

    public function updateResultLink(Content $content, string $link, Account $actor): Content
    {
        return DB::transaction(function () use ($content, $link, $actor): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);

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

    public function updateDeadline(Content $content, string $uploadDate, ?string $reason, Account $actor): Content
    {
        return DB::transaction(function () use ($content, $uploadDate, $reason, $actor): Content {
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

            return $this->loadWorkflowRelations($locked->fresh());
        });
    }

    public function updateCreativeStatus(Content $content, string $creativeStatusOptionId, Account $actor, ?string $publishedDate = null): Content
    {
        return DB::transaction(function () use ($content, $creativeStatusOptionId, $actor, $publishedDate): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);

            $previousStatus = $locked->creative_status;
            $previousPublishedDate = $locked->published_date?->toDateString();

            $semantics = Option::query()
                ->where('key', 'creative')
                ->whereIn('id', array_values(array_filter([$previousStatus, $creativeStatusOptionId])))
                ->pluck('semantic', 'id');

            $currentSemantic = $previousStatus !== null ? (string) ($semantics[$previousStatus] ?? '') : '';
            $semantic = (string) ($semantics[$creativeStatusOptionId] ?? '');

            $authorization = $this->contentPolicy->changeCreativeStatus(
                $actor,
                $currentSemantic !== '' ? $currentSemantic : null,
                $semantic !== '' ? $semantic : null,
            );

            if ($authorization->denied()) {
                throw new AuthorizationException($authorization->message());
            }

            $isPosted = $creativeStatusOptionId === 'creative:7' || $semantic === 'Posted';

            if ($isPosted && ($publishedDate === null || trim($publishedDate) === '')) {
                throw ValidationException::withMessages([
                    'published_date' => ['Tanggal publikasi wajib diisi saat Status Produksi diubah ke Posted.'],
                ]);
            }

            $statusChanged = $previousStatus !== $creativeStatusOptionId;
            $publishedDateChanged = $isPosted && $publishedDate !== null && $previousPublishedDate !== $publishedDate;

            if ($statusChanged || $publishedDateChanged) {
                $now = now();
                $updates = [];

                if ($statusChanged) {
                    $isDoneStage = in_array((string) $semantic, self::PRODUCTION_DONE_SEMANTICS, true)
                        || in_array($creativeStatusOptionId, ['creative:6', 'creative:7'], true);

                    // Preserve first completion timestamp across Ready -> Posted; clear when returning to Script..Revision.
                    $updates['creative_status'] = $creativeStatusOptionId;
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
                        'field' => 'creative_status',
                        'from_value' => $previousStatus,
                        'to_value' => $creativeStatusOptionId,
                        'reason' => null,
                        'at' => $now,
                    ]);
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

    public function updateTalentStatus(Content $content, ?string $talentStatusOptionId): Content
    {
        return DB::transaction(function () use ($content, $talentStatusOptionId): Content {
            $locked = Content::query()->lockForUpdate()->findOrFail($content->id);
            $this->assertNotArchived($locked);

            if ($locked->type !== 'Video') {
                throw ValidationException::withMessages([
                    'talent_status' => ['Status Take hanya berlaku untuk konten bertipe Video.'],
                ]);
            }

            if ($locked->talent_status !== $talentStatusOptionId) {
                $locked->forceFill([
                    'talent_status' => $talentStatusOptionId,
                ])->save();
            }

            return $this->loadWorkflowRelations($locked->fresh());
        });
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
            'editor.division',
            'publisher',
            'talentNameOption',
            'talentStatusOption',
            'creativeStatusOption',
            'events' => fn ($query) => $query
                ->where('field', 'editor_account_id')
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

        $creativeStatusEvents = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'creative_status')
            ->with('actor')
            ->orderByDesc('at')
            ->orderByDesc('id')
            ->get();

        $content->setRelation('creativeStatusEvents', $creativeStatusEvents);

        $publishedDateEvents = ContentEvent::query()
            ->where('content_id', $content->id)
            ->where('field', 'published_date')
            ->with('actor')
            ->orderByDesc('at')
            ->orderByDesc('id')
            ->get();

        $content->setRelation('publishedDateEvents', $publishedDateEvents);

        return $content;
    }

    private function applyEligibleDivisionFilter(Builder $query): void
    {
        $query->where(function (Builder $divisionQuery) {
            $divisionQuery
                ->whereRaw('UPPER(code_division) IN (?, ?)', self::ELIGIBLE_DIVISION_CODES)
                ->orWhereRaw('LOWER(name) IN (?, ?)', self::ELIGIBLE_DIVISION_NAMES);
        });
    }

    private function isEligibleDivision(Division $division): bool
    {
        return in_array(strtoupper((string) $division->code_division), self::ELIGIBLE_DIVISION_CODES, true)
            || in_array(strtolower((string) $division->name), self::ELIGIBLE_DIVISION_NAMES, true);
    }
}
