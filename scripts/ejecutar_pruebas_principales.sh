#!/usr/bin/env bash
# Ejecuta las regresiones y ampliación dentro del mismo entorno aislado.
set -uo pipefail
umask 077
sinWeb=0
for opcion in "$@"; do
  case "$opcion" in
    --sin-web) sinWeb=1 ;;
    --ayuda|-h) echo 'Uso: bash scripts/ejecutar_pruebas_principales.sh [--sin-web]'; exit 0 ;;
    *) echo "Opción desconocida: $opcion" >&2; exit 2 ;;
  esac
done
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 2
integrador=backend/pruebas/integracionHu05Hu10.php
extension=backend/pruebas/comprobacionesModulosPrincipales.php
if [[ ! -f schema.sql || ! -f backend/config/baseDatos.local.php || ! -f "$integrador" || ! -f "$extension" ]]; then
  echo 'ERROR: faltan schema.sql, configuración local o scripts del integrador.' >&2; exit 2
fi
command -v php >/dev/null || { echo 'Falta PHP' >&2; exit 2; }
carpetaLogs="${ALKIRA_CARPETA_LOGS:-$HOME/alkira-pruebas-logs}"
mkdir -p "$carpetaLogs" || exit 2
carpetaLogs="$(cd "$carpetaLogs" && pwd)" || exit 2
baseArchivo="$carpetaLogs/PRINCIPALES-V3-$(date +%Y%m%d-%H%M%S)-$$"
archivoLog="$baseArchivo.log"
archivoJson="$baseArchivo.json"
archivoResumen="$baseArchivo-RESUMEN.txt"
{
  echo '=== ALKIRA / TERCER PARCIAL / PRUEBAS PRINCIPALES V3 ==='
  echo "Fecha: $(date -Is)"
  echo "Rama: $(git branch --show-current 2>/dev/null || echo desconocida)"
  echo "Commit base: $(git rev-parse --short HEAD 2>/dev/null || echo desconocido)"
  echo 'Estado de archivos (incluye modificaciones no confirmadas):'
  git status --short 2>/dev/null || true
  echo 'Modo: misma BD efímera y autenticación que el integrador original.'
} | tee "$archivoLog"
for archivo in "$integrador" "$extension"; do
  php -l "$archivo" 2>&1 | tee -a "$archivoLog" || exit 2
done
argumentos=(--principales "--reporte=$archivoJson")
if (( ! sinWeb )); then
  if [[ ! -f AWP/dist/index.html || ! -f AWP/node_modules/cypress/bin/cypress ]]; then
    echo 'Falta la compilación AWP o Cypress instalado. Ejecuta npm run build en AWP (npm ci si faltan dependencias).' | tee -a "$archivoLog"
    exit 2
  fi
  argumentos+=(--web)
fi
php "$integrador" "${argumentos[@]}" 2>&1 | tee -a "$archivoLog"
codigos=("${PIPESTATUS[@]}")
resultado="${codigos[0]}"
if (( codigos[1] != 0 )); then resultado=1; fi
# No confundir una ejecución sin reporte o sin limpieza con un éxito.
if [[ ! -s "$archivoJson" ]] || ! php -r '$d=json_decode(file_get_contents($argv[1]),true); exit(is_array($d["resultados"]??null)&&isset($d["totales"]["fallidas"])?0:1);' "$archivoJson" || ! grep -Fq 'BD temporal eliminada; base de trabajo conservada.' "$archivoLog"; then
  resultado=1
fi
{
  echo '=== RESUMEN FINAL ALKIRA ==='
  echo "Fecha: $(date -Is)"
  grep -E '^ESQUEMA TEMPORAL COMPLETO|^RESULTADO:|^AMPLIACIÓN:|^BD temporal eliminada' "$archivoLog" || true
  if [[ -s "$archivoJson" ]]; then
    php -r '$d=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR); $m=[]; foreach($d["resultados"] as $r){$m[$r["modulo"]][$r["estado"]]=($m[$r["modulo"]][$r["estado"]]??0)+1;} foreach($m as $k=>$v)printf("%-16s %3d aprobadas / %3d fallidas / %3d omitidas\n",$k,$v["APROBADA"]??0,$v["FALLIDA"]??0,$v["OMITIDA"]??0);' "$archivoJson"
  else
    echo 'No se generó reporte de ampliación: revisar integración previa.'
  fi
  echo "Código de salida: $resultado"
  if (( resultado == 0 )); then echo 'Estado: PRUEBAS EJECUTADAS APROBADAS (revisar omitidas)'; else echo 'Estado: FALLAS O EJECUCIÓN INCOMPLETA'; fi
  echo 'Las omitidas no están acreditadas; lectura JSON no equivale al ciclo completo.'
  echo "Log: $archivoLog"
  echo "JSON: $archivoJson"
  echo "Diagnóstico privado PHP: $baseArchivo-servidor-php.log"
} | tee "$archivoResumen" | tee -a "$archivoLog"
exit "$resultado"
