<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('products')
            ->where(function (Builder $query): void {
                $query->whereIn('name', ['PHYTOGOLD TEA', 'PhytoGold Tea'])
                    ->orWhere('alt', 'PhytoGold Tea');
            })
            ->update(['price' => 10000]);
    }

    public function down(): void
    {
        // Keep the admin-managed price if this migration is rolled back.
    }
};
