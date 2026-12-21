<?php

namespace App\Support;

use App\Models\Account;
use App\Models\ContentEvent;
use App\Models\Division;
use App\Models\Option;
use App\Models\Platform;
use Illuminate\Support\Collection;

/**
 * Readable History rows: field names in Indonesian and stored ids replaced by account, division, platform, or option names.
 * Inactive accounts keep their names.
 */
class ContentHistoryPresenter
{
    private const FIELD_LABELS = [
        'marketing_user_id' => 'PIC Marketing',
        'pic_division_id' => 'Divisi PIC Produksi',
        'link' => 'Link Hasil',
        'talent_name' => 'Talent',
        'talent_status' => 'Status Talent',
        'title' => 'Judul Konten',
        'app' => 'Apps',
        'platform_id' => 'Apps',
        'priority' => 'Prioritas',
        'notes' => 'Catatan Produksi',
        'type_no' => 'Nomor Konten',
        'created_date' => 'Tanggal Dibuat',
        'production_start_date' => 'Tanggal Mulai Produksi',
    ];

    private const SHEET_LABELS = [
        'concept' => 'Konsep',
        'theme' => 'Tema',
        'caption_tiktok' => 'Caption TikTok',
        'caption_instagram' => 'Caption Instagram',
        'reference' => 'Referensi',
        'visual_hook' => 'Visual Hook',
        'image_direction' => 'Arahan Gambar',
        'body_cta' => 'Body dan CTA',
        'stages' => 'Tahapan',
        'slides' => 'Slide',
        'label' => 'Nama',
        'script' => 'Naskah',
        'text' => 'Teks',
        'visual_note' => 'Catatan Visual',
        'editing_note' => 'Catatan Editing',
        'footage_url' => 'Link Footage',
        'footage_name' => 'File Footage',
        'footage_mode' => 'Jenis Footage',
        'order' => 'Urutan',
    ];

    /**
     * @param  Collection<int, ContentEvent>  $events
     * @return list<array<string, mixed>>
     */
    public static function changes(Collection $events): array
    {
        $values = fn (array $fields): array => $events->whereIn('field', $fields)
            ->flatMap(fn (ContentEvent $event) => [$event->from_value, $event->to_value])
            ->filter()->unique()->values()->all();

        $names = [
            'marketing_user_id' => Account::query()->whereIn('id', $values(['marketing_user_id']))->pluck('fullname', 'id'),
            'pic_division_id' => Division::query()->whereIn('id', $values(['pic_division_id']))->pluck('name', 'id'),
            'platform_id' => Platform::query()->whereIn('id', $values(['platform_id']))->pluck('name', 'id'),
        ];
        $options = Option::query()->whereIn('id', $values(['app', 'priority', 'talent_name', 'talent_status']))->pluck('label', 'id');

        foreach (['app', 'priority', 'talent_name', 'talent_status'] as $field) {
            $names[$field] = $options;
        }

        $readable = fn (ContentEvent $event, ?string $value): ?string => $value === null
            ? null
            : (string) (isset($names[$event->field]) ? ($names[$event->field][$value] ?? $value) : $value);

        return $events->map(fn (ContentEvent $event) => [
            'id' => $event->id,
            'field' => $event->field,
            'field_label' => self::label($event->field),
            'from_value' => $readable($event, $event->from_value),
            'to_value' => $readable($event, $event->to_value),
            'user_id' => $event->user_id,
            'actor_fullname' => $event->actor?->fullname,
            'actor_is_active' => (bool) ($event->actor?->is_active ?? true),
            'at' => $event->at?->toIso8601String(),
        ])->values()->all();
    }

    private static function label(string $field): string
    {
        if (! str_starts_with($field, 'sheet|')) {
            return self::FIELD_LABELS[$field] ?? $field;
        }

        $parts = explode('|', $field);
        $name = fn (string $key): string => self::SHEET_LABELS[$key] ?? $key;

        if (count($parts) === 2) {
            return $name($parts[1]);
        }

        [, $list, $item, $prop] = $parts;

        // A row still called "Tahapan 3" must not read "Tahapan Tahapan 3".
        $row = str_starts_with($item, $name($list).' ') ? $item : $name($list).' '.$item;

        return $row.' - '.$name($prop);
    }
}
