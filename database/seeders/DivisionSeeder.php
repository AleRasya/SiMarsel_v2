<?php

namespace Database\Seeders;

use App\Models\Division;
use Illuminate\Database\Seeder;

class DivisionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $divisions = [
            ['code_division' => Division::CODE_CREATIVE, 'name' => 'Creative'],
            ['code_division' => Division::CODE_MARKETING, 'name' => 'Marketing'],
        ];

        foreach ($divisions as $division) {
            Division::updateOrCreate(
                ['code_division' => $division['code_division']],
                ['name' => $division['name']],
            );
        }
    }
}
