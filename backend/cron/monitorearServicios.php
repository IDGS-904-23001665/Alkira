<?php
declare(strict_types=1);

/**
 * PROYECTO 3 - Monitoreo real, de solo lectura, seguro para produccion.
 * Guarda resultados en MySQL y resume por stdout para Railway Logs.
 * Destinado a ejecutarse en cron cada 5 minutos, SIN alterar datos de negocio.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once dirname(__DIR__) . '/config/Conexion.php';

$baseApi = rtrim(
    (string) (getenv('ALKIRA_URL_API_MONITOREO') ?: 'https://api-php-production-0578dc22.up.railway.app'),
    '/'
);
$baseWeb = rtrim(
    (string) (getenv('ALKIRA_URL_AWP_MONITOREO') ?: 'https://awp-production-351364fe.up.railway.app'),
    '/'
);

$pruebas = [
    ['modulo' => 'AWP', 'prueba' => 'Disponibilidad de pagina web', 'url' => $baseWeb . '/', 'esperado' => 200, 'contenido' => '<html'],
    ['modulo' => 'API', 'prueba' => 'Salud de API', 'url' => $baseApi . '/api/salud', 'esperado' => 200, 'contenido' => '"disponible"'],
    ['modulo' => 'HU02', 'prueba' => 'Proteccion de adeudos sin JWT', 'url' => $baseApi . '/api/adeudos/pendientes', 'esperado' => 401, 'contenido' => null],
    ['modulo' => 'HU06', 'prueba' => 'Proteccion de tickets sin JWT', 'url' => $baseApi . '/api/tickets', 'esperado' => 401, 'contenido' => null],
];

function obtenerEstadoHttp(array $cabeceras): int
{
    $codigoHttp = 0;
    foreach ($cabeceras as $cabecera) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', $cabecera, $coincidencias) === 1) {
            $codigoHttp = (int) $coincidencias[1];
        }
    }
    return $codigoHttp;
}

function ejecutarPruebaHttp(array $prueba): array
{
    $contexto = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 15,
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "Accept: application/json, text/html\r\nCache-Control: no-cache\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $inicio = microtime(true);
    $contenido = @file_get_contents($prueba['url'], false, $contexto);
    $duracionMs = (int) round((microtime(true) - $inicio) * 1000);
    $cabeceras = $http_response_header ?? [];
    $codigoHttp = obtenerEstadoHttp($cabeceras);

    $codigoCorrecto = $codigoHttp === $prueba['esperado'];
    $contenidoCorrecto = $prueba['contenido'] === null
        || ($contenido !== false && stripos($contenido, $prueba['contenido']) !== false);
    $correcta = $contenido !== false && $codigoCorrecto && $contenidoCorrecto;
    $detalle = $correcta
        ? 'Solicitud HTTP real validada'
        : 'Respuesta inesperada; HTTP ' . $codigoHttp .
          '; esperado ' . $prueba['esperado'] .
          ($contenidoCorrecto ? '' : '; contenido no coincidente');

    return [
        'resultado' => $correcta ? 'exitosa' : 'fallida',
        'codigoHttp' => $codigoHttp,
        'duracionMs' => $duracionMs,
        'detalle' => $detalle,
    ];
}

try {
    $conexion = Conexion::obtenerConexion();
    $baseActual = (string) $conexion->query('SELECT DATABASE()')->fetchColumn();
    $baseEsperada = (string) (getenv('ALKIRA_BASE_MONITOREO_ESPERADA') ?: '');
    if ($baseEsperada === '' || $baseActual !== $baseEsperada) {
        throw new RuntimeException('Base MySQL no autorizada para monitoreo.');
    }

    $zonaHoraria = new DateTimeZone('America/Mexico_City');
    $ahora = new DateTimeImmutable('now', $zonaHoraria);
    $fechaProgramada = $ahora->setTime(
        (int) $ahora->format('H'),
        intdiv((int) $ahora->format('i'), 5) * 5,
        0
    )->format('Y-m-d H:i:s');

    $insertar = $conexion->prepare(
        'INSERT INTO registros_monitoreo
        (fecha_programada, fecha_ejecucion, modulo, prueba, origen,
         resultado, codigo_http, duracion_ms, detalle)
        VALUES (:fechaProgramada, :fechaEjecucion, :modulo, :prueba, \'real\',
                :resultado, :codigoHttp, :duracionMs, :detalle)
        ON DUPLICATE KEY UPDATE id_registro = id_registro'
    );

    $correctas = 0;
    $fallidas = 0;
    foreach ($pruebas as $prueba) {
        $resultado = ejecutarPruebaHttp($prueba);
        $fechaEjecucion = (new DateTimeImmutable('now', $zonaHoraria))->format('Y-m-d H:i:s');
        $insertar->execute([
            'fechaProgramada' => $fechaProgramada,
            'fechaEjecucion' => $fechaEjecucion,
            'modulo' => $prueba['modulo'],
            'prueba' => $prueba['prueba'],
            'resultado' => $resultado['resultado'],
            'codigoHttp' => $resultado['codigoHttp'],
            'duracionMs' => $resultado['duracionMs'],
            'detalle' => $resultado['detalle'],
        ]);
        $correctas += $resultado['resultado'] === 'exitosa' ? 1 : 0;
        $fallidas += $resultado['resultado'] === 'fallida' ? 1 : 0;
        echo '[MONITOREO REAL] ' . $fechaEjecucion . ' ' . $prueba['modulo'] .
            ' ' . $resultado['resultado'] . ' HTTP=' . $resultado['codigoHttp'] .
            ' ms=' . $resultado['duracionMs'] . PHP_EOL;
    }
    echo "[MONITOREO REAL] Intervalo=$fechaProgramada correctas=$correctas fallidas=$fallidas\n";
    exit($fallidas > 0 ? 1 : 0);

} catch (Throwable $error) {
    fwrite(STDERR, '[MONITOREO ERROR] ' . $error->getMessage() . PHP_EOL);
    exit(2);
}
