@php
    $hayFiltros = collect($filters)->filter(fn ($v) => filled($v))->isNotEmpty();
@endphp
<x-admin.pagina titulo="Seguimientos de adopción" :contador="$seguimientos->total().($seguimientos->total() === 1 ? ' seguimiento' : ' seguimientos')" seccion="Seguimientos" descripcion="Cada adopción concretada tiene su seguimiento: asigna un voluntario, revisa sus visitas e incidencias y ciérralo al terminar.">
    <x-admin.tarjeta>
        <form method="GET" action="{{ route('admin.seguimientos.index') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto]">
            <div class="sm:col-span-2 lg:col-span-1">
                <label for="buscar" class="admin-etiqueta">Buscar</label>
                <input id="buscar" name="buscar" type="search" class="admin-campo" value="{{ $filters['buscar'] ?? '' }}" placeholder="Mascota o familia">
            </div>
            {{-- El estado se elige con los botones de abajo (se conserva al buscar). --}}
            @if (filled($filters['estado'] ?? null))<input type="hidden" name="estado" value="{{ $filters['estado'] }}">@endif
            <div>
                <label for="voluntario" class="admin-etiqueta">Voluntario</label>
                <select id="voluntario" name="voluntario" class="admin-campo">
                    <option value="">Todos</option>
                    @foreach ($voluntarios as $voluntario)
                        <option value="{{ $voluntario->id }}" @selected((string) ($filters['voluntario'] ?? '') === (string) $voluntario->id)>{{ $voluntario->nombres }} {{ $voluntario->apellidos }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-3 sm:col-span-2 lg:col-span-1">
                <x-admin.boton>Buscar</x-admin.boton>
                @if ($hayFiltros)<a href="{{ route('admin.seguimientos.index') }}" class="admin-boton-borde">Limpiar</a>@endif
            </div>
        </form>
    </x-admin.tarjeta>

    {{-- Estado: botones debajo de los filtros, como en las demás listas. --}}
    @php
        $opcionesEstado = collect([
            ['Todos', null, \App\Support\IconosPestanas::LISTA],
            ['Sin asignar', 'sin_asignar', \App\Support\IconosPestanas::PERSONA],
            ['Activos', 'activo', \App\Support\IconosPestanas::SEGUIMIENTOS],
            // Con el número de los que ya tienen las 2 visitas y nada pendiente: el administrador los revisa y los cierra.
            ['Por cerrar', 'listos', 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z', count($idsListos)],
            ['Cerrados', 'cerrado', \App\Support\IconosPestanas::ARCHIVO],
        ])->map(fn ($o) => [$o[0], route('admin.seguimientos.index', array_filter([...$filters, 'estado' => $o[1]])), ($filters['estado'] ?? null) === $o[1], $o[2], $o[3] ?? null])->all();
    @endphp
    <x-admin.pestanas etiqueta="Filtrar por estado" :opciones="$opcionesEstado" />

    @if ($seguimientos->isEmpty())
        <x-admin.tarjeta>
            @if (($filters['estado'] ?? null) === 'listos' && blank($filters['buscar'] ?? null) && blank($filters['voluntario'] ?? null))
                <x-admin.vacio titulo="No hay seguimientos listos para cerrar." texto="Aparecerán aquí cuando el voluntario registre las 2 visitas y no quede ninguna incidencia pendiente." />
            @else
                <x-admin.vacio :titulo="$hayFiltros ? 'No se encontraron seguimientos.' : 'No hay seguimientos.'" :texto="$hayFiltros ? 'Prueba con otra búsqueda o quita los filtros.' : 'Se crean automáticamente al registrar la entrega de una adopción.'" />
            @endif
        </x-admin.tarjeta>
    @else
        {{-- Una fila por seguimiento (en Mascotas son tarjetas con foto grande; aquí importa leer el estado de cada caso). --}}
        <ul class="space-y-3">
            @foreach ($seguimientos as $seguimiento)
                @php
                    $mascota = $seguimiento->solicitud->mascota;
                    $foto = $mascota->fotos->firstWhere('es_principal', true) ?? $mascota->fotos->first();
                    $sinVoluntario = $seguimiento->estado === 'sin_asignar';
                    $listoParaCerrar = in_array($seguimiento->id, $idsListos, true);
                    $pendientes = $seguimiento->incidencias_pendientes_count;
                    $icono = 'h-5 w-5 shrink-0 text-slate-500';
                @endphp
                {{-- Columnas fijas: foto · mascota y familia · voluntario, visitas e incidencias · botones (apilados a la derecha). --}}
                <li class="grid grid-cols-1 items-center gap-4 rounded-2xl border p-3 shadow-sm transition hover:shadow-md sm:grid-cols-[8rem_minmax(0,1fr)] lg:grid-cols-[8rem_minmax(0,1fr)_minmax(0,1fr)_13rem] {{ $sinVoluntario ? 'border-slate-200 border-s-[6px] border-s-amber-400 bg-white' : ($listoParaCerrar ? 'border-emerald-200 border-s-[6px] border-s-emerald-500 bg-emerald-50/40' : 'border-slate-200 bg-white hover:border-blue-200') }}">
                    <a href="{{ route('admin.seguimientos.show', $seguimiento) }}" class="block shrink-0" tabindex="-1" aria-hidden="true">
                        @if ($foto)
                            <img src="{{ $foto->url_miniatura }}" alt="" class="aspect-[4/3] w-full rounded-xl bg-slate-100 object-cover sm:h-24 sm:w-32">
                        @else
                            <span class="flex aspect-[4/3] w-full items-center justify-center rounded-xl bg-slate-100 text-4xl sm:h-24 sm:w-32">{{ $mascota->especie === 'gato' ? '🐱' : '🐶' }}</span>
                        @endif
                    </a>

                    {{-- Mascota y familia --}}
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('admin.seguimientos.show', $seguimiento) }}" class="text-lg font-bold text-blue-950 hover:underline">{{ $mascota->nombre }}</a>
                            <x-admin.estado de="seguimiento" :valor="$seguimiento->estado" />
                            @if ($seguimiento->estado === 'activo' && $seguimiento->detenidoPorIncidencia())<span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-[13px] font-semibold text-red-800 ring-1 ring-red-300">Detenido por incidencia</span>@endif
                            @if ($listoParaCerrar)<x-admin.insignia tono="verde">Listo para cerrar</x-admin.insignia>@endif
                        </div>
                        <p class="mt-1 flex items-center gap-2 text-sm text-slate-700">
                            <svg class="{{ $icono }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0" /></svg>
                            <span class="min-w-0">Familia: {{ $seguimiento->solicitud->solicitante->nombres }} {{ $seguimiento->solicitud->solicitante->apellidos }}</span>
                        </p>
                        @if ($seguimiento->solicitud->entregada_at)
                            <p class="mt-0.5 flex items-center gap-2 text-sm text-slate-700">
                                <svg class="{{ $icono }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3v3m10-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Z" /></svg>
                                Entrega: {{ $seguimiento->solicitud->entregada_at->timezone('America/La_Paz')->format('d/m/Y') }}
                            </p>
                        @endif
                    </div>

                    {{-- Voluntario, visitas e incidencias --}}
                    <div class="min-w-0 space-y-1 text-sm text-slate-700 sm:col-start-2 lg:col-start-auto">
                        <p class="flex items-center gap-2">
                            <svg class="{{ $icono }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0" /></svg>
                            <span class="min-w-0">Voluntario:
                                @if ($seguimiento->voluntario)
                                    {{ $seguimiento->voluntario->nombres }} {{ $seguimiento->voluntario->apellidos }}
                                @else
                                    <span class="font-semibold text-amber-800">Sin asignar</span>
                                @endif
                            </span>
                        </p>
                        <p class="flex items-center gap-2">
                            <svg class="{{ $icono }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3v3m10-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Z" /></svg>
                            Visitas: {{ $seguimiento->visitas_count }}
                        </p>
                        <p class="flex items-center gap-2">
                            <svg class="{{ $icono }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4 6v6c0 4.5 3.4 8 8 9 4.6-1 8-4.5 8-9V6l-8-3Z" /></svg>
                            Incidencias:
                            @if ($pendientes > 0)
                                <span class="whitespace-nowrap rounded-full bg-red-100 px-2 py-0.5 text-[13px] font-semibold text-red-800">{{ $pendientes }} {{ $pendientes === 1 ? 'pendiente' : 'pendientes' }}</span>
                            @else
                                <span class="whitespace-nowrap rounded-full bg-emerald-100 px-2 py-0.5 text-[13px] font-semibold text-emerald-800">Sin pendientes</span>
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-col gap-2 sm:col-span-2 sm:flex-row sm:justify-end lg:col-span-1 lg:flex-col lg:justify-center">
                        @if ($sinVoluntario)
                            <x-admin.boton variante="destacado" class="w-full sm:w-auto lg:w-full" :href="route('admin.seguimientos.show', $seguimiento)">Asignar voluntario</x-admin.boton>
                        @elseif ($listoParaCerrar)
                            {{-- Listo: el administrador puede cerrarlo desde aquí (o revisarlo antes con «Ver detalle»). --}}
                            <form method="POST" action="{{ route('admin.seguimientos.close', $seguimiento) }}" class="w-full sm:w-auto lg:w-full">@csrf @method('PATCH')
                                <x-admin.boton variante="exito" class="w-full sm:w-auto lg:w-full" x-data
                                    x-on:click="if (! confirm(@js('¿Cerrar el seguimiento de '.$mascota->nombre.'? Ya tiene las 2 visitas y nada pendiente. La adopción quedará completa.'))) $event.preventDefault()">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg>
                                    Cerrar seguimiento<span class="sr-only"> de {{ $mascota->nombre }}</span>
                                </x-admin.boton>
                            </form>
                            <x-admin.boton variante="secundario" class="w-full sm:w-auto lg:w-full" :href="route('admin.seguimientos.show', $seguimiento)">Ver detalle<span class="sr-only"> de {{ $mascota->nombre }}</span></x-admin.boton>
                        @else
                            <x-admin.boton variante="secundario" class="w-full sm:w-auto lg:w-full" :href="route('admin.seguimientos.show', $seguimiento)">Ver detalle<span class="sr-only"> de {{ $mascota->nombre }}</span></x-admin.boton>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($seguimientos->hasPages())<div>{{ $seguimientos->links() }}</div>@endif
    @endif
</x-admin.pagina>
