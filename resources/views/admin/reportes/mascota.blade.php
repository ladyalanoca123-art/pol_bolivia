{{--
    Reportes › Mascotas › Ver: fotos de la mascota y todas las solicitudes de adopción que recibió, con el ciudadano
    que la pidió, la fecha, el estado y la revisión automática. Datos: ReporteController::mascota. Solo lectura.
--}}
@php
    $principal = $mascota->fotos->firstWhere('es_principal', true) ?? $mascota->fotos->first();
    $enCurso = $solicitudes->whereIn('estado', ['pendiente', 'en_espera', 'aprobada'])->count();
    $concretadas = $solicitudes->where('estado', 'aceptada')->count();
    $sinAdopcion = $solicitudes->whereIn('estado', ['rechazada', 'cancelada', 'cerrada', 'no_concretada'])->count();
    $total = $solicitudes->count();
    $alertas = ['verde' => ['Sin observaciones', 'verde'], 'amarillo' => ['Requiere revisión', 'ambar'], 'rojo' => ['Condición incompatible', 'rojo']];
@endphp
<x-admin.pagina :titulo="$mascota->nombre" seccion="Reporte de mascota" ancho="max-w-5xl"
    :volver="$volver" volver-texto="Volver a reportes de mascotas">
    <x-admin.tarjeta>
        <div class="flex flex-col gap-5 md:flex-row">
            <div class="shrink-0 md:w-64">
                @if ($principal)
                    {{-- Solo la foto principal: las demás están en la ficha completa de la mascota. --}}
                    <img src="{{ Storage::disk('public')->url($principal->url) }}" alt="Foto de {{ $mascota->nombre }}" class="h-56 w-full rounded-xl bg-slate-100 object-cover md:w-64">
                @else
                    <span class="flex h-56 w-full items-center justify-center rounded-xl bg-slate-100 text-6xl md:w-64" aria-hidden="true">{{ $mascota->especie === 'gato' ? '🐱' : '🐶' }}</span>
                @endif
            </div>
            <div class="min-w-0 flex-1 space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <x-admin.estado de="mascota" :valor="$mascota->estado" />
                    <span class="text-sm text-slate-600">{{ $mascota->especie === 'gato' ? 'Gato' : 'Perro' }} · {{ $mascota->sexo }} · {{ $mascota->edad_formateada }}</span>
                </div>
                {{-- Resumen de sus solicitudes --}}
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ([['Solicitudes', $total, 'text-blue-950'], ['En curso', $enCurso, 'text-blue-700'], ['Concretada', $concretadas, 'text-emerald-700'], ['Sin adopción', $sinAdopcion, 'text-slate-600']] as [$etiqueta, $valor, $color])
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            <dt class="text-[13px] text-slate-600">{{ $etiqueta }}</dt>
                            <dd class="text-2xl font-bold {{ $valor > 0 ? $color : 'text-slate-400' }}">{{ $valor }}</dd>
                        </div>
                    @endforeach
                </dl>
                <a href="{{ route('admin.mascotas.show', $mascota) }}" class="admin-boton-borde">Ver la ficha completa de la mascota</a>
            </div>
        </div>
    </x-admin.tarjeta>

    <x-admin.tarjeta :titulo="'Quiénes la solicitaron ('.$total.')'">
        @if ($solicitudes->isEmpty())
            <x-admin.vacio titulo="Esta mascota todavía no recibió solicitudes de adopción." />
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($solicitudes as $s)
                    @php [$alertaTexto, $alertaTono] = $alertas[$s->nivel_alerta] ?? ['Sin revisión', 'gris']; @endphp
                    <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:gap-4">
                        <div class="min-w-0 flex-1">
                            <p class="text-[15px] font-semibold text-blue-950">{{ $s->solicitante ? trim($s->solicitante->nombres.' '.$s->solicitante->apellidos) : 'Usuario eliminado' }}</p>
                            <p class="text-[13px] text-slate-600">
                                Solicitó el {{ $s->created_at->translatedFormat('j \d\e F \d\e Y') }}
                                @if ($s->numero_acta) · Acta {{ $s->numero_acta }} @endif
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <x-admin.estado de="solicitud" :valor="$s->estado" />
                            <x-admin.insignia :tono="$alertaTono">{{ $alertaTexto }}</x-admin.insignia>
                            <a href="{{ route('admin.solicitudes-adopcion.show', $s) }}" class="admin-boton-borde !min-h-9 !px-3">Ver solicitud<span class="sr-only"> de {{ $s->solicitante?->nombres }}</span></a>
                            @if ($s->adopcionCompleta())
                                <a href="{{ route('admin.historial-adopciones.show', $s) }}" class="admin-boton-borde !min-h-9 !px-3">Historial</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-admin.tarjeta>
</x-admin.pagina>
