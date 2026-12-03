{{--
    Solicitudes de adopción de cada mascota (ReporteAdministrador::solicitudesPorMascota), con quiénes las enviaron.
    Sin período: todas (histórico), con todas las mascotas. Con período: solo las mascotas que recibieron solicitudes
    en él y solo esas solicitudes. De la más solicitada a la menos.
--}}
@php
    $estadosMascota = ['disponible' => 'Disponible', 'reservada' => 'Reservada', 'adoptada' => 'Adoptada'];
    $conSolicitudes = collect($solicitudesPorMascota)->where('total', '>', 0);
    // Con período solo se listan las que recibieron solicitudes en él.
    $filas = $conPeriodo ? $conSolicitudes->values() : collect($solicitudesPorMascota);
    $totalSolicitudes = $conSolicitudes->sum('total');
@endphp
<details class="group {{ $tarjeta }} p-4 sm:p-5" id="solicitudes-por-mascota" @if ($conPeriodo) open @endif>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400">
        <span>
            <span class="block text-base font-semibold text-blue-950">{{ $conPeriodo ? 'Solicitudes recibidas en el período, por mascota' : 'Solicitudes por mascota' }}</span>
            <span class="block text-[13px] text-slate-500">
                @if ($conPeriodo)
                    {{ $totalSolicitudes }} {{ $totalSolicitudes === 1 ? 'solicitud' : 'solicitudes' }} para {{ $conSolicitudes->count() }} {{ $conSolicitudes->count() === 1 ? 'mascota' : 'mascotas' }} · {{ $periodoReporte->rango() }}
                @else
                    {{ $conSolicitudes->count() }} de {{ count($solicitudesPorMascota) }} mascotas recibieron al menos una solicitud
                @endif
            </span>
        </span>
        <span class="shrink-0 text-sm font-semibold text-blue-800"><span class="group-open:hidden">Ver ▾</span><span class="hidden group-open:inline">Ocultar ▴</span></span>
    </summary>
    @if ($filas->isEmpty())
        <p class="mt-4 {{ $vacio }}">{{ $conPeriodo ? 'Ninguna mascota recibió solicitudes en este período.' : 'Todavía no hay mascotas registradas.' }}</p>
    @else
        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full text-sm">
                <caption class="sr-only">Solicitudes de adopción de cada mascota y quiénes las enviaron</caption>
                <thead>
                    <tr class="border-b border-slate-200 text-left text-[13px] text-slate-600">
                        <th scope="col" class="py-2 pe-3 font-semibold">Mascota</th>
                        <th scope="col" class="px-3 py-2 font-semibold">Estado</th>
                        <th scope="col" class="px-3 py-2 text-right font-semibold">Solicitudes</th>
                        <th scope="col" class="px-3 py-2 text-right font-semibold">En curso</th>
                        <th scope="col" class="px-3 py-2 text-right font-semibold">Concretada</th>
                        <th scope="col" class="px-3 py-2 text-right font-semibold">Sin adopción</th>
                        <th scope="col" class="ps-3 py-2 font-semibold">Quiénes la solicitaron</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($filas as $m)
                        <tr class="border-b border-slate-200 align-top last:border-0">
                            <th scope="row" class="py-2 pe-3 text-left font-semibold text-blue-950">
                                <a href="{{ route('admin.reportes.mascota', [$m['id'], ...$parametrosExportacion]) }}" class="hover:underline">{{ $m['nombre'] }}</a>
                                <span class="font-normal text-slate-500">· {{ $m['especie'] === 'gato' ? 'Gato' : 'Perro' }}</span>
                            </th>
                            <td class="px-3 py-2 text-slate-700">{{ $estadosMascota[$m['estado']] ?? $m['estado'] }}</td>
                            <td class="px-3 py-2 text-right font-semibold {{ $m['total'] > 0 ? 'text-blue-950' : 'text-slate-400' }}">{{ $m['total'] }}</td>
                            <td class="px-3 py-2 text-right {{ $m['en_curso'] > 0 ? 'text-blue-950' : 'text-slate-400' }}">{{ $m['en_curso'] }}</td>
                            <td class="px-3 py-2 text-right {{ $m['concretadas'] > 0 ? 'text-emerald-700 font-semibold' : 'text-slate-400' }}">{{ $m['concretadas'] }}</td>
                            <td class="px-3 py-2 text-right {{ $m['sin_adopcion'] > 0 ? 'text-blue-950' : 'text-slate-400' }}">{{ $m['sin_adopcion'] }}</td>
                            <td class="ps-3 py-2 text-[13px] text-slate-700">
                                @forelse ($m['solicitantes'] as $p)
                                    <span class="block">{{ $p['nombre'] }} <span class="text-slate-500">({{ mb_strtolower(\App\Models\SolicitudAdopcion::ESTADOS_LEGIBLES[$p['estado']] ?? $p['estado']) }}, {{ $p['fecha'] }})</span></span>
                                @empty
                                    <span class="text-slate-400">—</span>
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs text-slate-500">
            {{ $conPeriodo ? 'Solo las solicitudes recibidas en el período. ' : '' }}El estado es el actual de cada solicitud. En curso: recibida, en evaluación o reservada. Sin adopción: rechazada, cancelada, entrega no concretada o cerrada porque la mascota se adoptó con otra familia.
        </p>
    @endif
</details>
