<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cómo terminó cada seguimiento cerrado: «completa» (la mascota se queda con la familia) o «devolucion» (la mascota
 * fue recogida y volvió a la fundación, por ejemplo tras una incidencia). Lo elige el administrador al cerrar.
 * Solo las completas forman parte del Historial de adopciones.
 *
 * La mascota devuelta sigue en estado «adoptada» (proteger_estado_mascota no permite cambiarlo): necesita tiempo de
 * recuperación en el refugio antes de publicarse de nuevo, y volver a ponerla en adopción queda como mejora futura.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE seguimientos_adopcion ADD COLUMN resultado_cierre VARCHAR(20) NULL');

        // Los seguimientos que ya estaban cerrados terminaron con la mascota en su hogar.
        DB::statement("UPDATE seguimientos_adopcion SET resultado_cierre = 'completa' WHERE estado = 'cerrado'");

        DB::statement(
            'ALTER TABLE seguimientos_adopcion ADD CONSTRAINT seguimientos_resultado_cierre_valido '
            ."CHECK (resultado_cierre IS NULL OR resultado_cierre IN ('completa', 'devolucion'))"
        );
        // Un seguimiento cerrado siempre dice cómo terminó; uno abierto, todavía no.
        DB::statement(
            'ALTER TABLE seguimientos_adopcion ADD CONSTRAINT seguimientos_resultado_solo_al_cerrar '
            ."CHECK ((estado = 'cerrado') = (resultado_cierre IS NOT NULL))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE seguimientos_adopcion DROP CONSTRAINT IF EXISTS seguimientos_resultado_solo_al_cerrar');
        DB::statement('ALTER TABLE seguimientos_adopcion DROP CONSTRAINT IF EXISTS seguimientos_resultado_cierre_valido');
        DB::statement('ALTER TABLE seguimientos_adopcion DROP COLUMN IF EXISTS resultado_cierre');
    }
};
