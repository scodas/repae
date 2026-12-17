#!/usr/bin/env bash
# Uso desde la PC: ssh repae bash -s < scripts/comparar-prueba.sh
# Corre en el servidor: compara páginas de producción y de la copia de prueba.
set -u
cd ~/prueba.repae.org.py
UID_ADMIN=$(wp user list --role=administrator --field=ID --number=1)
CK=$(wp eval '
$u='"$UID_ADMIN"'; $exp=time()+3600;
echo LOGGED_IN_COOKIE," ",wp_generate_auth_cookie($u,$exp,"logged_in")," ",SECURE_AUTH_COOKIE," ",wp_generate_auth_cookie($u,$exp,"secure_auth");')
set -- $CK; LN=$1; LV=$2; SN=$3; SV=$4
UA='Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/131 Safari/537.36'
printf '%-22s | %-24s | %-24s\n' "Ruta" "Producción (código, KB, título)" "Prueba (código, KB, título)"
for P in / /quienes-somos/ /asociarte/ /directorio-inicio/ /directorio/ /mi-perfil/ /category/entrevistas/ /pf/memoria-anual-2025/ /profesionales/; do
  R=()
  for B in "https://repae.org.py" "https://prueba.repae.org.py"; do
    if [ "$B" = "https://prueba.repae.org.py" ]; then C=(-b "$LN=$LV; $SN=$SV" -k); else C=(); fi
    OUT=$(curl -s -L --max-redirs 3 -A "$UA" "${C[@]}" -o /tmp/pg.$$ -w '%{http_code}' "$B$P")
    KB=$(( $(wc -c < /tmp/pg.$$) / 1024 ))
    T=$(grep -o '<title>[^<]*' /tmp/pg.$$ | head -1 | sed 's/<title>//' | cut -c1-28)
    R+=("$OUT ${KB}KB $T")
  done
  printf '%-22s | %-34s | %-34s\n' "$P" "${R[0]}" "${R[1]}"
done
rm -f /tmp/pg.$$
