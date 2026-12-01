# ALKIRA — Tercer parcial / pruebas principales V3

Esta versión sustituye el ejecutor del paquete anterior. El monitor anterior abría un segundo PHP sin autenticación local y provocaba HTTP 500. Ahora la ampliación usa la misma BD temporal, JWT, usuarios de prueba y servidor que `integracionHu05Hu10.php`. El modo original sin `--principales` se conserva. No se cambian los controladores, repositorios, pantallas ni los Cypress HU05/HU10 existentes.

## Ejecutar
Desde la raíz de la copia local de pruebas, después de descomprimir este ZIP:

```bash
php -l backend/pruebas/integracionHu05Hu10.php
php -l backend/pruebas/comprobacionesModulosPrincipales.php
node --check AWP/cypress/e2e/hu01-principales.cy.js
bash -n scripts/ejecutar_pruebas_principales.sh
bash scripts/ejecutar_pruebas_principales.sh
echo "Resultado final: $?"
```

Requiere PHP 8.1+ con PDO MySQL, curl, fileinfo; MySQL local con permisos de creación/eliminación de BD temporal, configuración `backend/config/baseDatos.local.php`, `schema.sql` y migraciones de la integración original, Node, Cypress y `AWP/dist/index.html`. Si falta el build, ejecutar `(cd AWP && npm run build)` y `npm ci` solo si faltan dependencias. `--sin-web` permite omitir Cypress; no acredita interfaz.

## Cobertura y límites

- Regresiones HU05/HU10 originales: mismas comprobaciones y cuatro escenarios Cypress (si se usa web). La ampliación se ejecuta después, antes del cierre del entorno temporal. Un fallo de la integración original detiene la ampliación.
- HU01: inmuebles/unidades, consulta vivienda; nuevo Cypress de alta de inmueble y unidad con verificación de persistencia, adaptado de `inquilinos.cy.js`. No se ejecuta la asignación a un inquilino existente para evitar alterar la precondición de unidad única.
- HU02: adeudos, historial, contratos, reglas y conceptos; seguridad. No genera adeudos ni aplica recargos.
- HU03: comprobantes, consulta móvil y validación de ID inválido. No carga ni preregistra.
- HU04: bandeja y protección de recibos. No aprueba/rechaza pagos.
- HU05: integración original y lectura propia con identidad comprobada.
- HU06: relación incidencia-ticket en MySQL, lista propia, historial, administración y materiales. No asigna, firma o cierra.
- HU07: lectura de comunicados/votaciones, índice único de votos. No publica, vota ni envía push.
- HU08: consultas JSON KDD, no exactitud aritmética.
- HU09: consultas FAQ/conversaciones, no llamadas al proveedor de IA.
- HU10: integración original y controles de bitácora.
- Android: se verifica la API consumida por móvil, no la interfaz Kotlin.

Las rutas se contrastaron con `backend/public/index.php`; la estructura JSON se verifica específicamente donde el ZIP proporcionó ejemplos suficientes. Una lectura sin contrato específico solo demuestra que el endpoint autorizado responde JSON con HTTP esperado. Una omisión no es éxito. Fallos nuevos se acumulan y reportan; no se convierte HTTP 500 en prueba correcta. V3 importa los 11 archivos SQL revisados del repositorio en la BD efímera, incluida la estructura de reglas/recargos, seguimiento HU06, HU07, KDD y FAQ. El SQL de monitoreo no es requisito de esta suite. No importa SQL sobre la BD de trabajo. Si falta un archivo u objeto requerido, detiene las pruebas con error explícito.

## Evidencias
`~/alkira-pruebas-logs/PRINCIPALES-V3-*.log`, `.json`, `-RESUMEN.txt`, `-servidor-php.log` (diagnóstico privado). Capturas Cypress en `AWP/cypress/screenshots/`. JSON de ampliación no incluye cuerpos HTTP, contraseñas o JWT; no publicar el log privado del servidor sin revisar. El log principal contiene el commit base y estado de archivos, no presupone un árbol limpio. Código 0 = pruebas ejecutadas exitosas; 1 = fallo/incompleto; 2 = precondición (algunas precondiciones de PHP se consolidan como 1). Las omitidas requieren revisión. La limpieza de BD es verificada por el ejecutor.

## Railway (opcional y separado)

```bash
bash scripts/monitorear_disponibilidad_railway.sh https://TU-API.up.railway.app
```
Solo GET HTTPS y sin credenciales. Prueba salud HTTP y rechazo anónimo de rutas protegidas; no acredita datos o flujos. Para una revisión autenticada HU02/HU06 ya existe `backend/pruebas/probarIntegracionRailway.sh`, que pide credenciales de forma interactiva. No ejecutar pruebas de escritura sobre Railway.

## Automatización GitHub Actions

- `.github/workflows/pruebas-principales.yml`: push en main/feature, PR a main, ejecución manual y diaria a las 13:17 UTC (07:17 en Ciudad de México). MySQL 8.0 de servicio aislado, PHP 8.3, Node 24, npm ci, build, PHP y Cypress. Requiere que el repositorio tenga AWP/package-lock.json, código completo y que Actions esté habilitado. No usa datos ni secretos de Railway. La contraseña del MySQL desechable de CI es ficticia. Los fallos conservan código no cero. Logs, JSON, resumen y capturas disponibles en Artifacts durante 14 días; se excluye el diagnóstico PHP privado.
- `.github/workflows/monitoreo-railway.yml`: ejecución manual y cada hora al minuto 37; solo salud y denegaciones sin sesión. En GitHub Settings > Secrets and variables > Actions > Variables, crear `ALKIRA_RAILWAY_URL` con la URL pública HTTPS de la API, sin `/api` al final. No es un secreto; no configurar contraseña ni JWT. Si falta la variable, la ejecución falla con mensaje de configuración. No se despliega ni modifica Railway.
- Los cron operan desde la rama predeterminada, después de que se integre el PR. GitHub puede retrasarlos; revisar cuota de minutos/almacenamiento. La frecuencia es propuesta, modificable. Las ejecuciones manuales dependen de que el workflow exista en la rama predeterminada.

## Validación y límites V3

Se revisaron los 11 SQL compartidos y el orden de dependencias. La sintaxis y el separador SQL se verifican localmente; no equivale a ejecutar MySQL 8 o CI. La ejecución real de V3 y la primera corrida en GitHub quedan pendientes. La V2 aprobó 72 comprobaciones originales, 60 adicionales, 5/5 Cypress; tuvo 12 fallidas y 8 omitidas. No afirmar 0 fallos en V3 antes de ejecutarlo. Se mantienen las 8 omisiones explícitas. No se incluye código de producción, credenciales, datos de trabajo ni migraciones duplicadas en el ZIP. Los archivos V1 quedan sin uso y pueden retirarse antes del commit si eran exclusivamente del paquete anterior.
