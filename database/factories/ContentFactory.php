<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\Option;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Content>
 */
class ContentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'app' => fn () => Option::firstOrCreate(
                ['id' => 'app:1'],
                ['key' => 'app', 'label' => 'JadiASN', 'semantic' => '', 'sort' => 0, 'archived' => false],
            )->id,
            'type' => 'Video',
            'type_no' => null,
            'created_date' => now()->toDateString(),
            'upload_date' => null,
            'production_start_date' => null,
            'script_status' => fn () => Option::firstOrCreate(
                ['id' => 'script:1'],
                ['key' => 'script', 'label' => 'Draft', 'semantic' => 'Draft', 'sort' => 0, 'archived' => false],
            )->id,
            'talent_status' => null,
            'talent_name' => null,
            'creative_status' => fn () => Option::firstOrCreate(
                ['id' => 'creative:1'],
                ['key' => 'creative', 'label' => 'Script', 'semantic' => 'Script', 'sort' => 0, 'archived' => false],
            )->id,
            'qc_status' => fn () => Option::firstOrCreate(
                ['id' => 'qc:1'],
                ['key' => 'qc', 'label' => 'Belum QC', 'semantic' => '', 'sort' => 0, 'archived' => false],
            )->id,
            'priority' => 'priority:1',
            'link' => null,
            'notes' => null,
            'sheet' => null,
            'marketing_user_id' => null,
            'pic_account_id' => null,
            'pic_division_id' => null,
            'credited_account_id' => null,
            'credited_division_id' => null,
            'script_ready_at' => null,
            'talent_done_at' => null,
            'production_done_at' => null,
            'link_at' => null,
            'qc_at' => null,
            'published_url' => null,
            'published_date' => null,
            'published_by' => null,
            'archived' => false,
            'revision' => 1,
        ];
    }

    public function archived(): static
    {
        return $this->state(['archived' => true]);
    }
}
