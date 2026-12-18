<?php

namespace App\Http\Requests\CreativeDesk\Concerns;

use App\Models\Content;
use App\Models\Option;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Validator;

trait ValidatesWorksheetSheet
{
    /**
     * Allowed top-level keys inside contents.sheet per content type (aligned with Create Konten FE state.js).
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_SHEET_KEYS = [
        'Video' => ['concept', 'stages', 'caption_tiktok', 'caption_instagram'],
        'Carousel' => ['theme', 'slides', 'caption_instagram'],
        'Singlepost' => ['reference', 'visual_hook', 'image_direction', 'body_cta', 'caption_instagram'],
    ];

    /**
     * Fields owned by dedicated workflow endpoints (SAV-39, SAV-43, SAV-55); PIC goes through /pic so the Posted lock applies.
     *
     * @var array<string, string>
     */
    private const DEDICATED_FIELD_ENDPOINTS = [
        'pic_account_id' => 'PATCH /api/creative-desk/contents/{content}/pic',
        'pic_division_id' => 'PATCH /api/creative-desk/contents/{content}/pic',
        'talent_name' => 'PATCH /api/creative-desk/contents/{content}/talent',
        'link' => 'PATCH /api/creative-desk/contents/{content}/result-link',
        'link_at' => 'PATCH /api/creative-desk/contents/{content}/result-link',
        'upload_date' => 'PATCH /api/creative-desk/contents/{content}/deadline',
        'production_status' => 'PATCH /api/creative-desk/contents/{content}/production-status',
        'talent_status' => 'PATCH /api/creative-desk/contents/{content}/talent-status',
        'published_date' => 'PATCH /api/creative-desk/contents/{content}/production-status',
    ];

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function sheetRulesForType(?string $type): array
    {
        return match ($type) {
            'Video' => [
                'sheet' => ['nullable', 'array'],
                'sheet.concept' => ['nullable', 'string', 'max:5000'],
                'sheet.stages' => ['nullable', 'array'],
                'sheet.stages.*' => ['array'],
                'sheet.stages.*.id' => ['nullable', 'string', 'max:64'],
                'sheet.stages.*.label' => ['nullable', 'string', 'max:255'],
                'sheet.stages.*.script' => ['nullable', 'string', 'max:10000'],
                'sheet.stages.*.footage_mode' => ['nullable', 'string', 'in:link,file'],
                'sheet.stages.*.footage_url' => ['nullable', 'string', 'max:2048'],
                'sheet.stages.*.footage_name' => ['nullable', 'string', 'max:255'],
                'sheet.stages.*.footage_status' => ['nullable', 'string', 'max:32'],
                'sheet.stages.*.upload_progress' => ['nullable', 'integer', 'between:0,100'],
                'sheet.stages.*.editing_note' => ['nullable', 'string', 'max:5000'],
                'sheet.caption_tiktok' => ['nullable', 'string', 'max:5000'],
                'sheet.caption_instagram' => ['nullable', 'string', 'max:5000'],
            ],
            'Carousel' => [
                'sheet' => ['nullable', 'array'],
                'sheet.theme' => ['nullable', 'string', 'max:5000'],
                'sheet.slides' => ['nullable', 'array'],
                'sheet.slides.*' => ['array'],
                'sheet.slides.*.id' => ['nullable', 'string', 'max:64'],
                'sheet.slides.*.label' => ['nullable', 'string', 'max:255'],
                'sheet.slides.*.text' => ['nullable', 'string', 'max:10000'],
                'sheet.slides.*.visual_note' => ['nullable', 'string', 'max:5000'],
                'sheet.caption_instagram' => ['nullable', 'string', 'max:5000'],
            ],
            'Singlepost' => [
                'sheet' => ['nullable', 'array'],
                'sheet.reference' => ['nullable', 'string', 'max:5000'],
                'sheet.visual_hook' => ['nullable', 'string', 'max:5000'],
                'sheet.image_direction' => ['nullable', 'string', 'max:5000'],
                'sheet.body_cta' => ['nullable', 'string', 'max:10000'],
                'sheet.caption_instagram' => ['nullable', 'string', 'max:5000'],
            ],
            default => [
                'sheet' => ['nullable', 'array'],
            ],
        };
    }

    /**
     * Reject unexpected top-level sheet keys belonging to other content types.
     */
    protected function validateSheetKeysForType(Validator $validator, ?string $type): void
    {
        if ($type === null || ! isset(self::ALLOWED_SHEET_KEYS[$type])) {
            return;
        }

        $sheet = $this->input('sheet');

        if (! is_array($sheet)) {
            return;
        }

        $allowed = self::ALLOWED_SHEET_KEYS[$type];
        $unexpected = array_values(array_diff(array_keys($sheet), $allowed));

        if ($unexpected !== []) {
            $validator->errors()->add(
                'sheet',
                'Field sheet tidak sesuai untuk tipe '.$type.': '.implode(', ', $unexpected).'.',
            );
        }
    }

    /**
     * @param  list<string>  $fields
     */
    protected function rejectDedicatedEndpointFields(Validator $validator, array $fields): void
    {
        foreach ($fields as $field) {
            if ($this->exists($field)) {
                $endpoint = self::DEDICATED_FIELD_ENDPOINTS[$field];
                $validator->errors()->add(
                    $field,
                    "Field {$field} tidak dapat diubah lewat endpoint ini; gunakan {$endpoint}.",
                );
            }
        }
    }

    protected function validateActiveOption(Validator $validator, string $field, string $optionKey, string $label): void
    {
        if ($validator->errors()->has($field)) {
            return;
        }

        $value = $this->input($field);

        if ($value === null) {
            return;
        }

        // MySQL compares ids case-insensitively, so require the exact stored id.
        $exists = Option::query()
            ->where('id', (string) $value)
            ->where('key', $optionKey)
            ->where('archived', false)
            ->value('id') === (string) $value;

        if (! $exists) {
            $validator->errors()->add($field, "{$label} tidak valid; pilih opsi aktif yang tersedia.");
        }
    }

    /**
     * Enforce http(s):// on Video stage footage_url, preserving unmodified legacy non-dangerous links on updates.
     */
    protected function validateStageFootageUrls(Validator $validator, ?Content $existingContent = null): void
    {
        $stages = $this->input('sheet.stages');

        if (! is_array($stages)) {
            return;
        }

        [$legacyById, $legacyByIndex] = $this->existingStageFootageUrls($existingContent);

        foreach ($stages as $index => $stage) {
            $field = "sheet.stages.{$index}.footage_url";

            if (! is_array($stage) || $validator->errors()->has($field)) {
                continue;
            }

            $rawUrl = $stage['footage_url'] ?? null;

            if (! is_string($rawUrl)) {
                continue;
            }

            $url = trim($rawUrl);

            if ($url === '') {
                continue;
            }

            if (ValidatorFacade::make(['url' => $url], ['url' => 'url:http,https'])->passes()) {
                continue;
            }

            $stageId = is_string($stage['id'] ?? null) && $stage['id'] !== '' ? $stage['id'] : null;
            $previousUrl = $stageId !== null ? ($legacyById[$stageId] ?? null) : ($legacyByIndex[$index] ?? null);

            if ($existingContent !== null
                && $previousUrl !== null
                && $url === $previousUrl
                && ! $this->hasDangerousUrlScheme($url)) {
                continue;
            }

            $validator->errors()->add($field, 'Link footage harus berupa URL http:// atau https:// yang valid.');
        }
    }

    /**
     * @return array{0: array<string, string>, 1: array<int|string, string>}
     */
    private function existingStageFootageUrls(?Content $existingContent): array
    {
        $byId = [];
        $byIndex = [];
        $existingStages = $existingContent?->sheet['stages'] ?? null;

        if (! is_array($existingStages)) {
            return [$byId, $byIndex];
        }

        foreach ($existingStages as $index => $stage) {
            if (! is_array($stage) || ! is_string($stage['footage_url'] ?? null)) {
                continue;
            }

            $url = trim($stage['footage_url']);

            if ($url === '') {
                continue;
            }

            $stageId = is_string($stage['id'] ?? null) && $stage['id'] !== '' ? $stage['id'] : null;

            if ($stageId !== null) {
                $byId[$stageId] = $url;
            } else {
                $byIndex[$index] = $url;
            }
        }

        return [$byId, $byIndex];
    }

    private function hasDangerousUrlScheme(string $url): bool
    {
        $normalized = preg_replace('/[\x00-\x20\x7f]+/', '', $url) ?? $url;

        return preg_match('/^(javascript|data|vbscript):/i', $normalized) === 1;
    }
}
