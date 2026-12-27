<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function categories()
    {
        return Category::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']);
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        return Product::where('activo', true)
            ->when($search !== '', fn ($query) => $query->where(function ($q) use ($search) {
                $q->whereLike('nombre', "%{$search}%")
                    ->orWhereLike('sku', "%{$search}%")
                    ->orWhere('barcode', $search)
                    ->orWhere('box_barcode', $search);
            }))
            ->when($request->query('category_id'), fn ($q, $id) => $q->where('category_id', (int) $id))
            ->orderBy('nombre')
            ->paginate(30)
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'nombre' => $p->nombre,
                'stock' => (float) $p->stock,
                'stock_minimo' => (float) $p->stock_minimo,
                'barcode' => $p->barcode,
                'imagen' => $p->imagen ? 'storage/' . ltrim($p->imagen, '/') : null,
                'cantidad_por_caja' => $p->cantidad_por_caja === null ? null : (int) $p->cantidad_por_caja,
            ]);
    }
}
