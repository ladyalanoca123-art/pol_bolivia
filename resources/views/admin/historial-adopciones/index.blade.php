{{--
    Historial de adopciones: una fila por adopción concretada, de la más reciente a la más antigua.
    Datos: App\Http\Controllers\Admin\HistorialAdopcionController::index.
--}}
@php
    $estadosSeguimiento = ['sin_asignar' => ['Seguimiento sin voluntario', 'ambar'], 'activo' => ['Seguimiento activo', 'azul'], 'cerrado' => ['Seguimiento cerrado', 'verde']];
@endphp
<x-admin.pagina titulo="Historial de adopciones" seccion="Adopciones"
    :contador="$adopciones->total().($adopciones->total() === 1 ? ' adopción completa' : ' adopciones completas')"
    descripcion="Adopciones completas (con el seguimiento cerrado tras las 2 visitas) y su historia de principio a fin: la solicitud, la evaluación, la entrega, las visitas y las incidencias.">
    <x-admin.tarjeta>
        <form method="GET" action="{{ route('admin.historial-adopciones.index') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex-1">
                <label for="buscar" class="admin-etiqueta">Buscar</label>
                <input id="buscar" name="buscar" type="search" class="admin-campo" value="{{ $buscar }}" placeholder="Mascota, familia o N.º de acta">
            </div>
            <div class="flex items-end gap-3">
                <x-admin.boton>Buscar</x-admin.boton>
                @if ($buscar !== '')<a href="{{ route('admin.historial-adopciones.index') }}" class="admin-boton-borde">Limpiar</a>@endif
            </div>
        </form>
    </x-admin.tarjeta>

    @if ($adopciones->isEmpty())
        <x-admin.tarjeta>
            <x-admin.vacio :titulo="$buscar !== '' ? 'No se encontraron adopciones.' : 'Todavía no hay adopciones completas.'"
                :texto="$buscar !== '' ? 'Prueba con otra búsqueda.' : 'Aparecerán aquí cuando se cierre el seguimiento de una adopción (después de las 2 visitas).'" />
        </x-admin.tarjeta>
    @else
        <ul class="space-y-3">
            @foreach ($adopciones as $adopcion)
                @php
                    $mascota = $adopcion->mascota;
                    $foto = $mascota->fotos->firstWhere('es_principal', true) ?? $mascota->fotos->first();
                    $fecha = $adopcion->entregada_at ?? $adopcion->resuelta_at;
                    [$textoSeguimiento, $tonoSeguimiento] = $estadosSeguimiento[$adopcion->seguimiento?->estado] ?? ['Sin seguimiento', 'gris'];
                @endphp
                <li class="flex flex-col gap-4 rounded-2xl border border-s-[6px] border-slate-200 border-s-emerald-500 bg-white p-3 shadow-sm transition hover:shadow-md sm:flex-row sm:items-center">
                    <a href="{{ route('admin.historial-adopciones.show', $adopcion) }}" class="block shrink-0" tabindex="-1" aria-hidden="true">
                        @if ($foto)
                            <img src="{{ $foto->url_miniatura }}" alt="" class="aspect-[4/3] w-full rounded-xl bg-slate-100 object-cover sm:h-20 sm:w-28">
                        @else
                            <span class="flex aspect-[4/3] w-full items-center justify-center rounded-xl bg-slate-100 text-3xl sm:h-20 sm:w-28">{{ $mascota->especie === 'gato' ? '🐱' : '🐶' }}</span>
                        @endif
                    </a>
                    <div class="min-w-0 flex-1">
                        <p class="text-base font-semibold text-blue-950">{{ $mascota->nombre }} <span class="font-normal text-slate-500">con</span> {{ trim($adopcion->solicitante->nombres.' '.$adopcion->solicitante->apellidos) }}</p>
                        <p class="mt-0.5 text-[13px] text-slate-600">
                            Adoptada el {{ $fecha ? $fecha->translatedFormat('j \d\e F \d\e Y') : '—' }}
                            @if ($adopcion->numero_acta) · Acta {{ $adopcion->numero_acta }} @endif
                            @if ($adopcion->seguimiento?->voluntario) · Voluntario: {{ trim($adopcion->seguimiento->voluntario->nombres.' '.$adopcion->seguimiento->voluntario->apellidos) }} @endif
                        </p>
                        <div class="mt-2"><x-admin.insignia :tono="$tonoSeguimiento">{{ $textoSeguimiento }}</x-admin.insignia></div>
                    </div>
                    <a href="{{ route('admin.historial-adopciones.show', $adopcion) }}" class="admin-boton-borde shrink-0">Ver historial<span class="sr-only"> de {{ $mascota->nombre }}</span></a>
                </li>
            @endforeach
        </ul>
        @if ($adopciones->hasPages())<div>{{ $adopciones->links() }}</div>@endif
    @endif
</x-admin.pagina>
