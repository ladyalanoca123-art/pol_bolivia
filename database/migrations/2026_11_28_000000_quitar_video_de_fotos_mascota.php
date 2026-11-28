<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Quita de fotos_mascota los restos del video: la aplicación solo permite subir fotos (hasta 4 por mascota),
 * pero el esquema original (database/sql/pol_bolivia.sql) todavía admitía un video opcional.
 *
 * - fotos_mascota.tipo solo acepta 'foto' (la columna se conserva).
 * - Se elimina el índice idx_un_video_por_mascota y la restricción fotos_mascota_principal_solo_foto,
 *   que solo tenía sentido mientras existían videos.
 * - validar_limite_multimedia() deja de contemplar el límite de 1 video.
 *
 * Datos: la aplicación nunca permitió subir videos. Si aun así existiera alguno, la migración se detiene
 * sin cambiar nada, para que se revise antes de borrarlo.
 */
return new class extends Migration
{
    public function up(): void
    {
        $videos = DB::table('fotos_mascota')->where('tipo', 'video')->count();

        if ($videos > 0) {
            throw new RuntimeException("fotos_mascota tiene {$videos} video(s). Revísalos y elimínalos antes de ejecutar esta migración.");
        }

        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS idx_un_video_por_mascota;

            ALTER TABLE fotos_mascota
                DROP CONSTRAINT IF EXISTS fotos_mascota_principal_solo_foto,
                DROP CONSTRAINT IF EXISTS fotos_mascota_tipo_valido;

            ALTER TABLE fotos_mascota
                ADD CONSTRAINT fotos_mascota_tipo_valido CHECK (tipo = 'foto');

            CREATE OR REPLACE FUNCTION validar_limite_multimedia()
            RETURNS TRIGGER AS $$
            DECLARE
                cantidad INTEGER;
            BEGIN
                -- Serializa altas y cambios de fotos de la misma mascota.
                -- Sin este bloqueo dos transacciones simultáneas podrían superar el límite.
                PERFORM 1
                FROM mascotas
                WHERE id = NEW.mascota_id
                FOR UPDATE;

                SELECT COUNT(*)
                INTO cantidad
                FROM fotos_mascota
                WHERE mascota_id = NEW.mascota_id
                  AND id IS DISTINCT FROM NEW.id;

                IF cantidad >= 4 THEN
                    RAISE EXCEPTION
                        'Una mascota no puede tener más de 4 fotos';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);
    }

    /** Vuelve a admitir un video opcional por mascota, como en database/sql/pol_bolivia.sql. */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE fotos_mascota
                DROP CONSTRAINT IF EXISTS fotos_mascota_tipo_valido;

            ALTER TABLE fotos_mascota
                ADD CONSTRAINT fotos_mascota_tipo_valido CHECK (tipo IN ('foto', 'video')),
                ADD CONSTRAINT fotos_mascota_principal_solo_foto CHECK (tipo = 'foto' OR es_principal = FALSE);

            CREATE UNIQUE INDEX IF NOT EXISTS idx_un_video_por_mascota
                ON fotos_mascota(mascota_id)
                WHERE tipo = 'video';

            CREATE OR REPLACE FUNCTION validar_limite_multimedia()
            RETURNS TRIGGER AS $$
            DECLARE
                cantidad INTEGER;
            BEGIN
                PERFORM 1
                FROM mascotas
                WHERE id = NEW.mascota_id
                FOR UPDATE;

                IF NEW.tipo = 'foto' THEN
                    SELECT COUNT(*)
                    INTO cantidad
                    FROM fotos_mascota
                    WHERE mascota_id = NEW.mascota_id
                      AND tipo = 'foto'
                      AND id IS DISTINCT FROM NEW.id;

                    IF cantidad >= 4 THEN
                        RAISE EXCEPTION
                            'Una mascota no puede tener más de 4 fotos';
                    END IF;

                ELSIF NEW.tipo = 'video' THEN
                    SELECT COUNT(*)
                    INTO cantidad
                    FROM fotos_mascota
                    WHERE mascota_id = NEW.mascota_id
                      AND tipo = 'video'
                      AND id IS DISTINCT FROM NEW.id;

                    IF cantidad >= 1 THEN
                        RAISE EXCEPTION
                            'Una mascota no puede tener más de 1 video';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);
    }
};
