<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilterSeguimientosRequest;
use App\Http\Requests\Seguimientos\AssignVolunteerRequest;
use App\Http\Requests\Seguimientos\CloseSeguimientoRequest;
use App\Http\Requests\Seguimientos\ReassignVolunteerRequest;
use App\Models\SeguimientoAdopcion;
use App\Models\User;
use App\Models\VisitaSeguimiento;
use App\Support\ErrorBaseDatos;
use App\Support\FechasSeguimientoAdopcion;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SeguimientoAdopcionController extends Controller
{
    public function index(FilterSeguimientosRequest $request): View
    {
        $filters = $request->validated();

        // Fotos y conteos solo para mostrarlos en las filas de la lista.
        $seguimientos = SeguimientoAdopcion::query()
            ->with(['solicitud.mascota.fotos', 'solicitud.solicitante', 'voluntario'])
            ->withCount(['visitas', 'incidencias as incidencias_pendientes_count' => fn ($consulta) => $consulta->where('estado', '<>', 'atendida')])
            ->when($filters['estado'] ?? null, fn ($consulta, string $estado) => $estado === 'listos'
                ? $consulta->listosParaCerrar()
                : $consulta->where('estado', $estado))
            ->when($filters['voluntario'] ?? null, fn ($consulta, $voluntario) => $consulta->where('voluntario_id', (int) $voluntario))
            ->when($filters['buscar'] ?? null, function ($consulta, string $buscar): void {
                $consulta->whereHas('solicitud', fn ($solicitud) => $solicitud
                    ->whereHas('mascota', fn ($mascota) => $mascota->where('nombre', 'ilike', "%{$buscar}%"))
                    ->orWhereHas('solicitante', fn ($persona) => $persona
                        ->where('nombres', 'ilike', "%{$buscar}%")
                        ->orWhere('apellidos', 'ilike', "%{$buscar}%")));
            })
            ->latest()->paginate(15)->withQueryString();

        // Voluntarios para el filtro (también los inactivos, porque pueden tener seguimientos antiguos).
        $voluntarios = User::query()->where('rol', 'voluntario')->orderBy('nombres')->orderBy('apellidos')->get(['id', 'nombres', 'apellidos']);

        // Los que ya se pueden cerrar: su número va en la pestaña «Listos para cerrar» y cada uno lleva su etiqueta.
        $idsListos = SeguimientoAdopcion::query()->listosParaCerrar()->pluck('id')->all();

        return view('admin.seguimientos.index', compact('seguimientos', 'filters', 'voluntarios', 'idsListos'));
    }

    public function show(SeguimientoAdopcion $seguimiento): View
    {
        $seguimiento->load(['solicitud.mascota.fotos', 'solicitud.solicitante', 'voluntario', 'visitas', 'incidencias']);
        $fechasSugeridas = $seguimiento->solicitud->entregada_at
            ? FechasSeguimientoAdopcion::sugeridas($seguimiento->solicitud->entregada_at)
            : [];
        // El adoptante no puede ser el voluntario de su propio seguimiento (conflicto de interés).
        $voluntarios = User::query()->where('rol', 'voluntario')->where('estado', true)
            ->whereKeyNot($seguimiento->solicitud->solicitante_id)
            ->orderBy('nombres')->get();

        return view('admin.seguimientos.show', compact('seguimiento', 'voluntarios', 'fechasSugeridas'));
    }

    public function visitPhoto(SeguimientoAdopcion $seguimiento, VisitaSeguimiento $visita)
    {
        Gate::authorize('view', $seguimiento);
        abort_unless($visita->seguimiento_id === $seguimiento->id, 404);
        abort_unless(
            $visita->foto_url
            && str_starts_with($visita->foto_url, 'seguimientos/visitas/')
            && Storage::disk('local')->exists($visita->foto_url),
            404
        );

        return Storage::disk('local')->response($visita->foto_url, null, [
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function assign(AssignVolunteerRequest $request, SeguimientoAdopcion $seguimiento): RedirectResponse
    {
        Gate::authorize('assign', $seguimiento);
        $seguimiento->forceFill([
            'voluntario_id' => $request->integer('voluntario_id'),
            'estado' => 'activo',
            'fecha_inicio' => now(),
        ])->save();

        return back()->with('status', 'El voluntario fue asignado y el seguimiento fue activado.');
    }

    /**
     * Cambia el voluntario de un seguimiento activo. Las visitas ya hechas se quedan con quien las hizo (historial);
     * la visita programada pasa al nuevo voluntario con la misma fecha (PostgreSQL exige que la visita sea del
     * voluntario asignado al caso, validar_visita_seguimiento). El seguimiento sigue activo.
     */
    public function reassign(ReassignVolunteerRequest $request, SeguimientoAdopcion $seguimiento): RedirectResponse
    {
        $nuevo = $request->integer('voluntario_id');

        DB::transaction(function () use ($seguimiento, $nuevo): void {
            $seguimiento->forceFill(['voluntario_id' => $nuevo])->save();
            $seguimiento->visitas()->where('estado', 'programada')->update(['voluntario_id' => $nuevo]);
        });

        return back()->with('status', 'El voluntario fue cambiado. El nuevo voluntario ya ve el seguimiento y su visita pendiente.');
    }

    public function close(CloseSeguimientoRequest $request, SeguimientoAdopcion $seguimiento): RedirectResponse
    {
        Gate::authorize('close', $seguimiento);

        if ($pendientes = $seguimiento->pendientesParaCerrar()) {
            return back()->withErrors(['cierre' => 'Todavía no se puede cerrar: '.implode(' ', $pendientes)]);
        }

        $datos = $request->validated();
        $devolucion = $datos['resultado_cierre'] === 'devolucion';

        try {
            $seguimiento->forceFill([
                'estado' => 'cerrado',
                'fecha_cierre' => now(),
                'resultado_cierre' => $datos['resultado_cierre'],
                'observaciones_cierre' => filled($datos['observaciones_cierre'] ?? null) ? trim($datos['observaciones_cierre']) : null,
            ])->save();
        } catch (QueryException $exception) {
            // Algo cambió entre la revisión y el cierre (p. ej. el voluntario reportó una incidencia): PostgreSQL lo
            // impide y se muestra su motivo en lugar de la página de error.
            $error = ErrorBaseDatos::mensaje($exception) ?? throw $exception;

            return back()->withErrors(['cierre' => $error]);
        }

        $nombre = $seguimiento->solicitud?->mascota?->nombre;

        $mensaje = match (true) {
            $nombre === null => 'El seguimiento fue cerrado.',
            $devolucion => "El seguimiento de {$nombre} fue cerrado como devolución: {$nombre} vuelve a la fundación.",
            default => "El seguimiento de {$nombre} fue cerrado. La adopción quedó completa.",
        };

        return back()
            ->with('status', $mensaje)
            ->with('enlace', ['texto' => $devolucion ? 'Ver lo que pasó en esta adopción' : 'Ver historial de la adopción',
                'url' => route('admin.historial-adopciones.show', $seguimiento->solicitud_id)]);
    }
}
