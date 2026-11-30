<?php
declare(strict_types=1);

require_once dirname(__DIR__) .
    '/repos/TecnicosRepositorio.php';

final class TecnicosServicio
{
    public function __construct(
        private TecnicosRepositorio $repositorio
    ) {
    }

    public function listar(): array
    {
        return $this->repositorio->listar();
    }

    public function buscar(int $id): array
    {
        $tecnico = $this->repositorio->buscar($id);

        if ($tecnico === null) {
            throw new OutOfBoundsException(
                'Técnico no encontrado.'
            );
        }

        return $tecnico;
    }

    public function detalle(int $id): array
    {
        $tecnico = $this->buscar($id);

        $tecnico['ordenes'] =
            $this->repositorio->listarOrdenes($id);

        return $tecnico;
    }

    public function crear(array $datos): int
    {
        $datosValidados = $this->validar($datos);

        return $this->repositorio->crear(
            $datosValidados
        );
    }

    public function actualizar(
        int $id,
        array $datos
    ): void {
        $tecnico = $this->buscar($id);

        if ($tecnico['estado'] === 'bloqueado') {
            throw new DomainException(
                'No se puede editar una cuenta bloqueada.'
            );
        }

        $this->repositorio->actualizar(
            $id,
            $this->validar($datos, $id)
        );
    }

    public function cambiarEstado(
        int $id,
        bool $activo
    ): void {
        $this->repositorio->cambiarEstado($id, $activo);
    }

    private function validar(
        array $datos,
        ?int $id = null
    ): array {
        $nombres = $this->texto($datos, 'nombres');
        $apellidos = $this->texto($datos, 'apellidos');
        $correo = strtolower(
            $this->texto($datos, 'correo')
        );
        $telefono = $this->texto($datos, 'telefono');
        $contrasena = $datos['contrasena'] ?? '';

        if ($nombres === '' || $apellidos === '') {
            throw new InvalidArgumentException(
                'Los nombres y apellidos son obligatorios.'
            );
        }

        if (
            mb_strlen($nombres) > 100 ||
            mb_strlen($apellidos) > 120
        ) {
            throw new InvalidArgumentException(
                'Los nombres o apellidos exceden la longitud permitida.'
            );
        }

        if (
            !filter_var($correo, FILTER_VALIDATE_EMAIL) ||
            strlen($correo) > 150
        ) {
            throw new InvalidArgumentException(
                'Ingresa un correo electrónico válido.'
            );
        }

        if ($this->repositorio->correoExiste($correo, $id)) {
            throw new DomainException(
                'El correo electrónico ya está registrado.'
            );
        }

        if (
            $telefono !== '' &&
            !preg_match('/^[0-9+(). -]{7,25}$/D', $telefono)
        ) {
            throw new InvalidArgumentException(
                'Ingresa un teléfono válido.'
            );
        }

        if (!is_string($contrasena)) {
            throw new InvalidArgumentException(
                'Contraseña inválida.'
            );
        }

        if ($id === null || $contrasena !== '') {
            if (
                strlen($contrasena) < 8 ||
                strlen($contrasena) > 72 ||
                str_contains($contrasena, "\0")
            ) {
                throw new InvalidArgumentException(
                    'La contraseña debe tener entre 8 y 72 bytes.'
                );
            }
        }

        $resultado = [
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'correo' => $correo,
            'telefono' => $telefono !== ''
                ? $telefono
                : null
        ];

        if ($contrasena !== '') {
            $resultado['contrasenaHash'] =
                password_hash(
                    $contrasena,
                    PASSWORD_DEFAULT
                );
        }

        return $resultado;
    }

    private function texto(
        array $datos,
        string $campo
    ): string {
        $valor = $datos[$campo] ?? '';

        if (!is_string($valor)) {
            throw new InvalidArgumentException(
                'Formato de campo inválido: ' . $campo
            );
        }

        return trim($valor);
    }
}
