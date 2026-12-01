<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * All Google Pixel smartphone models from Pixel 6 through Pixel 11.
     */
    private array $models = [
        // Pixel 6 Series
        'Pixel 6',
        'Pixel 6 Pro',
        'Pixel 6a',

        // Pixel 7 Series & Fold
        'Pixel 7',
        'Pixel 7 Pro',
        'Pixel 7a',
        'Pixel Fold',

        // Pixel 8 Series
        'Pixel 8',
        'Pixel 8 Pro',
        'Pixel 8a',

        // Pixel 9 Series
        'Pixel 9',
        'Pixel 9 Pro',
        'Pixel 9 Pro XL',
        'Pixel 9 Pro Fold',
        'Pixel 9a',

        // Pixel 10 Series
        'Pixel 10',
        'Pixel 10 Pro',
        'Pixel 10 Pro XL',
        'Pixel 10 Pro Fold',
        'Pixel 10a',

        // Pixel 11 Series
        'Pixel 11',
        'Pixel 11 Pro',
        'Pixel 11 Pro XL',
        'Pixel 11 Pro Fold',
    ];

    public function up(): void
    {
        $google = Brand::firstOrCreate(['name' => 'Google']);
        $smartphones = Category::firstOrCreate(['name' => 'Smartphones']);

        foreach ($this->models as $modelName) {
            Product::firstOrCreate(
                [
                    'brand_id' => $google->id,
                    'category_id' => $smartphones->id,
                    'model_name' => $modelName,
                ],
                [
                    'type' => 'serialized',
                    'quantity' => 0,
                ]
            );
        }
    }

    public function down(): void
    {
        $google = Brand::where('name', 'Google')->first();
        $smartphones = Category::where('name', 'Smartphones')->first();

        if (!$google || !$smartphones) {
            return;
        }

        // Only remove models that have no device IMEIs, purchase items, or repair references attached
        Product::where('brand_id', $google->id)
            ->where('category_id', $smartphones->id)
            ->whereIn('model_name', $this->models)
            ->whereDoesntHave('deviceImeis')
            ->whereDoesntHave('purchaseItems')
            ->delete();
    }
};
