-- Resultado global y por modulo, sin mezclar pruebas sinteticas con reales.
SELECT origen, modulo,
       COUNT(*) AS pruebas,
       SUM(resultado = 'exitosa') AS exitosas,
       SUM(resultado = 'fallida') AS fallidas,
       ROUND(100 * SUM(resultado = 'exitosa') / COUNT(*), 2) AS sli_porcentaje,
       ROUND(AVG(duracion_ms), 0) AS latencia_media_ms,
       MIN(fecha_programada) AS desde,
       MAX(fecha_programada) AS hasta
FROM registros_monitoreo
GROUP BY origen, modulo
ORDER BY origen, modulo;

-- Indicador de servicio sustentado SOLO en peticiones realmente ejecutadas.
SELECT COUNT(*) AS pruebas_reales,
       SUM(resultado = 'exitosa') AS reales_exitosas,
       SUM(resultado = 'fallida') AS reales_fallidas,
       ROUND(100 * SUM(resultado = 'exitosa') / NULLIF(COUNT(*), 0), 2) AS sli_real_porcentaje
FROM registros_monitoreo
WHERE origen = 'real';

-- Evidencia de las ultimas pruebas reales (no sinteticas).
SELECT id_registro, fecha_programada, fecha_ejecucion, modulo, prueba,
       resultado, codigo_http, duracion_ms, detalle
FROM registros_monitoreo
WHERE origen = 'real'
ORDER BY fecha_ejecucion DESC, id_registro DESC
LIMIT 100;

-- Cobertura real: numero de intervalos distintos con pruebas registradas.
SELECT COUNT(DISTINCT fecha_programada) AS intervalos_reales_registrados
FROM registros_monitoreo
WHERE origen = 'real';
