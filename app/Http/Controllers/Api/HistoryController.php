<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

/** Misma lógica que OrderController@historial de la web. */
class HistoryController extends Controller
{
    use OrderSummary;

    public function index(Request $request)
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:100',
            'fecha_inicio' => 'nullable|date_format:Y-m-d',
            'fecha_fin' => 'nullable|date_format:Y-m-d',
            'tipo_orden' => 'nullable|string|max:30',
            'orden' => 'nullable|in:fecha_desc,fecha_asc,total_desc,total_asc',
        ]);

        $query = Order::with('client')
            ->withCount($this->progressCounts())
            ->where('estado', 'COMPLETO')
            ->when($data['fecha_inicio'] ?? null, fn ($q, $d) => $q->whereDate('fecha_pedido', '>=', $d))
            ->when($data['fecha_fin'] ?? null, fn ($q, $d) => $q->whereDate('fecha_pedido', '<=', $d))
            ->when($data['tipo_orden'] ?? null, fn ($q, $t) => $q->where('tipo_orden', $t))
            ->when($data['search'] ?? null, fn ($query, $s) => $query->where(fn ($q) => $q
                ->whereLike('numero_orden', "%{$s}%")
                ->orWhereHas('client', fn ($c) => $c->whereLike('razon_social', "%{$s}%"))));

        match ($data['orden'] ?? 'fecha_desc') {
            'fecha_asc' => $query->orderBy('fecha_pedido'),
            'total_desc' => $query->orderByDesc('total'),
            'total_asc' => $query->orderBy('total'),
            default => $query->orderByDesc('fecha_pedido'),
        };

        return $query->orderByDesc('id') // desempate para que las páginas no repitan filas
            ->paginate(20)
            ->through(fn (Order $o) => $this->summary($o));
    }

    /** Tipos de orden que realmente aparecen en el historial. */
    public function types()
    {
        return Order::where('estado', 'COMPLETO')->whereNotNull('tipo_orden')
            ->distinct()->orderBy('tipo_orden')->pluck('tipo_orden');
    }
}
