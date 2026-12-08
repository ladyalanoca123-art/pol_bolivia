{{--
    Historial de una adopción concretada: línea de tiempo de todo lo que pasó, agrupada por etapa.
    Datos: App\Http\Controllers\Admin\HistorialAdopcionController::show (eventos de App\Services\HistorialAdopcion).
--}}
@php
    $mascota = $solicitud->mascota;
    $familia = trim($solicitud->solicitante->nombres.' '.$solicitud->solicitante->apellidos);
    $foto = $mascota->fotos->firstWhere('es_principal', true) ?? $mascota->fotos->first();
    $seguimiento = $solicitud->seguimiento;
    $fechaAdopcion = $solicitud->entregada_at ?? $solicitud->resuelta_at;
    $estadosSeguimiento = ['sin_asignar' => ['Sin voluntario', 'ambar'], 'activo' => ['Activo', 'azul'], 'cerrado' => ['Cerrado', 'verde']];
    [$textoSeguimiento, $tonoSeguimiento] = $seguimiento?->terminoEnDevolucion() ? ['Cerrado · Devolución a la fundación', 'ambar'] : ($estadosSeguimiento[$seguimiento?->estado] ?? ['Sin seguimiento', 'gris']);
    $puntos = ['azul' => 'bg-blue-600', 'indigo' => 'bg-indigo-600', 'verde' => 'bg-emerald-600', 'ambar' => 'bg-amber-500', 'rojo' => 'bg-red-600', 'gris' => 'bg-slate-400'];
    $porEtapa = $eventos->groupBy('etapa');
@endphp
<x-admin.pagina :titulo="($seguimiento?->terminoEnDevolucion() ? 'Historial de la devolución de ' : 'Historial de la adopción de ').$mascota->nombre" seccion="Historial de adopciones" ancho="max-w-5xl"
    :volver="$seguimiento?->terminoEnDevolucion() ? route('admin.seguimientos.show', $seguimiento) : route('admin.historial-adopciones.index')"
    :volver-texto="$seguimiento?->terminoEnDevolucion() ? 'Volver al seguimiento' : 'Volver al historial de adopciones'">
    <x-slot name="acciones">
        <a href="{{ route('admin.historial-adopciones.pdf', $solicitud) }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-red-700 px-5 text-sm font-semibold text-white hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2">
            <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M12 11v6"/><path d="m9 14 3 3 3-3"/></svg>
            Descargar PDF
        </a>
    </x-slot>

    {{-- Resumen de la adopción --}}
    <x-admin.tarjeta>
        <div class="flex flex-col gap-5 sm:flex-row">
            @if ($foto)
                <img src="{{ $foto->url_miniatura }}" alt="Foto de {{ $mascota->nombre }}" class="aspect-[4/3] w-full rounded-xl bg-slate-100 object-cover sm:w-48">
            @else
                <span class="flex aspect-[4/3] w-full items-center justify-center rounded-xl bg-slate-100 text-5xl sm:w-48" aria-hidden="true">{{ $mascota->especie === 'gato' ? '🐱' : '🐶' }}</span>
            @endif
            <dl class="grid flex-1 grid-cols-1 gap-4 sm:grid-cols-2">
                <x-admin.dato etiqueta="Mascota"><a href="{{ route('admin.mascotas.show', $mascota) }}" class="font-semibold text-blue-800 hover:underline">{{ $mascota->nombre }}</a> ({{ $mascota->especie === 'gato' ? 'gato' : 'perro' }})</x-admin.dato>
                <x-admin.dato etiqueta="Familia adoptante">{{ $familia }}</x-admin.dato>
                <x-admin.dato etiqueta="Fecha de adopción">{{ $fechaAdopcion ? $fechaAdopcion->translatedFormat('j \d\e F \d\e Y') : '—' }}</x-admin.dato>
                <x-admin.dato etiqueta="Acta de compromiso">{{ $solicitud->numero_acta ?? '—' }}</x-admin.dato>
                <x-admin.dato etiqueta="Voluntario del seguimiento">{{ $seguimiento?->voluntario ? trim($seguimiento->voluntario->nombres.' '.$seguimiento->voluntario->apellidos) : 'Sin asignar' }}</x-admin.dato>
                <x-admin.dato etiqueta="Seguimiento"><x-admin.insignia :tono="$tonoSeguimiento">{{ $textoSeguimiento }}</x-admin.insignia></x-admin.dato>
            </dl>
        </div>
        <div class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
            <a href="{{ route('admin.solicitudes-adopcion.show', $solicitud) }}" class="admin-boton-borde">Ver la solicitud</a>
            @if ($seguimiento)<a href="{{ route('admin.seguimientos.show', $seguimiento) }}" class="admin-boton-borde">Ver el seguimiento</a>@endif
        </div>
    </x-admin.tarjeta>

    {{-- Línea de tiempo por etapa --}}
    @foreach ($etapas as $clave => $nombreEtapa)
        <x-admin.tarjeta :titulo="($loop->iteration).'. '.$nombreEtapa">
            @if (($porEtapa[$clave] ?? collect())->isEmpty())
                <p class="text-sm text-slate-500">{{ $clave === 'seguimiento' ? 'Todavía no hay registros del seguimiento.' : 'Sin registros.' }}</p>
            @else
                <ol class="relative ms-2 border-s-2 border-slate-200">
                    @foreach ($porEtapa[$clave] as $e)
                        <li class="relative pb-5 ps-6 last:pb-0">
                            <span class="absolute -start-[9px] top-1 h-4 w-4 rounded-full ring-4 ring-white {{ $puntos[$e['tono']] ?? $puntos['gris'] }}" aria-hidden="true"></span>
                            <p class="text-[13px] font-medium text-slate-500">
                                <time datetime="{{ $e['fecha']->toIso8601String() }}">{{ $e['fecha']->translatedFormat('j \d\e F \d\e Y') }}@unless ($e['soloFecha']), {{ $e['fecha']->format('H:i') }}@endunless</time>
                            </p>
                            <p class="text-[15px] font-semibold text-blue-950">{{ $e['titulo'] }}</p>
                            @if ($e['detalle'])<p class="mt-0.5 whitespace-pre-line text-sm text-slate-700">{{ $e['detalle'] }}</p>@endif
                            @if ($e['responsable'])<p class="mt-0.5 text-[13px] text-slate-500">Por: {{ $e['responsable'] }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.tarjeta>
    @endforeach

    <p class="pb-4 text-xs text-slate-500">El historial se arma con los datos de la solicitud, el seguimiento y la Auditoría del sistema. Las horas están en hora de Bolivia.</p>
</x-admin.pagina>
