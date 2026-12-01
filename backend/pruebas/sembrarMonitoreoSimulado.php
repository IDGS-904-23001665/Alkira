<?php
declare(strict_types=1);

/**
 * PROYECTO 3 - Registros sintéticos para ensayar reportes y SLIs.
 * NO ejecuta solicitudes HTTP. No representa verificaciones históricas reales.
 * Ejecutar una vez por CLI, con autorización explícita.
 * Cada uno de los 2016 intervalos contiene 4 pruebas = 8064 registros.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once dirname(__DIR__) . '/config/Conexion.php';

if (getenv('ALKIRA_PERMITIR_DATOS_SINTETICOS') !== '1') {
    fwrite(STDERR, "Bloqueado: establece ALKIRA_PERMITIR_DATOS_SINTETICOS=1.\n");
    exit(1);
}

$pruebas = [
    ['modulo' => 'AWP', 'prueba' => 'Disponibilidad de pagina web', 'codigo' => 200],
    ['modulo' => 'API', 'prueba' => 'Salud de API', 'codigo' => 200],
    ['modulo' => 'HU02', 'prueba' => 'Proteccion de adeudos sin JWT', 'codigo' => 401],
    ['modulo' => 'HU06', 'prueba' => 'Proteccion de tickets sin JWT', 'codigo' => 401],
];

try {
    $conexion = Conexion::obtenerConexion();
    $baseActual = (string) $conexion->query('SELECT DATABASE()')->fetchColumn();
    $baseEsperada = (string) (getenv('ALKIRA_BASE_MONITOREO_ESPERADA') ?: '');
    if ($baseEsperada === '' || $baseActual !== $baseEsperada) {
        throw new RuntimeException('La base MySQL no coincide con ALKIRA_BASE_MONITOREO_ESPERADA.');
    }

    $zonaHoraria = new DateTimeZone('America/Mexico_City');
    $ahora = new DateTimeImmutable('now', $zonaHoraria);
    $ultimoIntervalo = $ahora->setTime(
        (int) $ahora->format('H'),
        intdiv((int) $ahora->format('i'), 5) * 5,
        0
    );
    $inicio = $ultimoIntervalo->modify('-7 days');

    $insertar = $conexion->prepare(
        'INSERT INTO registros_monitoreo
        (fecha_programada, fecha_ejecucion, modulo, prueba, origen,
         resultado, codigo_http, duracion_ms, detalle)
        VALUES (:fechaProgramada, NULL, :modulo, :prueba, \'simulacion\',
                :resultado, :codigoHttp, :duracionMs, :detalle)
        ON DUPLICATE KEY UPDATE id_registro = id_registro'
    );

    $conexion->beginTransaction();
    $registrosIntentados = 0;
    $registrosInsertados = 0;
    $fallosSinteticos = 0;

    for ($indice = 0; $indice < 2016; $indice++) {
        $fechaProgramada = $inicio->modify('+' . ($indice * 5) . ' minutes')
            ->format('Y-m-d H:i:s');

        foreach ($pruebas as $numeroPrueba => $prueba) {
            // Fallo de EJEMPLO, no observado: solo para probar las formulas del reporte.
            $fallida = (($indice + 53 * $numeroPrueba) % 337) === 0;
            $fallosSinteticos += $fallida ? 1 : 0;
            $duracionMs = 95 + (($indice * 31 + $numeroPrueba * 97) % 430);
            $insertar->execute([
                'fechaProgramada' => $fechaProgramada,
                'modulo' => $prueba['modulo'],
                'prueba' => $prueba['prueba'],
                'resultado' => $fallida ? 'fallida' : 'exitosa',
                'codigoHttp' => $fallida ? 503 : $prueba['codigo'],
                'duracionMs' => $fallida ? 3000 : $duracionMs,
                'detalle' => 'DATO SINTETICO; ninguna solicitud HTTP fue realizada',
            ]);
            $registrosIntentados++;
            $registrosInsertados += $insertar->rowCount() === 1 ? 1 : 0;
        }
    }
    $conexion->commit();

    echo "=== HISTORIAL SINTETICO ALKIRA ===\n";
    echo "Intervalos de 5 minutos: 2016\n";
    echo "Pruebas por intervalo: " . count($pruebas) . "\n";
    echo "Registros previstos: $registrosIntentados\n";
    echo "Registros nuevos: $registrosInsertados\n";
    echo "Fallos de ejemplo: $fallosSinteticos\n";
    echo "Origen: simulacion. fecha_ejecucion: NULL.\n";
    echo "Periodo: " . $inicio->format('Y-m-d H:i:s') . ' a ' .
        $inicio->modify('+10075 minutes')->format('Y-m-d H:i:s') . " (Mexico_City)\n";

} catch (Throwable $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    fwrite(STDERR, 'ERROR: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
