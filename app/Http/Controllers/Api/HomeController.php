<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        // La fecha la manda el celular para no depender de la zona horaria del servidor.
        $data = $request->validate(['desde' => 'required|date_format:Y-m-d']);
        $from = $data['desde'];
        $to = Carbon::parse($from)->addDays(6)->toDateString();

        $alerts = collect(Product::where('activo', true)
            ->where(fn ($q) => $q->where('stock', '<=', 0)->orWhereColumn('stock', '<=', 'stock_minimo'))
            ->get(['id', 'nombre', 'stock'])
            ->map(fn ($p) => ['clave' => "producto:{$p->id}", 'nombre' => $p->nombre, 'stock' => (float) $p->stock]));

        foreach (SupplyController::TYPES as $type => $model) {
            $alerts = $alerts->concat($model::where('activo', true)
                ->where(fn ($q) => $q->where('stock_actual', '<=', 0)->orWhereColumn('stock_actual', '<=', 'stock_minimo'))
                ->get(['id', 'nombre', 'stock_actual'])
                ->map(fn ($s) => ['clave' => "{$type}:{$s->id}", 'nombre' => $s->nombre, 'stock' => (float) $s->stock_actual]));
        }

        return [
            'workday' => [
                'server_time' => Carbon::now(config('jornada.timezone', 'America/Lima'))->format('Y-m-d\\TH:i:s.vP'),
                'timezone' => config('jornada.timezone', 'America/Lima'),
                'start_time' => config('jornada.inicio', '07:00'),
                'end_time' => config('jornada.fin', '17:00'),
                'breakfast_time' => config('jornada.desayuno', '08:00'),
                'lunch_time' => config('jornada.almuerzo', '13:00'),
            ],
            'pedidos_activos' => Order::where('estado', '!=', 'COMPLETO')->count(),
            'total_alertas' => $alerts->count(),
            // Permiten a la app distinguir lo nuevo de lo ya visto.
            'claves_alertas' => $alerts->pluck('clave')->values(),
            'ultimo_pedido' => (int) Order::max('id'),
            'alertas' => $alerts->sortBy('stock')->take(4)->values(),
            'entregas' => Order::with('client')
                ->whereDate('fecha_entrega', '>=', $from)
                ->whereDate('fecha_entrega', '<=', $to)
                ->orderBy('fecha_entrega')
                ->get()
                ->map(fn (Order $o) => [
                    'id' => $o->id,
                    'numero' => $o->numero_orden,
                    'cliente' => $o->client?->razon_social,
                    'estado' => $o->estado,
                    'fecha' => substr((string) $o->fecha_entrega, 0, 10),
                ]),
        ];
    }
}
