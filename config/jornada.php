<?php

// Turno laboral que muestra la app móvil. Se cambia aquí o con variables de entorno.
return [
    'timezone' => env('JORNADA_ZONA', 'America/Lima'),
    'inicio' => env('JORNADA_INICIO', '07:00'),
    'fin' => env('JORNADA_FIN', '17:00'),
    'desayuno' => env('JORNADA_DESAYUNO', '08:00'),
    'almuerzo' => env('JORNADA_ALMUERZO', '13:00'),
];
