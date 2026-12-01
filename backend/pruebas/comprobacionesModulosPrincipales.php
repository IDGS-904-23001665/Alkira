<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Se invoca antes de destruir la BD y servidor del integrador original.
function ejecutarComprobacionesPrincipales(PDO $db, string $base, string $admin, string $guardia,
    string $residente, int $idIncidencia, string $reporte, bool $conWeb, string $raiz, string $password): int
{
    $nombreBase = (string) $db->query('SELECT DATABASE()')->fetchColumn();
    if (!preg_match('/^alkira_pruebas_[a-f0-9]{12}$/D', $nombreBase)
        || !preg_match('~^http://127\.0\.0\.1:[0-9]+$~D', $base)) {
        throw new RuntimeException('La extensión exige la BD efímera y servidor local del integrador.');
    }
    $resultados = [];
    $registrar = static function (string $modulo, string $prueba, string $nivel, string $estado,
        string $detalle, ?int $http = null, ?float $ms = null) use (&$resultados): void {
        $resultados[] = compact('modulo', 'prueba', 'nivel', 'estado', 'detalle', 'http', 'ms');
        printf("%-8s | %-14s | %s | %s%s%s\n", $estado, $modulo, $prueba, $detalle,
            $http === null ? '' : " | HTTP $http", $ms === null ? '' : sprintf(' | %.1f ms', $ms));
    };
    $peticion = static function (string $modulo, string $prueba, string $ruta, array $esperados,
        ?string $cookie = null, ?string $bearer = null, ?callable $validar = null,
        string $nivel = 'Lectura JSON') use ($registrar): ?array {
        $inicio = hrtime(true);
        try {
            [$http, $datos, $cabecera, $cuerpo] = solicitar('GET', $ruta, null, $cookie, $bearer);
            $json = is_array($datos) && json_last_error() === JSON_ERROR_NONE;
            $tipoJson = preg_match('/^Content-Type:\s*application\/(?:[a-z0-9.+-]+\+)?json\b/im', $cabecera) === 1;
            $codigoValido = in_array($http, $esperados, true);
            $contenidoValido = $codigoValido && $json && $tipoJson && ($validar === null || $validar($datos));
            $correcta = $contenidoValido;
            $detalle = !$codigoValido ? 'Esperado HTTP ' . implode('/', $esperados) : (!$json || !$tipoJson ? 'Respuesta no es JSON válido con Content-Type JSON' : 'La estructura/identidad esperada no coincide');
            $registrar($modulo, $prueba, $nivel, $correcta ? 'APROBADA' : 'FALLIDA',
                $correcta ? 'Contrato comprobado' : $detalle,
                $http, (hrtime(true) - $inicio) / 1e6);
            return $correcta ? $datos : null;
        } catch (Throwable $error) {
            $registrar($modulo, $prueba, $nivel, 'FALLIDA', 'Error de petición o validación (' . get_class($error) . ')', null, (hrtime(true) - $inicio) / 1e6);
            return null;
        }
    };
    $coleccion = static fn(string $campo): Closure => static fn(array $datos): bool => isset($datos[$campo]) && is_array($datos[$campo]) && array_is_list($datos[$campo]);
    $denegada = static fn(array $datos): bool => isset($datos['mensaje']) && is_string($datos['mensaje']);
    $lectura = static function (string $modulo, string $nombre, string $ruta, string $rol,
        ?callable $validar = null) use ($peticion, $admin, $residente, $denegada): ?array {
        $peticion($modulo, "$nombre sin sesión", $ruta, [401, 403], null, null, $denegada, 'Seguridad HTTP');
        return $peticion($modulo, $nombre, $ruta, [200], $rol === 'admin' ? $admin : null,
            $rol === 'residente' ? $residente : null, $validar, $validar === null ? 'Lectura JSON (sin contrato específico)' : 'Lectura y contenido');
    };
    echo "\n=== AMPLIACIÓN EN LA MISMA BD TEMPORAL / MÓDULOS PRINCIPALES ===\n";
    $peticion('Infraestructura', 'Salud API', '/api/salud', [200], null, null,
        static fn(array $datos): bool => ($datos['estado'] ?? null) === 'disponible', 'Disponibilidad HTTP');
    $lectura('Autenticación', 'Identidad administrador', '/api/auth/yo', 'admin',
        static fn(array $d): bool => ($d['usuario']['tipoUsuario'] ?? null) === 'administrador');
    $lectura('Autenticación', 'Identidad inquilino', '/api/auth/yo-movil', 'residente',
        static fn(array $d): bool => ($d['usuario']['tipoUsuario'] ?? null) === 'inquilino' && (int)($d['usuario']['idUsuario'] ?? 0) === 3);
    $lectura('HU01', 'Catálogo de inmuebles', '/api/inmuebles', 'admin', $coleccion('inmuebles'));
    $lectura('HU01', 'Unidades de inmueble semilla', '/api/inmuebles/2/unidades', 'admin',
        static fn(array $d): bool => isset($d['unidades']) && in_array(1, array_map('intval', array_column($d['unidades'], 'idUnidad')), true));
    $lectura('HU01', 'Mi vivienda', '/api/movil/mi-vivienda', 'residente');
    $lectura('HU02', 'Adeudos pendientes', '/api/adeudos/pendientes', 'residente', $coleccion('adeudos'));
    $lectura('HU02', 'Historial de pagos', '/api/pagos/historial', 'residente');
    $lectura('HU02', 'Contratos propios', '/api/contratos', 'residente');
    $lectura('HU02', 'Contratos administrativos', '/api/administracion/contratos', 'admin');
    $lectura('HU02', 'Reglas de cobro', '/api/administracion/reglas-cobro', 'admin');
    $lectura('HU02', 'Conceptos de cobro', '/api/administracion/reglas-cobro/conceptos', 'admin');
    $peticion('HU02', 'Guardia no administra reglas', '/api/administracion/reglas-cobro', [403], $guardia, null, $denegada, 'Seguridad HTTP');
    $lectura('HU03', 'Comprobantes administrativos', '/api/comprobantes', 'admin', $coleccion('comprobantes'));
    $lectura('HU03', 'Adeudos para enviar comprobantes', '/api/comprobantes/adeudos-movil', 'residente');
    $peticion('HU03', 'Guardia sin acceso a comprobantes', '/api/comprobantes', [403], $guardia, null, $denegada, 'Seguridad HTTP');
    $peticion('HU03', 'Rechazo de ID de archivo inválido', '/api/comprobantes/archivo?id=0', [422], $admin, null, $denegada, 'Validación de entrada');
    $lectura('HU04', 'Bandeja de conciliación', '/api/conciliacion', 'admin');
    $peticion('HU04', 'Recibo móvil exige JWT', '/api/pagos/1/recibo-movil', [401], null, null, $denegada, 'Seguridad HTTP');
    $lectura('HU05', 'Incidencias propias', '/api/incidencias', 'residente',
        static fn(array $d): bool => isset($d['incidencias']) && count($d['incidencias']) > 0
            && count(array_filter($d['incidencias'], static fn(array $i): bool => (int)($i['idUsuarioReporta'] ?? 0) !== 3)) === 0);
    $ticket = null;
    try {
        $q = $db->prepare('SELECT id_ticket FROM tickets_mantenimiento WHERE id_incidencia = ?');
        $q->execute([$idIncidencia]);
        $ticket = (int) $q->fetchColumn();
        $registrar('HU06', 'Ticket generado por HU05', 'Persistencia MySQL', $ticket > 0 ? 'APROBADA' : 'FALLIDA',
            $ticket > 0 ? 'Existe ticket asociado a la incidencia de prueba' : 'No se encontró el ticket');
    } catch (Throwable $e) {
        $registrar('HU06', 'Ticket generado por HU05', 'Persistencia MySQL', 'FALLIDA', 'No se pudo consultar el ticket temporal');
    }
    $lectura('HU06', 'Tickets propios', '/api/tickets', 'residente', static fn(array $d): bool => isset($d['tickets']) && is_array($d['tickets']) && ($ticket > 0 ? in_array($ticket, array_map('intval', array_column($d['tickets'], 'idTicket')), true) : true));
    $lectura('HU06', 'Órdenes administrativas', '/api/mantenimiento/tickets', 'admin');
    $lectura('HU06', 'Técnicos disponibles', '/api/mantenimiento/tecnicos', 'admin');
    if ($ticket > 0) {
        $lectura('HU06', 'Historial de ticket propio', "/api/tickets/$ticket/historial", 'residente');
        $lectura('HU06', 'Materiales del ticket', "/api/mantenimiento/tickets/$ticket/materiales", 'admin');
    } else {
        $registrar('HU06', 'Historial y materiales del ticket', 'Lectura', 'OMITIDA', 'Sin ID de ticket verificable');
    }
    $lectura('HU07', 'Comunicados administrativos', '/api/hu07/comunicados', 'admin');
    $lectura('HU07', 'Avisos móviles', '/api/hu07/avisos', 'residente');
    $lectura('HU07', 'Votaciones administrativas', '/api/hu07/votaciones', 'admin');
    $lectura('HU07', 'Votaciones móviles', '/api/hu07/votaciones-movil', 'residente');
    try {
        $columnas = $db->query("SHOW INDEX FROM hu07_votos WHERE Key_name='uq_hu07_un_voto_por_unidad'")->fetchAll(PDO::FETCH_ASSOC);
        $valido = count($columnas) === 2 && count(array_filter($columnas, static fn(array $c): bool => (int)$c['Non_unique'] !== 0)) === 0;
        $registrar('HU07', 'Restricción de voto único', 'Integridad MySQL', $valido ? 'APROBADA' : 'FALLIDA', 'Índice único de dos columnas');
    } catch (Throwable $e) {
        $registrar('HU07', 'Restricción de voto único', 'Integridad MySQL', 'FALLIDA', 'Tabla/índice no disponible; revisar migración modulo7.sql');
    }
    $lectura('HU08', 'Indicadores KDD', '/api/kdd/indicadores', 'admin');
    $lectura('HU08', 'Analítica financiera', '/api/kdd/financiero', 'admin');
    $lectura('HU08', 'Analítica operativa', '/api/kdd/operativo', 'admin');
    $lectura('HU08', 'Resumen KDD móvil', '/api/kdd/movil/resumen', 'residente');
    // No invoca el proveedor IA ni envía notificaciones externas.
    $lectura('HU09', 'Catálogo FAQ administrativo', '/api/chatbot-admin/faqs', 'admin');
    $lectura('HU09', 'Conversaciones propias', '/api/chatbot/conversaciones', 'residente');
    $lectura('HU10', 'Pases QR propios', '/api/accesos-qr', 'residente');
    $peticion('HU10', 'Bitácora de caseta', '/api/accesos-qr/bitacora', [200], $guardia);
    $peticion('HU10', 'Residente no consulta bitácora', '/api/accesos-qr/bitacora', [403], null, $residente, $denegada, 'Seguridad HTTP');
    if ($conWeb) {
        echo "\n=== CYPRESS ADICIONAL / HU01 ===\n";
        $env = getenv();
        $env['CYPRESS_TEST_PASSWORD'] = $password;
        $env['CYPRESS_TEST_BASE_URL'] = $base;
        $proceso = proc_open(['node', $raiz . '/AWP/node_modules/cypress/bin/cypress', 'run', '--project', $raiz . '/AWP', '--spec', 'cypress/e2e/hu01-principales.cy.js', '--config', 'baseUrl=' . $base . ',supportFile=false,video=false,trashAssetsBeforeRuns=false'], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $canales, $raiz . '/AWP', $env);
        $codigo = is_resource($proceso) ? proc_close($proceso) : -1;
        $registrar('HU01', 'Alta web de inmueble y unidad + persistencia API', 'Cypress E2E', $codigo === 0 ? 'APROBADA' : 'FALLIDA', "Código de salida: $codigo");
    } else {
        $registrar('HU01', 'Alta web de inmueble y unidad', 'Cypress E2E', 'OMITIDA', 'Ejecución solicitada sin navegador');
    }
    foreach ([
        ['HU02', 'Generación mensual y aplicación de recargos'], ['HU03', 'Carga y preregistro de comprobante'],
        ['HU04', 'Aprobación/rechazo y recibo real'], ['HU06', 'Asignación, firma y cierre administrativo'],
        ['HU07', 'Publicación, votación y notificaciones'], ['HU08', 'Exactitud de cálculos KDD'],
        ['HU09', 'Respuesta del asistente con proveedor IA'], ['Android', 'Interfaz nativa Kotlin']
    ] as [$modulo, $prueba]) {
        $registrar($modulo, $prueba, 'Fuera de cobertura de esta versión', 'OMITIDA', 'No ejecutada; requiere pruebas/contratos adicionales');
    }
    $conteos = array_count_values(array_column($resultados, 'estado'));
    $resumen = ['fecha' => date(DATE_ATOM), 'entorno' => 'local-efimero', 'resultados' => $resultados,
        'totales' => ['aprobadas' => $conteos['APROBADA'] ?? 0, 'fallidas' => $conteos['FALLIDA'] ?? 0, 'omitidas' => $conteos['OMITIDA'] ?? 0]];
    if (file_put_contents($reporte, json_encode($resumen, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL, LOCK_EX) === false) {
        throw new RuntimeException('No se pudo escribir el reporte de la ampliación.');
    }
    printf("AMPLIACIÓN: %d aprobadas, %d fallidas, %d omitidas.\n", ...array_values($resumen['totales']));
    return $resumen['totales']['fallidas'];
}
