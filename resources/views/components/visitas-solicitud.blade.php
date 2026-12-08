@props(['solicitud'])
{{--
    Visitas de seguimiento en pequeño, para las tarjetas del ciudadano («Mi espacio» y «Mis solicitudes»): una casilla
    con ✓ y fecha por cada visita realizada y, mientras el seguimiento siga, la siguiente con sus fechas aproximadas
    (App\Support\FechasSeguimientoAdopcion). Solo estado y fechas: nada de lo que anota el voluntario.
    Necesita cargados seguimiento y seguimiento.visitas. No muestra nada si la adopción no se concretó.
--}}
@php
    $mostrar = $solicitud->estado === 'aceptada' && $solicitud->entregada_at;
    if ($mostrar) {
        $seguimiento = $solicitud->seguimiento;
        $realizadas = ($seguimiento?->visitas ?? collect())->where('estado', 'realizada')->sortBy('fecha_realizada')->values();
        $programada = ($seguimiento?->visitas ?? collect())->where('estado', 'programada')->sortBy('fecha_programada')->first();
        $sugeridas = \App\Support\FechasSeguimientoAdopcion::sugeridas($solicitud->entregada_at->timezone('America/La_Paz'));
        $siguiente = $realizadas->count() + 1;
        $enPausa = $seguimiento?->estado === 'activo' && $seguimiento->detenidoPorIncidencia();
        $mostrarSiguiente = $seguimiento?->estado !== 'cerrado' && ! $enPausa && isset($sugeridas[$siguiente]);
        $corta = fn ($f) => \Illuminate\Support\Carbon::parse($f)->translatedFormat('j M');
    }
@endphp
@if ($mostrar)
    <ul {{ $attributes->merge(['class' => 'grid grid-cols-1 gap-2 sm:grid-cols-2']) }} aria-label="Visitas de seguimiento">
        @foreach ($realizadas->take(2) as $i => $visita)
            <li class="flex items-center gap-2 rounded-lg bg-emerald-50 px-2.5 py-1.5 text-[13px] ring-1 ring-emerald-200">
                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white" aria-hidden="true"><svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg></span>
                <span class="min-w-0 truncate"><span class="font-semibold text-blue-950">Visita {{ $i + 1 }}</span> <span class="text-emerald-800">realizada · {{ $visita->fecha_realizada->timezone('America/La_Paz')->format('d/m/Y') }}</span></span>
            </li>
        @endforeach
        @if ($mostrarSiguiente)
            <li class="flex items-center gap-2 rounded-lg bg-slate-50 px-2.5 py-1.5 text-[13px] ring-1 ring-slate-200">
                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 border-slate-300 bg-white text-[11px] font-bold text-slate-500" aria-hidden="true">{{ $siguiente }}</span>
                <span class="min-w-0 truncate"><span class="font-semibold text-blue-950">Visita {{ $siguiente }}</span>
                    <span class="text-slate-600">
                        @if ($programada)
                            programada · {{ $programada->fecha_programada->format('d/m/Y') }}
                        @else
                            aprox. {{ $corta($sugeridas[$siguiente]['desde']) }} – {{ $corta($sugeridas[$siguiente]['hasta']) }}
                        @endif
                    </span>
                </span>
            </li>
        @endif
        @if ($enPausa)
            <li class="flex items-center gap-2 rounded-lg bg-amber-50 px-2.5 py-1.5 text-[13px] ring-1 ring-amber-200">
                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber-500 text-[11px] font-bold text-white" aria-hidden="true">❚❚</span>
                <span class="min-w-0 truncate font-semibold text-amber-900">Seguimiento en pausa</span>
            </li>
        @endif
    </ul>
@endif
