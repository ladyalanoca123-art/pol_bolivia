@use('App\Support\CuestionarioAdopcion', 'C')
@php
    // Los mensajes son informativos; nunca muestran comentarios internos ni resultados privados de evaluación.
    $mensajes = [
        'pendiente' => 'La fundación recibió tu solicitud y está revisando la información.',
        'en_espera' => 'Tu solicitud está en evaluación. La fundación se pondrá en contacto contigo para continuar el proceso.',
        'aprobada' => '¡Tu solicitud fue aprobada! La mascota quedó reservada para ti. La fundación te contactará por WhatsApp para coordinar la entrega.',
        'aceptada' => 'La adopción fue concretada y la entrega quedó registrada. ¡Gracias por darle un hogar!',
        'rechazada' => 'Esta solicitud no fue aprobada. Si necesitas orientación, puedes comunicarte con la fundación.',
        'cancelada' => 'Esta solicitud fue cancelada.',
        'cerrada' => 'La mascota encontró un hogar mediante otra solicitud. Gracias por tu interés.',
        'no_concretada' => 'La entrega no pudo concretarse. La fundación revisará los próximos pasos y se pondrá en contacto contigo.',
    ];
@endphp
<x-admin.pagina :titulo="$solicitud->mascota->nombre" seccion="Detalle de solicitud" ancho="max-w-4xl" :volver="route('solicitudes-adopcion.index')" volver-texto="Volver a mis solicitudes">
    <x-slot name="subtitulo">
        <div class="mt-2 flex flex-wrap items-center gap-2">
            <x-admin.estado de="solicitud" :valor="$solicitud->estado" />
            <span class="text-sm text-slate-500">Enviada el {{ $solicitud->created_at->format('d/m/Y H:i') }}</span>
        </div>
    </x-slot>

    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <p class="font-semibold">No se pudo completar la acción.</p>
            <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <x-admin.tarjeta>
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
            <x-foto-mascota :mascota="$solicitud->mascota" class="h-24 w-24 rounded-2xl" />
            <div class="min-w-0 flex-1 text-sm text-slate-700">
                <p class="text-sm font-semibold text-slate-600">¿Qué sigue?</p>
                <p class="mt-1 text-base text-blue-950">{{ $mensajes[$solicitud->estado] ?? 'Consulta aquí el estado actualizado de tu solicitud.' }}</p>
                @if ($solicitud->estado === 'aprobada' && $solicitud->numero_acta)
                    <p class="mt-2 text-xs text-slate-500">Número de acta: <span class="font-semibold">{{ $solicitud->numero_acta }}</span></p>
                @endif
                @if ($solicitud->estado === 'aceptada' && $solicitud->entregada_at)
                    <p class="mt-2 text-xs text-slate-500">Fecha de entrega registrada: <span class="font-semibold">{{ $solicitud->entregada_at->timezone('America/La_Paz')->format('d/m/Y') }}</span></p>
                @endif
            </div>
        </div>

        {{-- Adopción concretada: las 2 visitas de seguimiento, con sus fechas aproximadas y ✓ cuando ya se hicieron. --}}
        @if ($visitasSugeridas !== [])
            @php
                $seguimiento = $solicitud->seguimiento;
                $visitas = $seguimiento?->visitas ?? collect();
                $realizadas = $visitas->where('estado', 'realizada')->sortBy('fecha_realizada')->values();
                $programada = $visitas->where('estado', 'programada')->sortBy('fecha_programada')->first();
                $fecha = fn (string $f) => \Illuminate\Support\Carbon::parse($f)->translatedFormat('j \d\e F');
                // Detenido por una incidencia: solo se muestran las visitas hechas y un aviso de pausa.
                $enPausa = $seguimiento?->estado === 'activo' && $seguimiento->detenidoPorIncidencia();
            @endphp
            <section class="mt-6 rounded-xl border border-sky-200 bg-sky-50 p-4 sm:p-5" aria-labelledby="titulo-visitas">
                <h2 id="titulo-visitas" class="text-base font-bold text-blue-950">Visitas de seguimiento</h2>
                <p class="mt-1 text-sm text-slate-700">
                    @if ($enPausa)
                        El seguimiento está en pausa. La fundación se comunicará contigo.
                    @elseif ($seguimiento?->estado === 'cerrado')
                        ¡El seguimiento terminó! Gracias por cuidar a {{ $solicitud->mascota->nombre }}.
                    @else
                        Un voluntario de la fundación visitará a {{ $solicitud->mascota->nombre }} 2 veces y te escribirá por WhatsApp para coordinar el día.
                    @endif
                </p>
                <ul class="mt-3 space-y-2">
                    @foreach ($visitasSugeridas as $numero => $sugerida)
                        @php
                            $hecha = $realizadas->get($numero - 1);
                            $esLaSiguiente = $numero === $realizadas->count() + 1;
                        @endphp
                        @continue($enPausa && ! $hecha)
                        <li class="flex items-start gap-3 rounded-lg bg-white px-3 py-2.5 text-sm ring-1 ring-sky-100">
                            @if ($hecha)
                                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white" aria-hidden="true"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg></span>
                                <p><span class="font-semibold text-blue-950">Visita {{ $numero }}:</span> <span class="font-semibold text-emerald-700">realizada</span> el {{ $hecha->fecha_realizada->timezone('America/La_Paz')->translatedFormat('j \d\e F \d\e Y') }}.</p>
                            @else
                                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-2 border-sky-300 bg-white text-xs font-bold text-sky-800" aria-hidden="true">{{ $numero }}</span>
                                <p>
                                    <span class="font-semibold text-blue-950">Visita {{ $numero }}:</span>
                                    @if ($esLaSiguiente && $programada)
                                        programada para el <span class="font-semibold">{{ $programada->fecha_programada->translatedFormat('j \d\e F \d\e Y') }}</span>.
                                    @else
                                        aproximadamente entre el <span class="font-semibold">{{ $fecha($sugerida['desde']) }}</span> y el <span class="font-semibold">{{ $fecha($sugerida['hasta']) }}</span>
                                        <span class="text-slate-500">(unos {{ $sugerida['dias'] }} días después de la entrega)</span>.
                                    @endif
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="mt-6">
            <h2 class="sr-only">Progreso</h2>
            <x-progreso-solicitud :solicitud="$solicitud" />
        </div>

        <dl class="mt-6 grid grid-cols-1 gap-4 border-t border-slate-100 pt-5 sm:grid-cols-3">
            <x-admin.dato etiqueta="Mascota">{{ $solicitud->mascota->nombre }}</x-admin.dato>
            <x-admin.dato etiqueta="Zona aproximada">{{ $solicitud->zona_aproximada }}</x-admin.dato>
            <x-admin.dato etiqueta="Horario para la visita">{{ $solicitud->horario_preferido }}</x-admin.dato>
        </dl>

        @can('cancel', $solicitud)
            @if ($solicitud->solicitante_id === auth()->id())
                <form method="POST" action="{{ route('solicitudes-adopcion.cancel', $solicitud) }}" class="mt-6 flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:flex-row sm:items-center sm:justify-between"
                      x-data x-on:submit="if (! confirm({{ Js::from('¿Quieres cancelar esta solicitud? Esta acción no se puede deshacer.') }})) $event.preventDefault()">
                    @csrf @method('PATCH')
                    <p class="text-sm text-slate-600">Puedes cancelar mientras la solicitud siga en trámite.</p>
                    <x-admin.boton variante="peligro">Cancelar solicitud</x-admin.boton>
                </form>
            @endif
        @endcan
    </x-admin.tarjeta>

    <x-admin.tarjeta titulo="Tus respuestas">
        <div class="space-y-5">
            @foreach (C::SECCIONES as $seccion => $preguntas)
                {{-- Igual que las respuestas de la postulación: un bloque por sección, pregunta oscura y respuesta en negrita. --}}
                <section class="overflow-hidden rounded-xl border border-slate-300 border-s-[6px] border-s-blue-800">
                    <h3 class="bg-blue-50 px-4 py-2.5 text-[15px] font-bold uppercase tracking-wide text-blue-950">{{ $seccion }}</h3>
                    <dl class="divide-y divide-slate-200 border-t border-slate-200 bg-white">
                        @foreach ($preguntas as [$num, $campo, $texto, $catalogo])
                            @php $valor = C::respuestaLegible($solicitud->respuestas, $campo, $catalogo); @endphp
                            @continue($valor === null)
                            <div class="grid grid-cols-1 gap-1.5 px-4 py-3.5 sm:grid-cols-2 sm:gap-4">
                                <dt class="text-[15px] font-semibold text-slate-800"><span class="font-bold text-blue-800">{{ $num }}.</span> {{ $texto }}</dt>
                                <dd class="text-base font-medium text-slate-950">{{ $valor }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endforeach
        </div>
    </x-admin.tarjeta>
</x-admin.pagina>
