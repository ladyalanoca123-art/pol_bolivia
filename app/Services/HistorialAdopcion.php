<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\SolicitudAdopcion;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Historial de una adopción concretada: todo lo que pasó desde que la familia envió la solicitud hasta el cierre
 * del seguimiento, en orden de fecha. No guarda nada nuevo: lo arma con la solicitud, el seguimiento, sus visitas
 * e incidencias y la Auditoría (que registra quién hizo cada cambio y cuándo).
 *
 * Cada evento: fecha, etapa (solicitud, entrega, seguimiento), tono (para el color), título, detalle opcional y
 * responsable opcional (quién lo hizo).
 */
class HistorialAdopcion
{
    public const ETAPAS = [
        'solicitud' => 'Solicitud y evaluación',
        'entrega' => 'Reserva y entrega',
        'seguimiento' => 'Seguimiento posadopción',
    ];

    private const TIPOS_INCIDENCIA = ['salud' => 'Salud', 'maltrato' => 'Maltrato', 'perdida_contacto' => 'Pérdida de contacto', 'otro' => 'Otro'];

    /**
     * @return Collection<int, array{fecha: CarbonInterface, etapa: string, tono: string, titulo: string, detalle: ?string, responsable: ?string, soloFecha: bool, orden: CarbonInterface}>
     */
    public function eventos(SolicitudAdopcion $solicitud): Collection
    {
        $solicitud->loadMissing([
            'solicitante:id,nombres,apellidos',
            'mascota:id,nombre',
            'seguimiento.voluntario:id,nombres,apellidos',
            'seguimiento.visitas.voluntario:id,nombres,apellidos',
            'seguimiento.incidencias.reportadoPor:id,nombres,apellidos',
            'seguimiento.incidencias.atendidaPor:id,nombres,apellidos',
        ]);

        $eventos = collect();
        // $orden: instante para ordenar cuando la fecha visible no tiene hora (p. ej. la fecha de una visita realizada).
        $agregar = function (?CarbonInterface $fecha, string $etapa, string $tono, string $titulo, ?string $detalle = null, ?string $responsable = null, ?CarbonInterface $orden = null) use ($eventos): void {
            if ($fecha !== null) {
                $soloFecha = $fecha->format('H:i:s') === '00:00:00';
                $orden = $orden !== null && $orden->greaterThan($fecha) ? $orden : $fecha;
                $eventos->push(compact('fecha', 'etapa', 'tono', 'titulo', 'detalle', 'responsable', 'soloFecha', 'orden'));
            }
        };

        // 1. Solicitud y evaluación
        $agregar($solicitud->created_at, 'solicitud', 'azul', 'Solicitud de adopción enviada',
            'Cuestionario respondido. Revisión automática: '.(SolicitudAdopcion::NIVELES_ALERTA[$solicitud->nivel_alerta] ?? 'sin dato').'.',
            self::persona($solicitud->solicitante));

        $cambios = $this->cambios('SolicitudAdopcion', $solicitud->id);
        $estadoEn = fn (string $estado) => $cambios->first(fn (Auditoria $a) => ($a->valores_nuevos['estado'] ?? null) === $estado);

        if ($a = $estadoEn('en_espera')) {
            $agregar($a->created_at, 'solicitud', 'azul', 'Solicitud en evaluación', 'La fundación empezó a evaluar a la familia.', self::persona($a->usuario));
        }

        // 2. Reserva y entrega
        $aprobada = $estadoEn('aprobada');
        $agregar($aprobada?->created_at ?? $solicitud->aprobada_at, 'entrega', 'indigo', 'Solicitud aprobada: mascota reservada',
            $solicitud->numero_acta ? 'Acta de compromiso N.º '.$solicitud->numero_acta.'.' : null, self::persona($aprobada?->usuario));

        $foto = $cambios->first(fn (Auditoria $a) => filled($a->valores_nuevos['compromiso_foto_path'] ?? null));
        if ($foto) {
            $agregar($foto->created_at, 'entrega', 'gris', 'Foto del acta firmada guardada', null, self::persona($foto->usuario));
        }

        $aceptada = $estadoEn('aceptada');
        $agregar($solicitud->entregada_at ?? $aceptada?->created_at ?? $solicitud->resuelta_at, 'entrega', 'verde', 'Entrega registrada: adopción concretada',
            $solicitud->mascota->nombre.' se fue a vivir con su nueva familia.', self::persona($aceptada?->usuario));

        $cerradas = SolicitudAdopcion::query()->where('mascota_id', $solicitud->mascota_id)->whereKeyNot($solicitud->id)->where('estado', 'cerrada')->count();
        if ($cerradas > 0) {
            $agregar(($solicitud->entregada_at ?? $solicitud->resuelta_at)?->copy()->addSecond(), 'entrega', 'gris',
                $cerradas === 1 ? 'Se cerró 1 solicitud de otra familia' : "Se cerraron {$cerradas} solicitudes de otras familias",
                'Cerradas automáticamente porque '.$solicitud->mascota->nombre.' ya fue adoptada.');
        }

        // 3. Seguimiento posadopción
        $seguimiento = $solicitud->seguimiento;
        if ($seguimiento !== null) {
            $agregar($seguimiento->created_at, 'seguimiento', 'ambar', 'Seguimiento abierto', 'Se programarán 2 visitas a la familia.');

            $asignaciones = $this->cambios('SeguimientoAdopcion', $seguimiento->id)->filter(fn (Auditoria $a) => filled($a->valores_nuevos['voluntario_id'] ?? null));
            if ($asignaciones->isEmpty() && $seguimiento->voluntario) {
                $agregar($seguimiento->fecha_inicio, 'seguimiento', 'ambar', 'Voluntario asignado: '.self::persona($seguimiento->voluntario));
            }
            $nombres = User::query()->whereKey($asignaciones->map(fn ($a) => $a->valores_nuevos['voluntario_id'])->all())->get(['id', 'nombres', 'apellidos'])->keyBy('id');
            foreach ($asignaciones->values() as $i => $a) {
                $agregar($a->created_at, 'seguimiento', 'ambar',
                    ($i === 0 ? 'Voluntario asignado: ' : 'Cambio de voluntario: ').(self::persona($nombres[$a->valores_nuevos['voluntario_id']] ?? null) ?? 'usuario eliminado'),
                    null, self::persona($a->usuario));
            }

            foreach ($seguimiento->visitas->sortBy('fecha_programada') as $n => $visita) {
                $quien = self::persona($visita->voluntario);
                $agregar($visita->created_at, 'seguimiento', 'gris', 'Visita programada para el '.$visita->fecha_programada->translatedFormat('j \d\e F \d\e Y'), null, $quien);
                if ($visita->estado === 'realizada') {
                    $salud = $visita->estado_salud; // ya guardado como texto (CuestionarioVisitaSeguimiento::estadoSalud)
                    $agregar($visita->fecha_realizada ?? $visita->updated_at, 'seguimiento', 'verde', 'Visita realizada',
                        trim(($salud ? "Estado de salud: {$salud}. " : '').($visita->observaciones ?? '')) ?: null, $quien, $visita->updated_at);
                } elseif ($visita->estado === 'no_asistio') {
                    $agregar($visita->updated_at, 'seguimiento', 'rojo', 'La familia no estuvo en la visita', $visita->observaciones, $quien);
                }
            }

            foreach ($seguimiento->incidencias as $incidencia) {
                $agregar($incidencia->created_at, 'seguimiento', 'rojo', 'Incidencia reportada: '.(self::TIPOS_INCIDENCIA[$incidencia->tipo] ?? $incidencia->tipo),
                    $incidencia->descripcion, self::persona($incidencia->reportadoPor));
                if ($incidencia->estado === 'atendida') {
                    $agregar($incidencia->atendida_at, 'seguimiento', 'verde', 'Incidencia atendida', $incidencia->comentarios_resolucion, self::persona($incidencia->atendidaPor));
                }
            }

            if ($seguimiento->estado === 'cerrado') {
                $cierre = $this->cambios('SeguimientoAdopcion', $seguimiento->id)->first(fn (Auditoria $a) => ($a->valores_nuevos['estado'] ?? null) === 'cerrado');
                $devolucion = $seguimiento->terminoEnDevolucion();
                $agregar($seguimiento->fecha_cierre ?? $cierre?->created_at, 'seguimiento', $devolucion ? 'ambar' : 'verde',
                    $devolucion ? 'Seguimiento cerrado: devolución a la fundación' : 'Seguimiento cerrado: adopción completada',
                    $seguimiento->observaciones_cierre ?? ($devolucion ? $solicitud->mascota->nombre.($solicitud->mascota->sexo === 'hembra' ? ' fue recogida' : ' fue recogido').' y queda en recuperación en el refugio.' : null),
                    self::persona($cierre?->usuario));
            }
        }

        return $eventos->sortBy(fn (array $e) => $e['orden']->getTimestamp())->values();
    }

    /** Cambios de un registro según la Auditoría, del más antiguo al más reciente. */
    private function cambios(string $modelo, int $id): Collection
    {
        return Auditoria::query()
            ->with('usuario:id,nombres,apellidos')
            ->where('modelo', $modelo)->where('modelo_id', $id)->where('accion', 'actualizado')
            ->orderBy('created_at')->orderBy('id')
            ->get();
    }

    private static function persona(?User $usuario): ?string
    {
        return $usuario ? trim($usuario->nombres.' '.$usuario->apellidos) : null;
    }
}
