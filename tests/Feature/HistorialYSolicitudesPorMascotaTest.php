<?php

namespace Tests\Feature;

use App\Models\FotoMascota;
use App\Models\Mascota;
use App\Models\SeguimientoAdopcion;
use App\Models\VisitaSeguimiento;
use App\Models\SolicitudAdopcion;
use App\Models\User;
use App\Services\ReporteAdministrador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CompletaFlujoAdopcion;
use Tests\Support\CuestionarioAdopcionDatos;
use Tests\TestCase;

/**
 * Observaciones del docente:
 *  1. Los reportes (pantalla, PDF y Excel) muestran cuántas solicitudes de adopción tiene cada mascota.
 *  2. Cada adopción concretada tiene su historial (pantalla y PDF).
 */
class HistorialYSolicitudesPorMascotaTest extends TestCase
{
    use CompletaFlujoAdopcion;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('pol_bolivia_test', DB::connection()->getDatabaseName());
        $this->admin = User::factory()->create(['rol' => 'administrador', 'nombres' => 'Ana', 'apellidos' => 'Admin']);
    }

    // ---------- 1. Solicitudes por mascota ----------

    public function test_cuenta_las_solicitudes_de_cada_mascota_por_estado(): void
    {
        $bongo = $this->mascota('Bongo');
        $this->mascota('Sin Nadie');
        $this->solicitud($bongo, 'Rita Rojas');
        $rechazada = $this->solicitud($bongo, 'Luis Vega');
        DB::table('solicitudes_adopcion')->where('id', $rechazada->id)->update(['estado' => 'rechazada', 'resuelta_at' => now()]);

        $filas = collect(app(ReporteAdministrador::class)->solicitudesPorMascota())->keyBy('nombre');

        $this->assertSame(['total' => 2, 'en_curso' => 1, 'concretadas' => 0, 'sin_adopcion' => 1], collect($filas['Bongo'])->only(['total', 'en_curso', 'concretadas', 'sin_adopcion'])->all());
        $this->assertSame(0, $filas['Sin Nadie']['total']);
        $this->assertSame('Bongo', $filas->keys()->first(), 'La más solicitada va primero.');
    }

    public function test_con_periodo_solo_cuenta_las_solicitudes_recibidas_en_el_y_quien_las_envio(): void
    {
        $bongo = $this->mascota('Bongo');
        $kira = $this->mascota('Kira');
        $ayer = $this->solicitud($bongo, 'Rita Rojas');
        $antes = $this->solicitud($bongo, 'Luis Vega');
        $otraAntes = $this->solicitud($kira, 'Ana Paz');
        DB::table('solicitudes_adopcion')->where('id', $ayer->id)->update(['created_at' => '2026-12-02 10:00:00-04']);
        DB::table('solicitudes_adopcion')->whereIn('id', [$antes->id, $otraAntes->id])->update(['created_at' => '2026-11-20 10:00:00-04']);
        $periodo = \App\Support\PeriodoReporte::crear('personalizado', '2026-12-02', '2026-12-02', now()->setDate(2026, 12, 3));

        $filas = collect(app(ReporteAdministrador::class)->solicitudesPorMascota($periodo))->keyBy('nombre');

        $this->assertSame(1, $filas['Bongo']['total']);
        $this->assertSame([['nombre' => 'Rita Rojas', 'estado' => 'pendiente', 'fecha' => '02/12/2026']], $filas['Bongo']['solicitantes']);
        $this->assertSame(0, $filas['Kira']['total']);
        // Sin período: todas.
        $this->assertSame(2, collect(app(ReporteAdministrador::class)->solicitudesPorMascota())->firstWhere('nombre', 'Bongo')['total']);
    }

    public function test_la_pantalla_el_pdf_y_el_excel_muestran_las_solicitudes_por_mascota(): void
    {
        $bongo = $this->mascota('Bongo');
        $this->solicitud($bongo, 'Rita Rojas');

        $this->actingAs($this->admin)->get(route('admin.reportes.index'))
            ->assertOk()->assertSee('Solicitudes por mascota')->assertSee('Quiénes la solicitaron')->assertSee('Rita Rojas');
        $this->actingAs($this->admin)->get(route('admin.reportes.index', ['categoria' => 'mascotas']))
            ->assertOk()->assertSee('1 solicitud');
        $this->actingAs($this->admin)->get(route('admin.reportes.pdf'))->assertOk();

        $respuesta = $this->actingAs($this->admin)->get(route('admin.reportes.excel'));
        $respuesta->assertOk();
        $archivo = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($archivo, $respuesta->streamedContent());
        $hoja = \PhpOffice\PhpSpreadsheet\IOFactory::load($archivo)->getSheetByName('Mascotas')->toArray();
        @unlink($archivo);
        $encabezados = collect($hoja)->first(fn ($fila) => ($fila[0] ?? null) === 'Nombre');
        $this->assertContains('Solicitudes (total)', $encabezados);
        $fila = collect($hoja)->first(fn ($f) => ($f[0] ?? null) === 'Bongo');
        $this->assertSame(1, (int) $fila[array_search('Solicitudes (total)', $encabezados, true)]);
        $this->assertSame('Rita Rojas', $fila[array_search('Quiénes la solicitaron', $encabezados, true)]);
    }

    public function test_ver_desde_reportes_muestra_la_foto_y_quienes_solicitaron_la_mascota(): void
    {
        $bongo = $this->mascota('Bongo');
        $this->solicitud($bongo, 'Rita Rojas');
        $this->solicitud($bongo, 'Luis Vega');

        $this->actingAs($this->admin)->get(route('admin.reportes.index', ['categoria' => 'mascotas']))
            ->assertOk()->assertSee(route('admin.reportes.mascota', $bongo), false);

        $this->actingAs($this->admin)->get(route('admin.reportes.mascota', $bongo))
            ->assertOk()
            ->assertSee('Quiénes la solicitaron (2)')
            ->assertSee('Rita Rojas')->assertSee('Luis Vega')
            ->assertSee('mascotas/e.jpg');

        $ciudadano = User::factory()->create(['rol' => 'ciudadano']);
        $this->actingAs($ciudadano)->get(route('admin.reportes.mascota', $bongo))->assertForbidden();
    }

    // ---------- 2. Historial de cada adopción concretada ----------

    public function test_el_historial_muestra_todo_lo_que_paso_en_la_adopcion_completa(): void
    {
        $seguimiento = $this->seguimientoConVisitas('Bongo', ['realizada', 'realizada']);
        $this->actingAs($this->admin)->patch(route('admin.seguimientos.close', $seguimiento), ['resultado_cierre' => 'completa'])->assertRedirect();
        $solicitud = $seguimiento->solicitud;

        $this->actingAs($this->admin)->get(route('admin.historial-adopciones.index'))
            ->assertOk()->assertSee('Bongo')->assertSee('Familia Bongo')->assertSee('Ver historial')->assertSee('1 adopción completa');

        $this->actingAs($this->admin)->get(route('admin.historial-adopciones.show', $solicitud))
            ->assertOk()
            ->assertSeeInOrder(['Solicitud de adopción enviada', 'Solicitud en evaluación', 'Solicitud aprobada: mascota reservada', 'Entrega registrada: adopción concretada',
                'Seguimiento abierto', 'Visita realizada', 'Seguimiento cerrado: adopción completada'])
            ->assertSee('Por: Ana Admin');

        $this->actingAs($this->admin)->get(route('admin.historial-adopciones.pdf', $solicitud))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->admin)->get(route('admin.solicitudes-adopcion.show', $solicitud))
            ->assertOk()->assertSee('Ver historial de la adopción');
    }

    public function test_solo_las_adopciones_con_seguimiento_cerrado_tienen_historial_y_solo_lo_ve_el_administrador(): void
    {
        $seguimiento = $this->seguimientoConVisitas('Bongo', ['realizada', 'realizada']);
        $solicitud = $seguimiento->solicitud;

        // Concretada pero con el seguimiento sin cerrar: todavía no aparece ni tiene historial.
        $this->actingAs($this->admin)->get(route('admin.historial-adopciones.index'))
            ->assertOk()->assertDontSee('Familia Bongo')->assertSee('Todavía no hay adopciones completas.');
        $this->actingAs($this->admin)->get(route('admin.historial-adopciones.show', $solicitud))->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.solicitudes-adopcion.show', $solicitud))
            ->assertOk()->assertDontSee('Ver historial de la adopción');

        $this->actingAs($this->admin)->patch(route('admin.seguimientos.close', $seguimiento), ['resultado_cierre' => 'completa'])->assertRedirect();
        $this->actingAs($this->admin)->get(route('admin.historial-adopciones.show', $solicitud))->assertOk();

        $ciudadano = User::factory()->create(['rol' => 'ciudadano']);
        $this->actingAs($ciudadano)->get(route('admin.historial-adopciones.index'))->assertForbidden();
        $this->actingAs($ciudadano)->get(route('admin.historial-adopciones.show', $solicitud))->assertForbidden();
    }

    // ---------- 3. Seguimientos listos para cerrar ----------

    public function test_los_seguimientos_con_las_2_visitas_aparecen_como_listos_para_cerrar(): void
    {
        $listo = $this->seguimientoConVisitas('Bongo', ['realizada', 'realizada']);
        $faltaUna = $this->seguimientoConVisitas('Kira', ['realizada', 'programada']);

        $this->assertSame([$listo->id], SeguimientoAdopcion::query()->listosParaCerrar()->pluck('id')->all());

        // Pestaña con su número, etiqueta en la tarjeta y número en el menú lateral.
        $this->actingAs($this->admin)->get(route('admin.seguimientos.index'))
            ->assertOk()->assertSee('Por cerrar')->assertSee('Listo para cerrar')
            ->assertSee('1 seguimiento listo para cerrar')
            ->assertSee(route('admin.seguimientos.show', $listo).'#cerrar', false); // botón verde en la tarjeta: abre el formulario de cierre

        // La ficha muestra el aviso verde arriba.
        $this->actingAs($this->admin)->get(route('admin.seguimientos.show', $listo))
            ->assertOk()->assertSee('Este seguimiento está listo para cerrar.');
        $this->actingAs($this->admin)->get(route('admin.seguimientos.show', $faltaUna))
            ->assertOk()->assertDontSee('Este seguimiento está listo para cerrar.');

        $this->actingAs($this->admin)->get(route('admin.seguimientos.index', ['estado' => 'listos']))
            ->assertOk()->assertSee('Bongo')->assertDontSee('Kira');

        // Al cerrarlo deja de estar «listo» y su adopción ya tiene historial completo.
        $this->actingAs($this->admin)->from(route('admin.seguimientos.index'))->patch(route('admin.seguimientos.close', $listo), ['resultado_cierre' => 'completa'])
            ->assertRedirect(route('admin.seguimientos.index'))
            ->assertSessionHas('status', 'El seguimiento de Bongo fue cerrado. La adopción quedó completa.')
            ->assertSessionHas('enlace', ['texto' => 'Ver historial de la adopción', 'url' => route('admin.historial-adopciones.show', $listo->solicitud_id)]);
        $this->assertSame([], SeguimientoAdopcion::query()->listosParaCerrar()->pluck('id')->all());
        $this->actingAs($this->admin)->get(route('admin.historial-adopciones.show', $listo->solicitud_id))
            ->assertOk()->assertSee('Seguimiento cerrado: adopción completada');
    }

    public function test_al_cerrar_se_elige_el_resultado_y_una_devolucion_no_va_al_historial(): void
    {
        $seguimiento = $this->seguimientoConVisitas('Bongo', ['realizada', 'realizada']);
        $solicitud = $seguimiento->solicitud;

        // Sin indicar cómo terminó, no se cierra.
        $this->actingAs($this->admin)->patch(route('admin.seguimientos.close', $seguimiento))
            ->assertSessionHasErrors('resultado_cierre');
        $this->assertSame('activo', $seguimiento->refresh()->estado);

        // La ficha muestra el formulario con las dos opciones.
        $this->actingAs($this->admin)->get(route('admin.seguimientos.show', $seguimiento))
            ->assertOk()->assertSee('¿Cómo terminó la adopción?')->assertSee('Devolución');

        $this->actingAs($this->admin)->patch(route('admin.seguimientos.close', $seguimiento), ['resultado_cierre' => 'devolucion', 'observaciones_cierre' => 'Se recogió por salud.'])
            ->assertRedirect()->assertSessionHas('status', 'El seguimiento de Bongo fue cerrado como devolución: Bongo vuelve a la fundación.');
        $this->assertSame(['cerrado', 'devolucion'], [$seguimiento->refresh()->estado, $seguimiento->resultado_cierre]);

        // No aparece en el Historial de adopciones, pero su historial sigue disponible y termina en devolución.
        $this->actingAs($this->admin)->get(route('admin.historial-adopciones.index'))->assertOk()->assertDontSee('Familia Bongo');
        $this->actingAs($this->admin)->get(route('admin.historial-adopciones.show', $solicitud))
            ->assertOk()->assertSee('Seguimiento cerrado: devolución a la fundación')->assertSee('Se recogió por salud.');
        $this->actingAs($this->admin)->get(route('admin.seguimientos.index', ['estado' => 'cerrado']))->assertOk()->assertSee('Devolución');
        $this->actingAs($this->admin)->get(route('admin.mascotas.show', $solicitud->mascota_id))->assertOk()->assertSee('Devuelta a la fundación');
        $this->actingAs($this->admin)->get(route('admin.reportes.index'))->assertOk()->assertSee('Devoluciones');

        // La familia ve un mensaje acorde.
        $this->actingAs($solicitud->solicitante)->get(route('solicitudes-adopcion.show', $solicitud))
            ->assertOk()->assertSee('El seguimiento terminó con la devolución de Bongo a la fundación');
        $this->assertSame('adoptada', $solicitud->mascota->refresh()->estado, 'la mascota queda en recuperación; no vuelve sola al catálogo');
    }

    // ---------- 4. El ciudadano ve sus visitas de seguimiento ----------

    public function test_la_familia_ve_las_fechas_aproximadas_y_el_check_de_las_visitas(): void
    {
        $seguimiento = $this->seguimientoConVisitas('Bongo', ['realizada']);
        $solicitud = $seguimiento->solicitud;

        $this->actingAs($solicitud->solicitante)->get(route('solicitudes-adopcion.show', $solicitud))
            ->assertOk()
            ->assertSee('Visitas de seguimiento')
            ->assertSee('realizada')
            ->assertSee('aproximadamente entre el')
            ->assertSee('unos 90 días después de la entrega')
            // Nada de lo interno del voluntario.
            ->assertDontSee('Cuestionario de visita');

        // En las tarjetas (Mis solicitudes y Mi espacio): etapas, la visita hecha con ✓ y la siguiente aproximada.
        foreach ([route('solicitudes-adopcion.index'), route('inicio')] as $url) {
            $this->actingAs($solicitud->solicitante)->get($url)
                ->assertOk()
                ->assertSeeInOrder(['Recibida', 'En evaluación', 'Reservada', 'Concretada'])
                ->assertSee('Visita 1')->assertSee('realizada ·', false)
                ->assertSee('Visita 2')->assertSee('aprox.');
        }
    }

    private function seguimientoConVisitas(string $nombre, array $estados): SeguimientoAdopcion
    {
        $solicitud = $this->solicitud($this->mascota($nombre), 'Familia '.$nombre);
        $this->completarAdopcionPorRutas($this->admin, $solicitud);
        $seguimiento = $solicitud->seguimiento()->firstOrFail();
        $voluntario = User::factory()->create(['rol' => 'voluntario']);
        $seguimiento->update(['voluntario_id' => $voluntario->id, 'estado' => 'activo', 'fecha_inicio' => now()]);
        foreach ($estados as $i => $estado) {
            VisitaSeguimiento::create([
                'seguimiento_id' => $seguimiento->id, 'voluntario_id' => $voluntario->id,
                'fecha_programada' => $estado === 'programada' ? now()->addDays(10 + $i)->toDateString() : now()->toDateString(), 'estado' => $estado,
                'fecha_realizada' => $estado === 'realizada' ? now()->subMinutes(5) : null,
            ]);
        }

        return $seguimiento->refresh();
    }

    private function solicitud(Mascota $mascota, string $nombre): SolicitudAdopcion
    {
        [$nombres, $apellidos] = explode(' ', $nombre, 2);

        return SolicitudAdopcion::create([
            ...CuestionarioAdopcionDatos::registro(['nivel_alerta' => 'verde', 'alertas' => []]),
            'solicitante_id' => User::factory()->create(['rol' => 'ciudadano', 'nombres' => $nombres, 'apellidos' => $apellidos])->id,
            'mascota_id' => $mascota->id,
            'estado' => 'pendiente',
        ])->refresh();
    }

    private function mascota(string $nombre): Mascota
    {
        return DB::transaction(function () use ($nombre): Mascota {
            $mascota = Mascota::create(['nombre' => $nombre, 'especie' => 'perro', 'edad' => 2, 'edad_en' => 'años', 'sexo' => 'macho', 'tamano' => 'mediano', 'estado' => 'disponible', 'registrado_por' => $this->admin->id]);
            FotoMascota::create(['mascota_id' => $mascota->id, 'tipo' => 'foto', 'url' => 'mascotas/e.jpg', 'es_principal' => true, 'orden' => 1]);

            return $mascota;
        });
    }
}
