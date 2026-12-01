<?php
declare(strict_types=1);

final class TecnicosRepositorio
{
    public function __construct(private PDO $conexion)
    {
    }

    public function listar(): array
    {
        $consulta = $this->conexion->query(
            <<<'SQL'
            SELECT
                u.id_usuario AS idTecnico,
                u.nombres,
                u.apellidos,
                CONCAT_WS(' ', u.nombres, u.apellidos) AS nombreTecnico,
                u.correo,
                u.telefono,
                u.estado,
                u.activo,
                u.fecha_registro AS fechaRegistro,
                (
                    SELECT COUNT(*)
                    FROM asignacion_ordenes_trabajo a
                    WHERE a.id_tecnico = u.id_usuario
                ) AS totalOrdenes,
                (
                    SELECT COUNT(*)
                    FROM asignacion_ordenes_trabajo a
                    WHERE a.id_tecnico = u.id_usuario
                      AND a.estado IN (
                          'asignada',
                          'aceptada',
                          'en_proceso'
                      )
                ) AS ordenesPendientes,
                (
                    SELECT COUNT(*)
                    FROM asignacion_ordenes_trabajo a
                    WHERE a.id_tecnico = u.id_usuario
                      AND a.estado = 'completada'
                ) AS ordenesCompletadas
            FROM usuarios u
            WHERE u.tipo_usuario = 'tecnico'
            ORDER BY u.nombres, u.apellidos
            SQL
        );

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    public function buscar(int $id): ?array
    {
        $consulta = $this->conexion->prepare(
            "SELECT
                id_usuario AS idTecnico,
                nombres,
                apellidos,
                CONCAT_WS(' ', nombres, apellidos) AS nombreTecnico,
                correo,
                telefono,
                estado,
                activo,
                fecha_registro AS fechaRegistro
             FROM usuarios
             WHERE id_usuario = :id
               AND tipo_usuario = 'tecnico'"
        );

        $consulta->execute(['id' => $id]);

        return $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function listarOrdenes(int $id): array
    {
        $consulta = $this->conexion->prepare(
            <<<'SQL'
            SELECT
                a.id_asignacion AS idAsignacion,
                a.id_ticket AS idTicket,
                a.fecha_asignacion AS fechaAsignacion,
                a.descripcion_orden AS descripcionOrden,
                a.estado AS estadoOrden,
                t.estado AS estadoTicket,
                t.fecha_programada AS fechaProgramada,
                i.titulo,
                i.urgencia,
                p.numero_unidad AS numeroUnidad,
                inm.nombre AS nombreInmueble
            FROM asignacion_ordenes_trabajo a
            INNER JOIN tickets_mantenimiento t
                ON t.id_ticket = a.id_ticket
            INNER JOIN incidencias i
                ON i.id_incidencia = t.id_incidencia
            LEFT JOIN propiedades_unidades p
                ON p.id_unidad = i.id_unidad
            LEFT JOIN inmuebles inm
                ON inm.id_inmueble =
                    COALESCE(i.id_inmueble, p.id_inmueble)
            WHERE a.id_tecnico = :id
            ORDER BY a.fecha_asignacion DESC,
                     a.id_asignacion DESC
            SQL
        );

        $consulta->execute(['id' => $id]);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    public function correoExiste(
        string $correo,
        ?int $id = null
    ): bool {
        $sql = "SELECT COUNT(*)
                FROM usuarios
                WHERE correo = :correo";

        $parametros = ['correo' => $correo];

        if ($id !== null) {
            $sql .= " AND id_usuario <> :id";
            $parametros['id'] = $id;
        }

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute($parametros);

        return (int) $consulta->fetchColumn() > 0;
    }

    public function crear(array $datos): int
    {
        $consulta = $this->conexion->prepare(
            "INSERT INTO usuarios (
                nombres,
                apellidos,
                correo,
                telefono,
                contrasena_hash,
                tipo_usuario,
                estado,
                activo
            ) VALUES (
                :nombres,
                :apellidos,
                :correo,
                :telefono,
                :contrasenaHash,
                'tecnico',
                'activo',
                1
            )"
        );

        $consulta->execute($datos);

        return (int) $this->conexion->lastInsertId();
    }

    public function actualizar(
        int $id,
        array $datos
    ): void {
        $sql = "UPDATE usuarios SET
                    nombres = :nombres,
                    apellidos = :apellidos,
                    correo = :correo,
                    telefono = :telefono";

        if (isset($datos['contrasenaHash'])) {
            $sql .= ", contrasena_hash = :contrasenaHash";
        }

        $sql .= " WHERE id_usuario = :id
                  AND tipo_usuario = 'tecnico'";

        $datos['id'] = $id;

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute($datos);
    }

    public function cambiarEstado(
        int $id,
        bool $activo
    ): void {
        $this->conexion->beginTransaction();

        try {
            // Utiliza el mismo bloqueo de usuario que
            // OrdenesTrabajoRepositorio al asignar.
            $consulta = $this->conexion->prepare(
                "SELECT estado
                 FROM usuarios
                 WHERE id_usuario = :id
                   AND tipo_usuario = 'tecnico'
                 FOR UPDATE"
            );

            $consulta->execute(['id' => $id]);

            $estado = $consulta->fetchColumn();

            if ($estado === false) {
                throw new OutOfBoundsException(
                    'El técnico no existe.'
                );
            }

            if ($estado === 'bloqueado') {
                throw new DomainException(
                    'No se puede modificar una cuenta bloqueada.'
                );
            }

            if (!$activo) {
                $consulta = $this->conexion->prepare(
                    "SELECT COUNT(*)
                     FROM asignacion_ordenes_trabajo
                     WHERE id_tecnico = :id
                       AND estado IN (
                           'asignada',
                           'aceptada',
                           'en_proceso'
                       )"
                );

                $consulta->execute(['id' => $id]);

                if ((int) $consulta->fetchColumn() > 0) {
                    throw new DomainException(
                        'El técnico tiene órdenes pendientes. '
                        . 'Deben finalizarse antes de desactivarlo.'
                    );
                }
            }

            $consulta = $this->conexion->prepare(
                "UPDATE usuarios
                 SET activo = :activo,
                     estado = :estado
                 WHERE id_usuario = :id
                   AND tipo_usuario = 'tecnico'"
            );

            $consulta->execute([
                'activo' => $activo ? 1 : 0,
                'estado' => $activo ? 'activo' : 'inactivo',
                'id' => $id
            ]);

            $this->conexion->commit();

        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $error;
        }
    }
}
