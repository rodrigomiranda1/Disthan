<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    use OrderSummary;

    /** filtro: TODOS, ACTIVOS, PARCIAL, INCOMPLETO o COMPLETO. */
    public function index(Request $request)
    {
        $filter = strtoupper((string) $request->query('filtro', 'ACTIVOS'));
        $search = trim((string) $request->query('search', ''));

        return Order::with('client')
            ->withCount($this->progressCounts())
            ->when($filter === 'ACTIVOS', fn ($q) => $q->where('estado', '!=', 'COMPLETO'))
            ->when(in_array($filter, ['PARCIAL', 'INCOMPLETO', 'COMPLETO'], true), fn ($q) => $q->where('estado', $filter))
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->whereLike('numero_orden', "%{$search}%")
                ->orWhereHas('client', fn ($c) => $c->whereLike('razon_social', "%{$search}%"))))
            ->orderByDesc('fecha_pedido')
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (Order $o) => $this->summary($o));
    }

    public function show(Order $order)
    {
        $order->load(['client', 'details.product'])->loadCount($this->progressCounts());

        return $this->summary($order) + [
            'items' => $order->details->map(fn ($d) => [
                'id' => $d->id,
                'sku' => $d->product?->sku,
                'nombre' => $d->product?->nombre,
                'solicitada' => (float) $d->cantidad_solicitada,
                'preparada' => (float) $d->cantidad_preparada,
                'despachada' => (float) $d->cantidad_despachada,
                'estado' => $d->estado_item,
            ])->values(),
        ];
    }
}
