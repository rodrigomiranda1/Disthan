<?php

namespace App\Http\Controllers\Api;

use App\Models\Order;

/** Datos comunes de un pedido para la app. */
trait OrderSummary
{
    /** Avance como en la web: líneas con estado_item COMPLETO sobre el total. */
    private function progressCounts(): array
    {
        return ['details', 'details as completos_count' => fn ($q) => $q->where('estado_item', 'COMPLETO')];
    }

    private function summary(Order $o): array
    {
        $total = (int) $o->details_count;
        $done = (int) $o->completos_count;

        return [
            'id' => $o->id,
            'numero' => $o->numero_orden,
            'cliente' => $o->client?->razon_social,
            'tipo' => $o->tipo_orden,
            'estado' => $o->estado,
            'fecha_pedido' => $o->fecha_pedido,
            'fecha_entrega' => $o->fecha_entrega,
            'fecha_cierre' => $o->fecha_cierre,
            'factura' => $o->factura_asociada,
            'guia' => $o->guia_asociada,
            'productos' => $total,
            'completos' => $done,
            'avance' => $total > 0 ? (int) round($done / $total * 100) : 0,
            'total' => (float) $o->total,
        ];
    }
}
