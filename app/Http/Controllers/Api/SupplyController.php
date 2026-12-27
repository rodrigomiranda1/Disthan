<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Caja;
use App\Models\Label;
use App\Models\Precinto;
use App\Models\Sticker;
use Illuminate\Http\Request;

class SupplyController extends Controller
{
    public const TYPES = [
        'etiquetas' => Label::class,
        'cajas' => Caja::class,
        'precintos' => Precinto::class,
        'stickers' => Sticker::class,
    ];

    public function index(Request $request, string $type)
    {
        $search = trim((string) $request->query('search', ''));

        return self::TYPES[$type]::where('activo', true)
            ->when($search !== '', fn ($q) => $q->whereLike('nombre', "%{$search}%"))
            ->orderBy('nombre')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'nombre' => $s->nombre,
                // Lo que distingue a cada uno: idioma, formato, tipo o color.
                'detalle' => collect([$s->idioma, $s->formato, $s->tipo, $s->color])->filter()->implode(' · '),
                'stock' => (float) $s->stock_actual,
                'stock_minimo' => (float) $s->stock_minimo,
            ]);
    }
}
