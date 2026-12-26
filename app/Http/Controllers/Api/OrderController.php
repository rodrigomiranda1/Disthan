<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    /** Órdenes activas: mismo criterio que la vista /mobile de la web. */
    public function index()
    {
        return Order::with('client')
            ->withCount('details')
            ->whereNotIn(DB::raw("UPPER(TRIM(COALESCE(estado, '')))"), ['COMPLETO', 'CANCELADO'])
            ->orderByDesc('fecha_pedido')
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (Order $o) => $this->summary($o));
    }

    public function show(Order $order)
    {
        $order->load(['client', 'details.product'])->loadCount('details');

        return $this->summary($order) + [
            'items' => $order->details->map(fn ($d) => [
                'id' => $d->id,
                'sku' => $d->product?->sku,
                'nombre' => $d->product?->nombre,
                'solicitada' => (float) $d->cantidad_solicitada,
                'preparada' => (float) $d->cantidad_preparada,
            ])->values(),
        ];
    }

    private function summary(Order $o): array
    {
        return [
            'id' => $o->id,
            'numero' => $o->numero_orden,
            'cliente' => $o->client?->razon_social,
            'tipo' => $o->tipo_orden,
            'estado' => $o->estado,
            'fecha_entrega' => $o->fecha_entrega,
            'productos' => (int) $o->details_count,
        ];
    }
}
