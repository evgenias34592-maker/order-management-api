<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductIndexRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;

class ProductController extends Controller
{
    public function index(ProductIndexRequest $request): AnonymousResourceCollection
    {
        $cacheKey = 'products:' . md5(json_encode($request->validated()));

        try {
            $products = Cache::tags('products')->remember($cacheKey, 3600, fn () => $this->query($request));
        } catch (\Exception) {
            $products = $this->query($request);
        }

        return ProductResource::collection($products);
    }

    private function query(ProductIndexRequest $request): mixed
    {
        return Product::query()
            ->when($request->validated('category'), fn ($q, $cat) => $q->byCategory($cat))
            ->when($request->validated('search'), fn ($q, $term) => $q->search($term))
            ->orderBy('name')
            ->paginate($request->validated('per_page', 15));
    }
}
