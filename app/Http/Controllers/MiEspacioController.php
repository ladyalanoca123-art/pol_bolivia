<?php

namespace App\Http\Controllers;

use App\Models\SolicitudAdopcion;
use App\Models\VisitaSeguimiento;
use Illuminate\View\View;

/**
 * «Mi espacio»: página de inicio del ciudadano y del voluntario al iniciar sesión.
 * Resume sus solicitudes, su postulación y, para el voluntario, sus seguimientos y próximas visitas.
 * Solo muestra datos de la propia persona; las acciones siguen en sus pantallas (con sus políticas).
 */
class MiEspacioController extends Controller
{
    public function __invoke(): View
    {
        $usuario = auth()->user();
        $esVoluntario = $usuario->hasRole('voluntario');
        $fotos = fn ($query) => $query->where('tipo', 'foto')->orderByDesc('es_principal')->orderBy('orden');

        $solicitudes = $usuario->solicitudesAdopcion()
            ->with(['mascota.fotos' => $fotos, 'seguimiento:id,solicitud_id,estado', 'seguimiento.visitas:id,seguimiento_id,fecha_programada,fecha_realizada,estado', 'seguimiento.incidencias:id,seguimiento_id'])
            ->latest()->limit(3)->get();
        $solicitudesActivas = $usuario->solicitudesAdopcion()->whereIn('estado', SolicitudAdopcion::ESTADOS_ACTIVOS)->count();
        $postulacion = $usuario->postulacionesVoluntariado()->latest()->first();

        $datos = compact('esVoluntario', 'solicitudes', 'solicitudesActivas', 'postulacion');

        if ($esVoluntario) {
            // Un seguimiento detenido por una incidencia ya no tiene trabajo para el voluntario: no se muestra aquí.
            $seguimientos = $usuario->seguimientosAsignados()->where('estado', 'activo')->whereDoesntHave('incidencias')
                ->with(['solicitud.mascota.fotos' => $fotos, 'solicitud.solicitante:id,nombres,apellidos'])
                ->withCount(['visitas as visitas_realizadas' => fn ($q) => $q->where('estado', 'realizada')])
                ->latest()->get();
            $proximasVisitas = VisitaSeguimiento::query()
                ->where('voluntario_id', $usuario->id)->where('estado', 'programada')
                ->with('seguimiento.solicitud.mascota:id,nombre')
                ->orderBy('fecha_programada')->limit(5)->get();

            return view('mi-espacio', [...$datos, 'seguimientos' => $seguimientos, 'proximasVisitas' => $proximasVisitas]);
        }

        return view('mi-espacio', $datos);
    }
}
