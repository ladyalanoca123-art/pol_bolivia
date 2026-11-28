<?php

namespace Tests\Feature;

use App\Models\FotoMascota;
use App\Models\Mascota;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Migración 2026_11_28: fotos_mascota solo admite fotos (hasta 4 por mascota); ya no quedan restos del video.
 */
class QuitarVideoFotosMascotaTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRACION = 'migrations/2026_11_28_000000_quitar_video_de_fotos_mascota.php';

    public function test_no_se_puede_guardar_un_video(): void
    {
        $mascota = $this->mascota();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('fotos_mascota_tipo_valido');

        $this->foto($mascota, 1, 'video');
    }

    public function test_se_mantiene_el_limite_de_cuatro_fotos(): void
    {
        $mascota = $this->mascota();
        foreach (range(1, 4) as $orden) {
            $this->foto($mascota, $orden);
        }

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Una mascota no puede tener más de 4 fotos');

        $this->foto($mascota, 5);
    }

    public function test_no_quedan_restos_del_video_en_el_esquema(): void
    {
        $this->assertFalse(DB::table('pg_indexes')->where('indexname', 'idx_un_video_por_mascota')->exists());
        $this->assertFalse(DB::table('pg_constraint')->where('conname', 'fotos_mascota_principal_solo_foto')->exists());

        foreach (DB::select("select proname, prosrc from pg_proc p join pg_namespace n on n.oid = p.pronamespace where n.nspname = 'public'") as $funcion) {
            $this->assertStringNotContainsStringIgnoringCase('video', $funcion->prosrc, $funcion->proname);
        }
    }

    public function test_la_migracion_se_puede_revertir_y_volver_a_aplicar(): void
    {
        $migracion = require database_path(self::MIGRACION);

        $migracion->down();
        $this->assertTrue(DB::table('pg_indexes')->where('indexname', 'idx_un_video_por_mascota')->exists());
        $this->assertStringContainsString('video', DB::selectOne("select prosrc from pg_proc where proname = 'validar_limite_multimedia'")->prosrc);

        $migracion->up();
        $this->assertFalse(DB::table('pg_indexes')->where('indexname', 'idx_un_video_por_mascota')->exists());
        $this->assertStringNotContainsString('video', DB::selectOne("select prosrc from pg_proc where proname = 'validar_limite_multimedia'")->prosrc);
    }

    public function test_la_migracion_se_detiene_si_existe_algun_video(): void
    {
        $migracion = require database_path(self::MIGRACION);
        $migracion->down();
        $this->foto($this->mascota(), 1, 'video');

        try {
            $migracion->up();
            $this->fail('up() debía detenerse al encontrar un video.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1 video(s)', $e->getMessage());
        }

        $this->assertSame(1, FotoMascota::where('tipo', 'video')->count());
    }

    private function mascota(): Mascota
    {
        // El trigger diferido de foto principal solo valida al confirmar (COMMIT); la transacción de la prueba no confirma.
        return Mascota::create([
            'nombre' => 'Luna', 'especie' => 'perro', 'edad' => 2, 'edad_en' => 'años', 'sexo' => 'hembra',
            'tamano' => 'mediano', 'estado' => 'disponible',
            'registrado_por' => User::factory()->create(['rol' => 'administrador'])->id,
        ]);
    }

    private function foto(Mascota $mascota, int $orden, string $tipo = 'foto'): FotoMascota
    {
        return FotoMascota::create([
            'mascota_id' => $mascota->id, 'tipo' => $tipo, 'url' => "mascotas/{$tipo}{$orden}.jpg",
            'es_principal' => false, 'orden' => $orden,
        ]);
    }
}
