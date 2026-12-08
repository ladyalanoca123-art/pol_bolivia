<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SolicitudAdopcion;
use App\Services\HistorialAdopcion;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Historial de adopciones concretadas: la lista y, para cada una, todo lo que pasó desde la solicitud hasta el
 * cierre del seguimiento (App\Services\HistorialAdopcion). Solo lectura.
 */
class HistorialAdopcionController extends Controller
{
    public function index(Request $request): View
    {
        $buscar = trim((string) $request->query('buscar', ''));

        $adopciones = SolicitudAdopcion::query()
            // Solo adopciones completas: concretadas y con el seguimiento cerrado (las 2 visitas hechas).
            ->where('estado', 'aceptada')
            ->whereHas('seguimiento', fn (Builder $g) => $g->where('estado', 'cerrado')->where('resultado_cierre', 'completa'))
            ->with([
                'solicitante:id,nombres,apellidos',
                'mascota:id,nombre,especie',
                'mascota.fotos',
                'seguimiento:id,solicitud_id,estado,voluntario_id',
                'seguimiento.voluntario:id,nombres,apellidos',
            ])
            ->when($buscar !== '', function (Builder $query) use ($buscar) {
                $texto = '%'.mb_strtolower($buscar).'%';
                $query->where(fn (Builder $q) => $q
                    ->whereHas('mascota', fn (Builder $m) => $m->whereRaw('lower(nombre) like ?', [$texto]))
                    ->orWhereHas('solicitante', fn (Builder $u) => $u->whereRaw("lower(nombres || ' ' || coalesce(apellidos, '')) like ?", [$texto]))
                    ->orWhereRaw('lower(coalesce(numero_acta, \'\')) like ?', [$texto]));
            })
            ->orderByRaw('coalesce(entregada_at, resuelta_at) desc nulls last')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return view('admin.historial-adopciones.index', ['adopciones' => $adopciones, 'buscar' => $buscar]);
    }

    public function show(SolicitudAdopcion $solicitud, HistorialAdopcion $historial): View
    {
        return view('admin.historial-adopciones.show', $this->datos($solicitud, $historial));
    }

    /** El mismo historial en PDF, para imprimirlo o archivarlo. */
    public function pdf(SolicitudAdopcion $solicitud, HistorialAdopcion $historial): Response
    {
        $logo = 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/pol-bolivia/logos/POL_02_horizontal_web.png')));
        $nombre = 'historial-adopcion_'.($solicitud->numero_acta ?: 'solicitud-'.$solicitud->id).'.pdf';

        return Pdf::loadView('admin.historial-adopciones.pdf', [...$this->datos($solicitud, $historial), 'logo' => $logo])
            ->setPaper('a4', 'portrait')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isFontSubsettingEnabled' => true, 'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false])
            ->download(preg_replace('/[^A-Za-z0-9._-]/', '-', $nombre));
    }

    /** Tiene historial toda adopción con el seguimiento cerrado; la lista (index) muestra solo las completas. */
    private function datos(SolicitudAdopcion $solicitud, HistorialAdopcion $historial): array
    {
        abort_unless($solicitud->tieneHistorial(), 404);

        $solicitud->load(['solicitante:id,nombres,apellidos', 'mascota', 'mascota.fotos', 'seguimiento.voluntario:id,nombres,apellidos']);

        return [
            'solicitud' => $solicitud,
            'eventos' => $historial->eventos($solicitud),
            'etapas' => HistorialAdopcion::ETAPAS,
        ];
    }
}
