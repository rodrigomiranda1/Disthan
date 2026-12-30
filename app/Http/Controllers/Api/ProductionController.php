<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\RawMaterial;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** "Producción directa" de la web (tabla production_orders). */
class ProductionController extends Controller
{
    private const DRAFT = 'BORRADOR';
    private const RUNNING = 'EN_PRODUCCION';
    private const DONE = 'FINALIZADA';

    public function summary()
    {
        return [
            'ordenes' => ProductionOrder::count(),
            'pendientes' => ProductionOrder::where('status', self::DRAFT)->count(),
            'en_proceso' => ProductionOrder::where('status', self::RUNNING)->count(),
            // Solo lo finalizado: es lo que realmente entró al stock.
            'unidades' => (float) ProductionOrder::where('status', self::DONE)->sum('produced_quantity'),
        ];
    }

    public function products(Request $request)
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:100',
            'filtro' => 'nullable|in:todos,mas,menos,pendientes',
            'periodo' => 'nullable|in:7,30,90,365,all',
        ]);
        $filter = $data['filtro'] ?? 'todos';
        $period = $data['periodo'] ?? '30';
        $from = $period === 'all' ? null : now()->subDays((int) $period)->startOfDay();
        $search = mb_strtolower(trim($data['search'] ?? ''));

        $rows = ProductionOrder::with('product')->get()
            ->filter(fn ($o) => $o->product !== null)
            ->groupBy('product_id')
            ->map(function ($orders) use ($from) {
                $product = $orders->first()->product;
                $done = $orders->where('status', self::DONE);
                $running = $orders->contains('status', self::RUNNING);
                $draft = $orders->contains('status', self::DRAFT);

                return [
                    'product_id' => $product->id,
                    'nombre' => $product->nombre,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'presentacion' => $this->weight($product),
                    'producido' => (float) $done
                        ->filter(fn ($o) => $o->fecha_produccion && (!$from || $o->fecha_produccion->gte($from)))
                        ->sum('produced_quantity'),
                    'ordenes' => $orders->count(),
                    'ultima' => $done->max('fecha_produccion')?->format('Y-m-d'),
                    'estado' => $running ? 'EN_PRODUCCION' : ($draft && $done->isEmpty() ? 'PENDIENTE' : 'ACTIVA'),
                    'pendiente' => $running || $draft,
                ];
            })
            ->filter(fn ($row) => $search === '' || str_contains(
                mb_strtolower("{$row['nombre']} {$row['sku']} {$row['barcode']}"), $search))
            ->when($filter === 'pendientes', fn ($c) => $c->where('pendiente', true));

        $rows = match ($filter) {
            'mas' => $rows->sortByDesc('producido'),
            'menos' => $rows->sortBy('producido'),
            default => $rows->sortBy(fn ($row) => mb_strtolower($row['nombre'])),
        };

        return $rows->values();
    }

    public function history(Product $product)
    {
        return ProductionOrder::with(['rawMaterial', 'product'])
            ->where('product_id', $product->id)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn ($o) => $this->order($o));
    }

    /** Órdenes finalizadas del mes: las que la web marca como "Realizada". */
    public function calendar(Request $request)
    {
        $data = $request->validate(['mes' => 'required|date_format:Y-m']);
        $start = Carbon::createFromFormat('Y-m-d', $data['mes'] . '-01')->startOfDay();

        return ProductionOrder::with(['product', 'rawMaterial'])
            ->where('status', self::DONE)
            ->where('fecha_produccion', '>=', $start)
            ->where('fecha_produccion', '<', $start->copy()->addMonth())
            ->orderBy('fecha_produccion')
            ->get()
            ->map(fn ($o) => $this->order($o));
    }

    /** Las mismas listas que ofrece el formulario web. */
    public function options()
    {
        return [
            'productos' => Product::orderBy('nombre')->get()->map(fn ($p) => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'detalle' => collect([$p->sku, $this->weight($p)])->filter()->implode(' · '),
            ]),
            'materias' => RawMaterial::orderBy('name')->get()->map(fn ($m) => [
                'id' => $m->id,
                'nombre' => $m->name,
                'detalle' => trim('Stock: ' . (float) $m->stock . ' ' . $m->unit),
                'stock' => (float) $m->stock,
                'unidad' => $m->unit,
            ]),
        ];
    }

    /** Igual que ProductionOrderController@store: nace EN_PRODUCCION y no mueve stock. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'raw_material_id' => 'required|integer|exists:raw_materials,id',
            'produced_quantity' => 'required|numeric|min:0.01|max:9999999999',
            'consumed_quantity' => 'required|numeric|min:0.01|max:9999999999',
            'observation' => 'nullable|string|max:1000',
        ]);

        $order = DB::transaction(function () use ($data, $request) {
            $material = RawMaterial::whereKey($data['raw_material_id'])->lockForUpdate()->firstOrFail();

            $this->ensureStock($material, (float) $data['consumed_quantity'], 'registrar');

            return ProductionOrder::create($data + [
                'number' => 'OP' . str_pad(ProductionOrder::max('id') + 1, 6, '0', STR_PAD_LEFT),
                'user_id' => $request->user()->id,
                'status' => self::RUNNING,
            ]);
        });

        return response()->json($this->order($order->load(['product', 'rawMaterial'])), 201);
    }

    /**
     * Finaliza una orden "En producción" igual que ProductionOrderController@finish:
     * descuenta materia prima, suma producto terminado y registra fecha_produccion.
     */
    public function finish(ProductionOrder $order)
    {
        $finished = DB::transaction(function () use ($order) {
            $locked = ProductionOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === self::DONE) {
                throw ValidationException::withMessages([
                    'order' => 'La producción ya fue finalizada.',
                ]);
            }

            $material = RawMaterial::whereKey($locked->raw_material_id)->lockForUpdate()->first();
            $product = Product::whereKey($locked->product_id)->lockForUpdate()->first();

            if (!$material || !$product) {
                throw ValidationException::withMessages([
                    'order' => 'No se encontró la materia prima o el producto de esta producción.',
                ]);
            }

            $consumed = (float) $locked->consumed_quantity;
            $this->ensureStock($material, $consumed, 'finalizar');

            // Descontar materia prima y recalcular su estado (misma regla que la web).
            $material->stock = (float) $material->stock - $consumed;
            $material->status = $material->stock <= 0
                ? 'AGOTADO'
                : ((float) $material->stock <= (float) $material->minimum_stock ? 'STOCK_BAJO' : 'DISPONIBLE');
            $material->save();

            // Sumar producto terminado.
            $product->stock = (float) $product->stock + (float) $locked->produced_quantity;
            $product->save();

            $now = now();
            $locked->status = self::DONE;
            $locked->fecha_produccion = $now;
            $locked->finished_at = $now;
            $locked->supplies_eligible_at = $now;
            $locked->save();

            return $locked->load(['product', 'rawMaterial']);
        });

        return response()->json($this->order($finished));
    }

    private function ensureStock(RawMaterial $material, float $required, string $action): void
    {
        $available = (float) $material->stock;

        if ($available <= 0 || $available < $required) {
            throw ValidationException::withMessages([
                'consumed_quantity' => "Stock insuficiente: no hay materia prima suficiente para {$action} esta producción",
            ]);
        }
    }

    /** El campo peso de la ficha; 0 significa que no se llenó. */
    private function weight(?Product $product): ?string
    {
        $weight = (float) ($product?->peso ?? 0);

        return $weight > 0 ? $weight . ' g' : null; // la web lo pide en gramos
    }

    private function order(ProductionOrder $o): array
    {
        $date = $o->fecha_produccion ?? $o->created_at;

        return [
            'id' => $o->id,
            'numero' => $o->number,
            'producto' => $o->product?->nombre,
            'presentacion' => $this->weight($o->product),
            'unidades' => (float) $o->produced_quantity,
            'consumido' => (float) $o->consumed_quantity,
            'materia' => $o->rawMaterial?->name,
            'estado' => $o->status,
            'fecha' => $date?->format('Y-m-d'),
            'hora' => $date?->format('H:i'),
            'observacion' => $o->observation,
        ];
    }
}
