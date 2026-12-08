<?php

namespace Tests\Feature;

use App\Models\FotoMascota;
use App\Models\Incidencia;
use App\Models\Mascota;
use App\Models\SeguimientoAdopcion;
use App\Models\SolicitudAdopcion;
use App\Models\User;
use App\Models\VisitaSeguimiento;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CompletaFlujoAdopcion;
use Tests\Support\CuestionarioAdopcionDatos;
use Tests\TestCase;

class SeguimientoAdopcionTest extends TestCase
{
    use CompletaFlujoAdopcion;
    use RefreshDatabase;

    public function test_only_administrator_can_assign_activate_and_close_a_tracking_case(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $volunteer = User::factory()->create(['rol' => 'voluntario']);

        $this->actingAs($administrator)->patch(route('admin.seguimientos.assign', $seguimiento), ['voluntario_id' => $volunteer->id])->assertRedirect();
        $this->assertDatabaseHas('seguimientos_adopcion', ['id' => $seguimiento->id, 'voluntario_id' => $volunteer->id, 'estado' => 'activo']);

        $citizen = User::factory()->create(['rol' => 'ciudadano']);
        $this->actingAs($citizen)->patch(route('admin.seguimientos.close', $seguimiento))->assertForbidden();
    }

    public function test_el_administrador_cambia_el_voluntario_y_la_visita_pendiente_pasa_al_nuevo(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $anterior = $this->activate($administrator, $seguimiento);
        $nuevo = User::factory()->create(['rol' => 'voluntario']);

        // Visita 1: «No asistió» con el voluntario anterior (queda en el historial). Visita 2: programada.
        $this->actingAs($anterior)->post(route('seguimientos.visitas.store', $seguimiento), $this->visitData())->assertRedirect();
        $visita1 = $seguimiento->visitas()->orderBy('id')->first();
        $this->actingAs($anterior)->patch(route('seguimientos.visitas.no-show', [$seguimiento, $visita1]), [])->assertRedirect();
        $this->actingAs($anterior)->post(route('seguimientos.visitas.store', $seguimiento), $this->visitData(['fecha_programada' => now()->addDays(5)->toDateString()]))->assertRedirect();
        $visita2 = $seguimiento->visitas()->orderByDesc('id')->first();

        $this->actingAs($administrator)->get(route('admin.seguimientos.show', $seguimiento))->assertSee('Cambiar voluntario');
        $this->actingAs($administrator)->patch(route('admin.seguimientos.reassign', $seguimiento), ['voluntario_id' => $nuevo->id])
            ->assertRedirect()->assertSessionHas('status');

        $this->assertDatabaseHas('seguimientos_adopcion', ['id' => $seguimiento->id, 'voluntario_id' => $nuevo->id, 'estado' => 'activo']);
        $this->assertSame($anterior->id, $visita1->refresh()->voluntario_id);
        $this->assertSame($nuevo->id, $visita2->refresh()->voluntario_id);

        // El nuevo voluntario trabaja el caso; el anterior ya no lo ve.
        $this->actingAs($nuevo)->get(route('seguimientos.show', $seguimiento))->assertOk();
        $this->actingAs($nuevo)->patch(route('seguimientos.visitas.no-show', [$seguimiento, $visita2]), [])->assertRedirect();
        $this->assertSame('no_asistio', $visita2->refresh()->estado);
        $this->actingAs($anterior)->get(route('seguimientos.show', $seguimiento))->assertForbidden();
    }

    public function test_cambiar_voluntario_exige_otro_voluntario_activo_que_no_sea_el_adoptante(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $actual = $this->activate($administrator, $seguimiento);
        $adoptante = $seguimiento->solicitud->solicitante;
        $adoptante->forceFill(['rol' => 'voluntario'])->save();

        foreach ([$actual->id, $adoptante->id, User::factory()->create(['rol' => 'ciudadano'])->id] as $invalido) {
            $this->actingAs($administrator)->patch(route('admin.seguimientos.reassign', $seguimiento), ['voluntario_id' => $invalido])
                ->assertSessionHasErrors('voluntario_id');
        }
        $this->assertSame($actual->id, $seguimiento->refresh()->voluntario_id);

        // Solo el administrador, y solo en un seguimiento activo.
        $otro = User::factory()->create(['rol' => 'voluntario']);
        $this->actingAs($actual)->patch(route('admin.seguimientos.reassign', $seguimiento), ['voluntario_id' => $otro->id])->assertForbidden();
        [, $sinAsignar] = $this->acceptedTracking();
        $this->actingAs($administrator)->patch(route('admin.seguimientos.reassign', $sinAsignar), ['voluntario_id' => $otro->id])->assertForbidden();
    }

    public function test_assigned_volunteer_can_only_view_own_tracking_case(): void
    {
        [$administrator, $own] = $this->acceptedTracking();
        [, $other] = $this->acceptedTracking();
        $volunteer = User::factory()->create(['rol' => 'voluntario']);
        $own->update(['voluntario_id' => $volunteer->id, 'estado' => 'activo', 'fecha_inicio' => now()]);

        $this->actingAs($volunteer)->get(route('seguimientos.show', $own))->assertOk()
            ->assertSee('La mascota que visitas')->assertSee($own->solicitud->mascota->nombre);
        $this->actingAs($volunteer)->get(route('seguimientos.show', $other))->assertForbidden();
        $this->actingAs(User::factory()->create(['rol' => 'ciudadano']))->get(route('seguimientos.show', $own))->assertForbidden();
    }

    public function test_only_assigned_volunteer_can_register_visits_and_postgresql_limits_them_to_two(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $volunteer = $this->activate($administrator, $seguimiento);
        $other = User::factory()->create(['rol' => 'voluntario']);

        $this->actingAs($other)->post(route('seguimientos.visitas.store', $seguimiento), $this->visitData())->assertForbidden();
        $this->actingAs($volunteer)->post(route('seguimientos.visitas.store', $seguimiento), $this->visitData())->assertRedirect();
        $this->actingAs($volunteer)
            ->post(route('seguimientos.visitas.store', $seguimiento), $this->visitData(['fecha_programada' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors('fecha_programada');

        $primeraVisita = $seguimiento->visitas()->firstOrFail();
        $this->actingAs($volunteer)->patch(route('seguimientos.visitas.complete', [$seguimiento, $primeraVisita]), [
            'fecha_realizada' => now()->toDateString(),
            'respuestas' => [
                'apetito' => 'normal',
                'animo' => 'bien',
                'adaptacion' => 'buena',
                'convivencia' => 'buena',
                'sintomas' => ['ninguno'],
            ],
        ])->assertRedirect();

        $this->actingAs($volunteer)
            ->post(route('seguimientos.visitas.store', $seguimiento), $this->visitData(['fecha_programada' => now()->addDays(15)->toDateString()]))
            ->assertRedirect();

        $this->expectException(QueryException::class);
        VisitaSeguimiento::create(['seguimiento_id' => $seguimiento->id, 'voluntario_id' => $volunteer->id, 'fecha_programada' => now()->addDays(2)->toDateString(), 'estado' => 'programada']);
    }

    public function test_visit_outside_recommended_window_is_allowed_but_shows_a_warning(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $volunteer = $this->activate($administrator, $seguimiento);
        $fechaFueraDelMargen = now()->addDays(30)->toDateString();

        $this->actingAs($volunteer)
            ->post(route('seguimientos.visitas.store', $seguimiento), $this->visitData(['fecha_programada' => $fechaFueraDelMargen]))
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertDatabaseHas('visitas_seguimiento', [
            'seguimiento_id' => $seguimiento->id,
            'voluntario_id' => $volunteer->id,
            'fecha_programada' => $fechaFueraDelMargen,
            'estado' => 'programada',
        ]);
    }

    public function test_visit_cannot_be_completed_before_its_scheduled_date(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $volunteer = $this->activate($administrator, $seguimiento);
        $visita = VisitaSeguimiento::create(['seguimiento_id' => $seguimiento->id, 'voluntario_id' => $volunteer->id, 'fecha_programada' => now()->addDay()->toDateString(), 'estado' => 'programada']);

        $this->expectException(QueryException::class);
        $visita->update(['estado' => 'realizada', 'fecha_realizada' => now()]);
    }

    public function test_only_assigned_volunteer_can_report_incident_and_incident_visit_must_belong_to_same_tracking(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $volunteer = $this->activate($administrator, $seguimiento);
        [, $otherTracking] = $this->acceptedTracking();
        $otherVolunteer = $this->activate($administrator, $otherTracking);
        $foreignVisit = VisitaSeguimiento::create(['seguimiento_id' => $otherTracking->id, 'voluntario_id' => $otherVolunteer->id, 'fecha_programada' => now()->toDateString(), 'estado' => 'programada']);

        $this->actingAs(User::factory()->create(['rol' => 'voluntario']))->post(route('seguimientos.incidencias.store', $seguimiento), $this->incidentData())->assertForbidden();
        $this->actingAs($volunteer)->post(route('seguimientos.incidencias.store', $seguimiento), $this->incidentData(['visita_id' => $foreignVisit->id]))->assertNotFound();
        $this->actingAs($volunteer)->post(route('seguimientos.incidencias.store', $seguimiento), $this->incidentData())->assertRedirect();
        $this->assertDatabaseHas('incidencias', ['seguimiento_id' => $seguimiento->id, 'reportado_por' => $volunteer->id, 'estado' => 'pendiente']);
    }

    public function test_incidence_requires_resolution_to_be_attended_and_cannot_reopen(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $volunteer = $this->activate($administrator, $seguimiento);
        $incidencia = Incidencia::create([...$this->incidentData(), 'seguimiento_id' => $seguimiento->id, 'reportado_por' => $volunteer->id, 'estado' => 'pendiente']);

        // Sin resolución no se atiende.
        $this->actingAs($administrator)->patch(route('admin.seguimientos.incidencias.attend', [$seguimiento, $incidencia]), ['comentarios_resolucion' => ''])->assertSessionHasErrors('comentarios_resolucion');
        $this->assertDatabaseHas('incidencias', ['id' => $incidencia->id, 'estado' => 'pendiente']);

        // Se atiende directamente desde «Pendiente», sin pulsar antes «En proceso».
        $this->actingAs($administrator)->patch(route('admin.seguimientos.incidencias.attend', [$seguimiento, $incidencia]), ['comentarios_resolucion' => 'Caso resuelto'])->assertRedirect();
        $this->assertDatabaseHas('incidencias', ['id' => $incidencia->id, 'estado' => 'atendida', 'atendida_por' => $administrator->id]);

        $this->expectException(QueryException::class);
        $incidencia->refresh();
        $incidencia->update(['estado' => 'pendiente']);
    }

    public function test_cannot_close_tracking_with_pending_visits_or_unattended_incidents(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $volunteer = $this->activate($administrator, $seguimiento);
        VisitaSeguimiento::create(['seguimiento_id' => $seguimiento->id, 'voluntario_id' => $volunteer->id, 'fecha_programada' => now()->toDateString(), 'estado' => 'programada']);
        $this->expectException(QueryException::class);
        $seguimiento->update(['estado' => 'cerrado', 'fecha_cierre' => now()]);
    }

    public function test_administrator_can_close_tracking_after_both_visits(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $volunteer = $this->activate($administrator, $seguimiento);
        $visita = VisitaSeguimiento::create(['seguimiento_id' => $seguimiento->id, 'voluntario_id' => $volunteer->id, 'fecha_programada' => now()->toDateString(), 'estado' => 'programada']);
        $visita->update(['estado' => 'realizada', 'fecha_realizada' => now()]);
        $visita2 = VisitaSeguimiento::create(['seguimiento_id' => $seguimiento->id, 'voluntario_id' => $volunteer->id, 'fecha_programada' => now()->toDateString(), 'estado' => 'programada']);
        $visita2->update(['estado' => 'no_asistio']);

        $this->actingAs($administrator)->patch(route('admin.seguimientos.close', $seguimiento))->assertRedirect();
        $this->assertDatabaseHas('seguimientos_adopcion', ['id' => $seguimiento->id, 'estado' => 'cerrado']);
    }

    public function test_reporting_an_incident_stops_the_tracking(): void
    {
        [$administrator, $seguimiento] = $this->acceptedTracking();
        $volunteer = $this->activate($administrator, $seguimiento);
        $visita = VisitaSeguimiento::create(['seguimiento_id' => $seguimiento->id, 'voluntario_id' => $volunteer->id, 'fecha_programada' => now()->toDateString(), 'estado' => 'programada']);

        // Al reportar la incidencia, la visita pendiente se cancela y el seguimiento queda detenido.
        $this->actingAs($volunteer)->post(route('seguimientos.incidencias.store', $seguimiento), $this->incidentData())->assertRedirect();
        $this->assertDatabaseMissing('visitas_seguimiento', ['id' => $visita->id]);
        $this->assertTrue($seguimiento->refresh()->detenidoPorIncidencia());

        // Ya no se programan visitas, no aparece en «Por cerrar» y no se puede cerrar.
        $this->actingAs($volunteer)->post(route('seguimientos.visitas.store', $seguimiento), ['fecha_programada' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('fecha_programada');
        $this->assertSame(0, $seguimiento->visitas()->count());
        $this->actingAs($volunteer)->get(route('seguimientos.show', $seguimiento))->assertOk()->assertSee('Seguimiento detenido por una incidencia');
        $this->assertSame([], SeguimientoAdopcion::query()->listosParaCerrar()->pluck('id')->all());
        $this->actingAs($administrator)->patch(route('admin.seguimientos.close', $seguimiento))->assertSessionHasErrors('cierre');
        $this->assertSame('activo', $seguimiento->refresh()->estado);
    }

    public function test_admin_list_filters_by_search_state_and_volunteer(): void
    {
        [$administrator, $asignado] = $this->acceptedTracking();
        [, $sinAsignar] = $this->acceptedTracking();
        $volunteer = $this->activate($administrator, $asignado);
        $mascotaAsignada = $asignado->solicitud->mascota->nombre;
        $mascotaSinAsignar = $sinAsignar->solicitud->mascota->nombre;
        $familia = $sinAsignar->solicitud->solicitante;

        $this->actingAs($administrator)->get(route('admin.seguimientos.index'))->assertOk()
            ->assertSee($mascotaAsignada)->assertSee($mascotaSinAsignar)->assertSee('2 seguimientos');
        $this->actingAs($administrator)->get(route('admin.seguimientos.index', ['estado' => 'sin_asignar']))
            ->assertSee($mascotaSinAsignar)->assertDontSee($mascotaAsignada)->assertSee('Asignar voluntario');
        $this->actingAs($administrator)->get(route('admin.seguimientos.index', ['voluntario' => $volunteer->id]))
            ->assertSee($mascotaAsignada)->assertDontSee($mascotaSinAsignar);
        $this->actingAs($administrator)->get(route('admin.seguimientos.index', ['buscar' => $mascotaAsignada]))
            ->assertSee($mascotaAsignada)->assertDontSee($mascotaSinAsignar);
        $this->actingAs($administrator)->get(route('admin.seguimientos.index', ['buscar' => $familia->apellidos]))
            ->assertSee($mascotaSinAsignar);
        $this->actingAs($administrator)->get(route('admin.seguimientos.index', ['estado' => 'inventado']))
            ->assertSessionHasErrors('estado');
    }

    private function acceptedTracking(): array
    {
        $administrator = User::factory()->create(['rol' => 'administrador']);
        $citizen = User::factory()->create(['rol' => 'ciudadano']);
        $mascota = DB::transaction(function () use ($administrator): Mascota {
            $mascota = Mascota::create(['nombre' => fake()->unique()->firstName(), 'especie' => 'perro', 'edad' => 2, 'edad_en' => 'años', 'sexo' => 'hembra', 'tamano' => 'mediano', 'estado' => 'disponible', 'registrado_por' => $administrator->id]);
            FotoMascota::create(['mascota_id' => $mascota->id, 'tipo' => 'foto', 'url' => 'test.jpg', 'es_principal' => true, 'orden' => 1]);

            return $mascota;
        });
        $solicitud = SolicitudAdopcion::create(['solicitante_id' => $citizen->id, 'mascota_id' => $mascota->id, 'estado' => 'pendiente', ...CuestionarioAdopcionDatos::registro()]);
        $this->completarAdopcionPorRutas($administrator, $solicitud);

        return [$administrator, $solicitud->seguimiento()->firstOrFail()];
    }

    private function activate(User $administrator, SeguimientoAdopcion $seguimiento): User
    {
        $volunteer = User::factory()->create(['rol' => 'voluntario']);
        $seguimiento->update(['voluntario_id' => $volunteer->id, 'estado' => 'activo', 'fecha_inicio' => now()]);

        return $volunteer;
    }

    private function visitData(array $data = []): array
    {
        return array_merge(['fecha_programada' => now()->toDateString()], $data);
    }

    private function incidentData(array $data = []): array
    {
        return array_merge(['tipo' => 'salud', 'descripcion' => 'Revisión necesaria'], $data);
    }
}
