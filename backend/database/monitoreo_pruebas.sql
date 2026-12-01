-- Proyecto 3: bitacora de monitoreo independiente de las tablas de negocio.
-- Origen 'simulacion' NO significa prueba ejecutada.
CREATE TABLE IF NOT EXISTS registros_monitoreo (
    id_registro BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    fecha_programada DATETIME NOT NULL,
    fecha_ejecucion DATETIME NULL,
    modulo VARCHAR(30) NOT NULL,
    prueba VARCHAR(80) NOT NULL,
    origen ENUM('simulacion', 'real') NOT NULL,
    resultado ENUM('exitosa', 'fallida') NOT NULL,
    codigo_http SMALLINT UNSIGNED NULL,
    duracion_ms INT UNSIGNED NULL,
    detalle VARCHAR(255) NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_registro),
    UNIQUE KEY uq_monitoreo_slot (origen, prueba, fecha_programada),
    KEY idx_monitoreo_origen_fecha (origen, fecha_programada),
    KEY idx_monitoreo_modulo_fecha (modulo, fecha_programada)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
