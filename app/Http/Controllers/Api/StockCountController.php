<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountDetail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Usa las mismas tablas que "Conteo físico" en la web.
 * Contar NO modifica products.stock.
 */
class StockCountController extends Controller
{
    public function index()
    {
        return StockCount::withCount([
            'detalles',
            'detalles as contados_count' => fn ($q) => $q->whereNotNull('stock_fisico'),
        ])
            ->where('estado', 'EN_PROCESO')
            ->orderByDesc('id')
            ->get()
            ->map(fn (StockCount $c) => $this->summary($c));
    }

    public function store(Request $request)
    {
        $count = DB::transaction(function () use ($request) {
            $count = StockCount::create([
                'codigo' => 'CONT-' . now()->format('Y') . '-' . str_pad(StockCount::count() + 1, 3, '0', STR_PAD_LEFT),
                'fecha' => now()->toDateString(),
                'realizado_por' => $request->user()->name,
                'estado' => 'EN_PROCESO',
            ]);

            foreach (Product::where('activo', true)->get() as $product) {
                StockCountDetail::create([
                    'stock_count_id' => $count->id,
                    'product_id' => $product->id,
                    'stock_sistema' => $product->stock,
                ]);
            }

            return $count;
        });

        $count->loadCount('detalles');

        return response()->json($this->summary($count), 201);
    }

    public function items(Request $request, StockCount $count)
    {
        $search = trim((string) $request->query('search', ''));

        return StockCountDetail::with('product')
            ->where('stock_count_id', $count->id)
            ->when($search !== '', fn ($query) => $query->whereHas('product', fn ($p) => $p->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', $search)
                    ->orWhere('box_barcode', $search);
            })))
            ->orderBy('id')
            ->paginate(30)
            ->through(fn (StockCountDetail $d) => $this->item($d));
    }

    public function update(Request $request, StockCount $count, int $item)
    {
        $data = $request->validate(['stock_fisico' => 'required|integer|min:0|max:1000000000']);

        $detail = DB::transaction(function () use ($count, $item, $data) {
            $this->lockOpen($count);
            $detail = StockCountDetail::where('stock_count_id', $count->id)->findOrFail($item);
            $detail->update([
                'stock_fisico' => $data['stock_fisico'],
                'diferencia' => $data['stock_fisico'] - $detail->stock_sistema,
            ]);

            return $detail;
        });

        return $this->item($detail->load('product'));
    }

    public function finish(StockCount $count)
    {
        DB::transaction(function () use ($count) {
            $this->lockOpen($count)->update(['estado' => 'FINALIZADO']);
        });

        return response()->noContent();
    }

    private function lockOpen(StockCount $count): StockCount
    {
        $locked = StockCount::lockForUpdate()->findOrFail($count->id);
        abort_if($locked->estado !== 'EN_PROCESO', 409, 'Este conteo ya fue finalizado.');

        return $locked;
    }

    private function summary(StockCount $c): array
    {
        return [
            'id' => $c->id,
            'codigo' => $c->codigo,
            'realizado_por' => $c->realizado_por,
            'total' => (int) $c->detalles_count,
            'contados' => (int) $c->contados_count,
        ];
    }

    private function item(StockCountDetail $d): array
    {
        return [
            'id' => $d->id,
            'sku' => $d->product?->sku,
            'nombre' => $d->product?->nombre,
            'cantidad_por_caja' => $d->product?->cantidad_por_caja === null ? null : (int) $d->product->cantidad_por_caja,
            'stock_sistema' => (int) $d->stock_sistema,
            'stock_fisico' => $d->stock_fisico === null ? null : (int) $d->stock_fisico,
        ];
    }
}
