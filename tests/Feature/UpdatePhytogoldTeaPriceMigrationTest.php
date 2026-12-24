<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdatePhytogoldTeaPriceMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_updates_the_phytogold_tea_price_without_changing_other_products(): void
    {
        $phytoGoldTea = Product::query()->create([
            'name' => 'PHYTOGOLD TEA',
            'type' => 'Botanical infusion · 60 g',
            'price' => 8500,
            'image' => '/product%203.PNG',
            'alt' => 'PhytoGold Tea',
        ]);
        $otherProduct = Product::query()->create([
            'name' => 'OTHER PRODUCT',
            'type' => 'Botanical supplement',
            'price' => 8500,
            'image' => '/other-product.png',
            'alt' => 'Other product',
        ]);

        $migration = require database_path('migrations/2026_12_24_002049_update_phytogold_tea_price.php');
        $migration->up();

        $this->assertDatabaseHas('products', [
            'id' => $phytoGoldTea->id,
            'price' => 10000,
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $otherProduct->id,
            'price' => 8500,
        ]);
    }
}
