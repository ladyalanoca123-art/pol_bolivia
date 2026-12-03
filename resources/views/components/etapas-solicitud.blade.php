@props(['solicitud'])
{{--
    Barra de las 4 etapas de una solicitud con su nombre debajo, para el ciudadano («Mi espacio» y «Mis solicitudes»).
    Las etapas alcanzadas van en azul; la actual se resalta (naranja en proceso, verde si la adopción se concretó) y,
    si la solicitud terminó sin adopción, la etapa donde quedó va en gris.
--}}
@php
    $etapa = $solicitud->etapaAlcanzada();
    $sinAdopcion = $solicitud->terminoSinAdopcion();
    $nombresEtapas = [1 => 'Recibida', 2 => 'En evaluación', 3 => 'Reservada', 4 => 'Concretada'];
@endphp
<ol {{ $attributes->merge(['class' => 'grid grid-cols-4 gap-1.5']) }} aria-label="Etapa {{ $etapa }} de 4: {{ $nombresEtapas[$etapa] ?? '' }}">
    @foreach ($nombresEtapas as $i => $nombreEtapa)
        <li class="min-w-0">
            <span class="block h-1.5 rounded-full {{ $i <= $etapa ? ($sinAdopcion && $i === $etapa ? 'bg-slate-400' : 'bg-blue-950') : 'bg-slate-200' }}" aria-hidden="true"></span>
            <span @class([
                'mt-1 block truncate text-[11px] leading-tight sm:text-xs',
                'font-bold text-amber-700' => $i === $etapa && ! $sinAdopcion && $etapa < 4,
                'font-bold text-emerald-700' => $i === $etapa && $etapa === 4 && ! $sinAdopcion,
                'font-medium text-blue-950' => $i < $etapa,
                'text-slate-500' => $i > $etapa || ($sinAdopcion && $i === $etapa),
            ])>{{ $nombreEtapa }}</span>
        </li>
    @endforeach
</ol>
