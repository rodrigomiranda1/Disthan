<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        return Product::where('activo', true)
            ->when($search !== '', fn ($query) => $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', $search)
                    ->orWhere('box_barcode', $search);
            }))
            ->orderBy('nombre')
            ->paginate(30)
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'nombre' => $p->nombre,
                'stock' => (float) $p->stock,
                'cantidad_por_caja' => $p->cantidad_por_caja === null ? null : (int) $p->cantidad_por_caja,
            ]);
    }
}
