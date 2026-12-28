<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Order;
use Illuminate\Http\Request;

/**
 * El sistema no tiene un registro aparte de supermercados: se consideran así
 * los clientes que tienen al menos un pedido de tipo SUPERMERCADO.
 */
class SupermarketController extends Controller
{
    use OrderSummary;

    private const IS_SUPERMARKET = "UPPER(TRIM(tipo_orden)) = 'SUPERMERCADO'";

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $market = fn ($q) => $q->whereRaw(self::IS_SUPERMARKET);

        return Client::whereHas('orders', $market)
            ->withCount([
                'orders as pedidos_count' => $market,
                'orders as activos_count' => fn ($q) => $q->whereRaw(self::IS_SUPERMARKET)->where('estado', '!=', 'COMPLETO'),
            ])
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->whereLike('razon_social', "%{$search}%")
                ->orWhereLike('nombre_comercial', "%{$search}%")
                ->orWhereLike('ruc', "%{$search}%")))
            ->orderBy('razon_social')
            ->get()
            ->map(fn (Client $c) => [
                'id' => $c->id,
                'nombre' => $c->razon_social,
                'comercial' => $c->nombre_comercial,
                'distrito' => $c->distrito,
                'pedidos' => (int) $c->pedidos_count,
                'activos' => (int) $c->activos_count,
            ]);
    }

    /** Primero los pendientes, luego los completos. */
    public function orders(Client $client)
    {
        return Order::with('client')
            ->withCount($this->progressCounts())
            ->where('client_id', $client->id)
            ->whereRaw(self::IS_SUPERMARKET)
            ->orderByRaw("CASE WHEN estado = 'COMPLETO' THEN 1 ELSE 0 END")
            ->orderByDesc('fecha_pedido')
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (Order $o) => $this->summary($o));
    }
}
