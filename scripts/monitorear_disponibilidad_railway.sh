#!/usr/bin/env bash
# Monitor de disponibilidad externo, sin credenciales ni escrituras.
set -uo pipefail
umask 077
url="${1:-}"
url="${url%/}"
if [[ ! "$url" =~ ^https://[a-zA-Z0-9.-]+(:443)?$ ]]; then
  echo 'Uso: bash scripts/monitorear_disponibilidad_railway.sh https://TU-API.up.railway.app' >&2; exit 2
fi
for programa in curl php; do command -v "$programa" >/dev/null || exit 2; done
carpeta="${ALKIRA_CARPETA_LOGS:-$HOME/alkira-pruebas-logs}"
mkdir -p "$carpeta" || exit 2
log="$carpeta/RAILWAY-$(date +%Y%m%d-%H%M%S)-$$.log"
temporal="$(mktemp)" || exit 2
trap 'rm -f "$temporal"' EXIT
fallidas=0
{
  echo "=== ALKIRA / DISPONIBILIDAD RAILWAY / $(date -Is) ==="
  echo "Destino: $url"
  for ruta in /api/salud /api/auth/yo /api/auth/yo-movil /api/adeudos/pendientes /api/tickets /api/comprobantes /api/conciliacion /api/incidencias /api/hu07/comunicados /api/chatbot/conversaciones /api/accesos-qr; do
    : > "$temporal"
    datos="$(curl --proto '=https' --silent --show-error --connect-timeout 8 --max-time 20 --output "$temporal" --write-out '%{http_code} %{time_total}' "$url$ruta")"
    codigoCurl=$?
    read -r codigo segundos <<< "$datos"
    correcto=0
    if (( codigoCurl == 0 )); then
      if [[ "$ruta" == /api/salud ]]; then
        if [[ "$codigo" == 200 ]] && php -r '$d=json_decode(file_get_contents($argv[1]),true); exit(($d["estado"]??null)==="disponible"?0:1);' "$temporal"; then correcto=1; fi
      elif [[ "$codigo" == 401 || "$codigo" == 403 ]] && php -r '$d=json_decode(file_get_contents($argv[1]),true); exit(is_array($d)?0:1);' "$temporal"; then correcto=1; fi
    fi
    if (( correcto )); then estado=APROBADA; else estado=FALLIDA; ((fallidas+=1)); fi
    printf '%-8s | %-32s | HTTP %s | %s s\n' "$estado" "$ruta" "${codigo:-000}" "${segundos:-N/D}"
  done
  echo "Fallas: $fallidas. Salud HTTP y protección anónima; NO acredita BD ni funcionalidad autenticada."
  echo "Log: $log"
} | tee "$log"
resultadoTuberia=$?
if (( resultadoTuberia != 0 )); then exit 1; fi
# El bloque anterior es una subshell de la tubería: obtener resultado del log.
if grep -q '^FALLIDA' "$log" || ! grep -q '^Fallas:' "$log"; then exit 1; fi
exit 0
