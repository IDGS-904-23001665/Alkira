<?php
declare(strict_types=1);

require_once dirname(__DIR__) .
    '/services/TecnicosServicio.php';

final class TecnicosControlador
{
    public function __construct(
        private TecnicosServicio $servicio
    ) {
    }

    public function procesar(
        string $metodo,
        string $ruta,
        array $usuario
    ): void {
        if (
            ($usuario['tipoUsuario'] ?? null)
            !== 'administrador'
        ) {
            $this->responder(403, [
                'mensaje' =>
                    'Solo administración puede gestionar técnicos.'
            ]);
            return;
        }

        try {
            // Protección para las operaciones que modifican datos.
            if (in_array(
                $metodo,
                ['POST', 'PUT', 'PATCH', 'DELETE'],
                true
            )) {
                if (
                    ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')
                        === 'cross-site'
                    || ($_SERVER['HTTP_X_ALKIRA_WEB'] ?? '')
                        !== '1'
                ) {
                    $this->responder(403, [
                        'mensaje' => 'Solicitud no permitida.'
                    ]);
                    return;
                }
            }

            if ($ruta === '/api/administracion/tecnicos') {
                if ($metodo === 'GET') {
                    $this->responder(200, [
                        'tecnicos' => $this->servicio->listar()
                    ]);
                    return;
                }

                if ($metodo === 'POST') {
                    $id = $this->servicio->crear(
                        $this->leerJson()
                    );

                    $this->responder(201, [
                        'mensaje' =>
                            'Técnico registrado correctamente.',
                        'idTecnico' => $id
                    ]);
                    return;
                }
            }

            if (preg_match(
                '#^/api/administracion/tecnicos/([1-9][0-9]*)(/reactivar)?$#D',
                $ruta,
                $coincidencias
            ) === 1) {
                $id = (int) $coincidencias[1];

                $reactivar =
                    ($coincidencias[2] ?? '')
                    === '/reactivar';

                if ($reactivar && $metodo === 'PATCH') {
                    $this->servicio->cambiarEstado(
                        $id,
                        true
                    );

                    $this->responder(200, [
                        'mensaje' =>
                            'Técnico reactivado correctamente.'
                    ]);
                    return;
                }

                if (!$reactivar && $metodo === 'GET') {
                    $this->responder(200, [
                        'tecnico' =>
                            $this->servicio->detalle($id)
                    ]);
                    return;
                }

                if (!$reactivar && $metodo === 'PUT') {
                    $this->servicio->actualizar(
                        $id,
                        $this->leerJson()
                    );

                    $this->responder(200, [
                        'mensaje' =>
                            'Técnico actualizado correctamente.'
                    ]);
                    return;
                }

                if (!$reactivar && $metodo === 'DELETE') {
                    $this->servicio->cambiarEstado(
                        $id,
                        false
                    );

                    $this->responder(200, [
                        'mensaje' =>
                            'Técnico desactivado correctamente.'
                    ]);
                    return;
                }
            }

            $this->responder(405, [
                'mensaje' => 'Método no permitido.'
            ]);

        } catch (OutOfBoundsException $error) {
            $this->responder(404, [
                'mensaje' => $error->getMessage()
            ]);

        } catch (InvalidArgumentException $error) {
            $this->responder(422, [
                'mensaje' => $error->getMessage()
            ]);

        } catch (DomainException $error) {
            $this->responder(409, [
                'mensaje' => $error->getMessage()
            ]);

        } catch (PDOException $error) {
            error_log($error->getMessage());

            $duplicado =
                ($error->errorInfo[1] ?? null) === 1062;

            $this->responder(
                $duplicado ? 409 : 500,
                [
                    'mensaje' => $duplicado
                        ? 'El correo ya está registrado.'
                        : 'No fue posible procesar los datos del técnico.'
                ]
            );
        }
    }

    private function leerJson(): array
    {
        if (preg_match(
            '~^application/json(?:\s*;|\s*$)~i',
            (string) ($_SERVER['CONTENT_TYPE'] ?? '')
        ) !== 1) {
            throw new InvalidArgumentException(
                'Se requiere una solicitud JSON.'
            );
        }

        $contenido = file_get_contents(
            'php://input',
            false,
            null,
            0,
            8193
        );

        if (
            $contenido === false ||
            strlen($contenido) > 8192
        ) {
            throw new InvalidArgumentException(
                'Cuerpo de solicitud inválido.'
            );
        }

        try {
            $datos = json_decode(
                $contenido,
                true,
                32,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            throw new InvalidArgumentException(
                'JSON inválido.'
            );
        }

        if (!is_array($datos) || array_is_list($datos)) {
            throw new InvalidArgumentException(
                'Se espera un objeto JSON.'
            );
        }

        return $datos;
    }

    private function responder(
        int $codigo,
        array $datos
    ): void {
        http_response_code($codigo);

        echo json_encode(
            $datos,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }
}
