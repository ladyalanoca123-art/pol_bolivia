<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Historial de adopción · {{ $solicitud->mascota->nombre }}</title>
    {{-- Para Dompdf (HistorialAdopcionController::pdf): tablas y CSS simple, sin recursos externos ni scripts. --}}
    <style>
        @page { margin: 16mm 15mm 16mm 15mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #1e293b; }
        .membrete { width: 100%; border-collapse: collapse; border-bottom: 1.5pt solid #172554; margin-bottom: 8pt; }
        .membrete td { vertical-align: bottom; padding: 0 0 6pt 0; }
        .membrete .logo { width: 120px; }
        h1 { font-size: 15pt; color: #172554; margin: 0; text-align: right; }
        .meta { color: #475569; margin: 1pt 0; text-align: right; font-size: 8.5pt; }
        h2 { font-size: 11pt; color: #172554; margin: 12pt 0 4pt 0; }
        table { width: 100%; border-collapse: collapse; }
        .datos td { padding: 3pt 5pt; border-bottom: 0.5pt solid #e2e8f0; vertical-align: top; }
        .datos td.etiqueta { width: 32%; color: #475569; }
        .eventos th { background: #172554; color: #ffffff; text-align: left; padding: 3pt 5pt; font-size: 8pt; }
        .eventos td { padding: 4pt 5pt; border-bottom: 0.5pt solid #e2e8f0; vertical-align: top; }
        .eventos td.fecha { width: 24%; white-space: nowrap; color: #475569; }
        .titulo { font-weight: bold; color: #172554; }
        .detalle { color: #334155; margin-top: 1pt; }
        .quien { color: #64748b; font-size: 8pt; margin-top: 1pt; }
        .vacio { color: #64748b; }
        .pie { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 7pt; color: #94a3b8; text-align: center; }
    </style>
</head>
<body>
    @php
        $mascota = $solicitud->mascota;
        $seguimiento = $solicitud->seguimiento;
        $fechaAdopcion = $solicitud->entregada_at ?? $solicitud->resuelta_at;
        $estadosSeguimiento = ['sin_asignar' => 'Sin voluntario', 'activo' => 'Activo', 'cerrado' => 'Cerrado'];
        $porEtapa = $eventos->groupBy('etapa');
        $generado = now()->format('d/m/Y H:i');
    @endphp

    <div class="pie">Historial de adopción POL-Bolivia · Generado el {{ $generado }} (hora de Bolivia) · Documento de uso interno</div>

    <table class="membrete">
        <tr>
            <td><img class="logo" src="{{ $logo ?? '' }}" alt="POL-Bolivia"></td>
            <td>
                <h1>Historial de adopción</h1>
                <p class="meta"><strong>{{ $mascota->nombre }}</strong>@if ($solicitud->numero_acta) · Acta {{ $solicitud->numero_acta }}@endif</p>
                <p class="meta"><strong>Generado:</strong> {{ $generado }} (hora de Bolivia)</p>
            </td>
        </tr>
    </table>

    <h2>Datos de la adopción</h2>
    <table class="datos">
        <tr><td class="etiqueta">Mascota</td><td>{{ $mascota->nombre }} ({{ $mascota->especie === 'gato' ? 'gato' : 'perro' }})</td></tr>
        <tr><td class="etiqueta">Familia adoptante</td><td>{{ trim($solicitud->solicitante->nombres.' '.$solicitud->solicitante->apellidos) }}</td></tr>
        <tr><td class="etiqueta">Fecha de adopción</td><td>{{ $fechaAdopcion ? $fechaAdopcion->format('d/m/Y') : '—' }}</td></tr>
        <tr><td class="etiqueta">Acta de compromiso</td><td>{{ $solicitud->numero_acta ?? '—' }}</td></tr>
        <tr><td class="etiqueta">Voluntario del seguimiento</td><td>{{ $seguimiento?->voluntario ? trim($seguimiento->voluntario->nombres.' '.$seguimiento->voluntario->apellidos) : 'Sin asignar' }}</td></tr>
        <tr><td class="etiqueta">Estado del seguimiento</td><td>{{ $seguimiento?->terminoEnDevolucion() ? 'Cerrado · Devolución a la fundación' : ($estadosSeguimiento[$seguimiento?->estado] ?? 'Sin seguimiento') }}</td></tr>
    </table>

    @foreach ($etapas as $clave => $nombreEtapa)
        <h2>{{ $loop->iteration }}. {{ $nombreEtapa }}</h2>
        @if (($porEtapa[$clave] ?? collect())->isEmpty())
            <p class="vacio">{{ $clave === 'seguimiento' ? 'Todavía no hay registros del seguimiento.' : 'Sin registros.' }}</p>
        @else
            <table class="eventos">
                <thead><tr><th>Fecha</th><th>Qué pasó</th></tr></thead>
                <tbody>
                    @foreach ($porEtapa[$clave] as $e)
                        <tr>
                            <td class="fecha">{{ $e['fecha']->format('d/m/Y') }}@unless ($e['soloFecha']) {{ $e['fecha']->format('H:i') }}@endunless</td>
                            <td>
                                <div class="titulo">{{ $e['titulo'] }}</div>
                                @if ($e['detalle'])<div class="detalle">{!! nl2br(e($e['detalle'])) !!}</div>@endif
                                @if ($e['responsable'])<div class="quien">Por: {{ $e['responsable'] }}</div>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
</body>
</html>
