<?php
declare(strict_types=1);

/**
 * HU07: usa el mismo proceso y emisor FCM ya existentes en HU06.
 * Requiere Conexion.php, Hu07Repositorio.php y FcmHu06Servicio.php del proyecto.
 * No se ejecuta por sí solo y jamás cambia el Start Command de Railway.
 */
final class ProcesadorHu07Fcm
{
    private const TITULO_VOTACION = 'Nueva votación ALKIRA';
    private const BLOQUEO = 'alkira_hu07_fcm';

    public static function ejecutar(): int
    {
        if (getenv('ALKIRA_FCM_HU07_ACTIVO') !== '1') {
            return 0;
        }

        $desdeComunicado = self::enteroPositivo('ALKIRA_FCM_HU07_COMUNICADOS_DESDE_ID');
        $desdeAviso = self::enteroPositivo('ALKIRA_FCM_HU07_AVISOS_DESDE_ID');
        $masivo = getenv('ALKIRA_FCM_HU07_MASIVO') === '1';
        $usuarioPrueba = $masivo ? 0 : self::enteroPositivo('ALKIRA_FCM_HU07_USUARIO_PRUEBA_ID');
        $db = Conexion::obtenerConexion();
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $consulta = $db->prepare('SELECT GET_LOCK(:nombre, 0)');
        $consulta->execute(['nombre' => self::BLOQUEO]);
        if ((int) $consulta->fetchColumn() !== 1) {
            echo "HU07: otra ejecución ya está procesando la cola.\n";
            return 0;
        }

        try {
            // Los comunicados programados se publican en el proceso existente.
            // Esta parte crea los destinatarios una sola vez por comunicado.
            $repo = new Hu07Repositorio($db);
            $publicados = $repo->publicarProgramados();
            $emisor = new FcmHu06Servicio();
            $comunicados = self::enviarComunicados($db, $emisor, $desdeComunicado, $usuarioPrueba, $masivo);
            $votaciones = self::enviarVotaciones($db, $emisor, $desdeAviso, $usuarioPrueba, $masivo);
            echo "HU07: publicados=$publicados, push comunicados=$comunicados, push votaciones=$votaciones.\n";
            return 0;
        } finally {
            $liberar = $db->prepare('SELECT RELEASE_LOCK(:nombre)');
            $liberar->execute(['nombre' => self::BLOQUEO]);
        }
    }

    private static function enteroPositivo(string $nombre): int
    {
        $valor = getenv($nombre);
        if (!is_string($valor) || !ctype_digit($valor) || (int) $valor < 1) {
            throw new RuntimeException("HU07: falta un entero positivo en $nombre.");
        }
        return (int) $valor;
    }

    private static function tokens(PDO $db, int $usuario): array
    {
        $s = $db->prepare('SELECT token_fcm FROM hu07_dispositivos WHERE id_usuario = ? ORDER BY actualizado_en DESC LIMIT 3');
        $s->execute([$usuario]);
        return $s->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function enviarTokens(FcmHu06Servicio $fcm, array $tokens, string $titulo, string $mensaje): bool
    {
        $aceptados = 0;
        foreach ($tokens as $token) {
            try {
                $fcm->enviar((string) $token, $titulo, $mensaje);
                $aceptados++;
            } catch (Throwable $error) {
                // Nunca registrar token, credenciales ni respuesta completa del proveedor.
                error_log('HU07 FCM: fallo en un dispositivo (' . get_class($error) . ').');
            }
        }
        return $aceptados > 0;
    }

    private static function enviarComunicados(PDO $db, FcmHu06Servicio $fcm, int $desde, int $usuario, bool $masivo): int
    {
        $s = $db->prepare("SELECT e.id_envio, e.id_usuario, c.titulo, c.contenido
            FROM hu07_envios e
            INNER JOIN comunicados c ON c.id_comunicado = e.id_comunicado
            WHERE e.canal = 'push' AND e.estado = 'pendiente'
              AND c.estado = 'publicado' AND e.id_comunicado >= :desde
              AND (:masivo = 1 OR e.id_usuario = :usuario)
              AND EXISTS (SELECT 1 FROM hu07_dispositivos d WHERE d.id_usuario = e.id_usuario)
            ORDER BY e.id_envio ASC LIMIT 10");
        $s->bindValue(':desde', $desde, PDO::PARAM_INT);
        $s->bindValue(':masivo', $masivo ? 1 : 0, PDO::PARAM_INT);
        $s->bindValue(':usuario', $usuario, PDO::PARAM_INT);
        $s->execute();

        $reservar = $db->prepare("UPDATE hu07_envios SET estado = 'procesando', intentos = intentos + 1
            WHERE id_envio = ? AND estado = 'pendiente'");
        $terminar = $db->prepare("UPDATE hu07_envios SET estado = ?, ultimo_error = ?,
            fecha_envio = CASE WHEN ? = 'enviado' THEN NOW() ELSE NULL END
            WHERE id_envio = ? AND estado = 'procesando'");
        $enviados = 0;

        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $tokens = self::tokens($db, (int) $fila['id_usuario']);
            if (!$tokens) {
                continue;
            }
            $reservar->execute([(int) $fila['id_envio']]);
            if ($reservar->rowCount() !== 1) {
                continue;
            }
            $mensaje = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $fila['contenido']), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            $ok = self::enviarTokens($fcm, $tokens,
                mb_substr('ALKIRA · ' . (string) $fila['titulo'], 0, 100),
                mb_substr($mensaje, 0, 240));
            $estado = $ok ? 'enviado' : 'fallido';
            $terminar->execute([
                $estado,
                $ok ? null : 'Firebase no aceptó ningún envío; revisar configuración y dispositivos.',
                $estado,
                (int) $fila['id_envio'],
            ]);
            if ($ok) $enviados++;
        }
        return $enviados;
    }

    private static function enviarVotaciones(PDO $db, FcmHu06Servicio $fcm, int $desde, int $usuario, bool $masivo): int
    {
        $s = $db->prepare("SELECT n.id_notificacion, n.id_usuario, n.titulo, n.mensaje
            FROM notificaciones_push_log n
            WHERE n.titulo = :titulo AND n.estado_envio = 'pendiente'
              AND n.id_notificacion >= :desde
              AND (:masivo = 1 OR n.id_usuario = :usuario)
              AND EXISTS (SELECT 1 FROM hu07_dispositivos d WHERE d.id_usuario = n.id_usuario)
            ORDER BY n.id_notificacion ASC LIMIT 10");
        $s->bindValue(':titulo', self::TITULO_VOTACION);
        $s->bindValue(':desde', $desde, PDO::PARAM_INT);
        $s->bindValue(':masivo', $masivo ? 1 : 0, PDO::PARAM_INT);
        $s->bindValue(':usuario', $usuario, PDO::PARAM_INT);
        $s->execute();

        // Misma política que HU06: reservar como fallida antes de llamar a Firebase.
        // Ante un resultado incierto, no se reintenta automáticamente para evitar duplicados.
        $reservar = $db->prepare("UPDATE notificaciones_push_log SET estado_envio = 'fallida'
            WHERE id_notificacion = ? AND estado_envio = 'pendiente'");
        $confirmar = $db->prepare("UPDATE notificaciones_push_log SET estado_envio = 'enviada', fecha_envio = NOW()
            WHERE id_notificacion = ? AND estado_envio = 'fallida'");
        $enviados = 0;

        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $tokens = self::tokens($db, (int) $fila['id_usuario']);
            if (!$tokens) continue;
            $reservar->execute([(int) $fila['id_notificacion']]);
            if ($reservar->rowCount() !== 1) continue;
            if (self::enviarTokens($fcm, $tokens, (string) $fila['titulo'], (string) $fila['mensaje'])) {
                $confirmar->execute([(int) $fila['id_notificacion']]);
                if ($confirmar->rowCount() !== 1) {
                    throw new RuntimeException('HU07: Firebase aceptó un aviso sin confirmación en MySQL.');
                }
                $enviados++;
            }
        }
        return $enviados;
    }
}
