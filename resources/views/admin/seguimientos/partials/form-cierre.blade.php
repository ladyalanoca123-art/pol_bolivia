{{--
    Formulario para cerrar un seguimiento: el administrador indica cómo terminó (adopción completa o devolución) y,
    si quiere, una observación. Solo las completas van al Historial de adopciones. Variables: $seguimiento, $solicitud.
--}}
@php
    $nombreMascota = $solicitud->mascota->nombre;
    $incidencias = $seguimiento->incidencias ?? collect();
    $tipos = ['salud' => 'Salud', 'maltrato' => 'Maltrato', 'perdida_contacto' => 'Pérdida de contacto', 'otro' => 'Otro'];
    $elegido = old('resultado_cierre', 'completa');
@endphp
<form id="cerrar" method="POST" action="{{ route('admin.seguimientos.close', $seguimiento) }}" class="space-y-3"
      x-data="{ resultado: @js($elegido) }"
      x-on:submit="if (! confirm(resultado === 'devolucion'
          ? @js('¿Cerrar el seguimiento de '.$nombreMascota.' como DEVOLUCIÓN? '.$nombreMascota.' vuelve a la fundación y no aparecerá en el Historial de adopciones.')
          : @js('¿Cerrar el seguimiento de '.$nombreMascota.' como adopción completa?'))) $event.preventDefault()">
    @csrf @method('PATCH')
    <fieldset>
        <legend class="text-sm font-semibold text-blue-950">¿Cómo terminó la adopción?</legend>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition"
                   :class="resultado === 'completa' ? 'border-emerald-500 bg-emerald-50 ring-1 ring-emerald-500' : 'border-slate-200 bg-white'">
                <input type="radio" name="resultado_cierre" value="completa" x-model="resultado" class="mt-1 text-emerald-600 focus:ring-emerald-500" @checked($elegido === 'completa')>
                <span><span class="block font-semibold text-blue-950">Adopción completa</span>
                    <span class="block text-[13px] text-slate-600">{{ $nombreMascota }} se queda con su familia.</span></span>
            </label>
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition"
                   :class="resultado === 'devolucion' ? 'border-orange-500 bg-orange-50 ring-1 ring-orange-500' : 'border-slate-200 bg-white'">
                <input type="radio" name="resultado_cierre" value="devolucion" x-model="resultado" class="mt-1 text-orange-600 focus:ring-orange-500" @checked($elegido === 'devolucion')>
                <span><span class="block font-semibold text-blue-950">Devolución</span>
                    <span class="block text-[13px] text-slate-600">{{ $nombreMascota }} {{ $solicitud->mascota->sexo === 'hembra' ? 'fue recogida' : 'fue recogido' }} y vuelve a la fundación.</span></span>
            </label>
        </div>
        @error('resultado_cierre')<p class="admin-error">{{ $message }}</p>@enderror
    </fieldset>

    @if ($incidencias->isNotEmpty())
        <p class="rounded-lg bg-amber-50 px-3 py-2 text-[13px] text-amber-950">
            Esta adopción tuvo {{ $incidencias->count() === 1 ? '1 incidencia' : $incidencias->count().' incidencias' }}
            ({{ $incidencias->pluck('tipo')->unique()->map(fn ($t) => $tipos[$t] ?? $t)->join(', ') }}). Revisa si corresponde una devolución.
        </p>
    @endif

    <div>
        <label for="observaciones_cierre" class="admin-etiqueta">Observación (opcional)</label>
        <textarea id="observaciones_cierre" name="observaciones_cierre" rows="2" maxlength="1000" class="admin-campo"
                  placeholder="Por ejemplo: la familia está muy contenta / se recogió por problemas de salud.">{{ old('observaciones_cierre') }}</textarea>
        @error('observaciones_cierre')<p class="admin-error">{{ $message }}</p>@enderror
    </div>

    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-full px-5 py-2 text-[15px] font-semibold text-white transition focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 focus-visible:ring-offset-2"
            :class="resultado === 'devolucion' ? 'bg-orange-600 hover:bg-orange-700' : 'bg-emerald-700 hover:bg-emerald-800'">
        <span x-text="resultado === 'devolucion' ? 'Cerrar como devolución' : 'Cerrar seguimiento'">Cerrar seguimiento</span>
    </button>
</form>
