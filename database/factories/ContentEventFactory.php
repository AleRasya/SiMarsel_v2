<?php

namespace Database\Factories;

use App\Models\Content;
use App\Models\ContentEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentEvent>
 */
class ContentEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content_id' => Content::factory(),
            'user_id' => null,
            'field' => 'upload_date',
            'from_value' => null,
            'to_value' => now()->addDays(3)->toDateString(),
            'reason' => null,
            'at' => now(),
        ];
    }
}
