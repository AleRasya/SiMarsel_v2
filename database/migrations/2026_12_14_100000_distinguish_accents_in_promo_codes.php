<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeCollation('utf8mb4_bin');
    }

    public function down(): void
    {
        $this->changeCollation('utf8mb4_unicode_ci');
    }

    private function changeCollation(string $collation): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach ([
            'promo_codes' => ['code'],
            'promo_code_versions' => ['code'],
            'transaction_promo_codes' => ['code_snapshot', 'raw_code'],
        ] as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns, $collation): void {
                foreach ($columns as $column) {
                    $table->string($column)->charset('utf8mb4')->collation($collation)->change();
                }
            });
        }
    }
};
