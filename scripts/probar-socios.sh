#!/usr/bin/env bash
# Prueba de punta a punta del plugin repae-socios en la copia de prueba.
# Uso desde la PC: ssh repae bash -s < scripts/probar-socios.sh
# Solo corre en prueba.repae.org.py (allí los correos no salen: se registran en el log).
set -u
cd ~/prueba.repae.org.py || exit 1
[ "$(wp eval 'echo wp_get_environment_type();')" = "staging" ] || { echo "No es la copia de prueba"; exit 1; }
B=https://prueba.repae.org.py
LOG=wp-content/uploads/repae-correos-prueba.log
UA='Mozilla/5.0 (X11; Linux x86_64) Chrome/131'
UID_ADMIN=$(wp user list --role=administrator --field=ID --number=1)
CK=$(wp eval '$u='"$UID_ADMIN"'; $e=time()+3600; echo LOGGED_IN_COOKIE," ",wp_generate_auth_cookie($u,$e,"logged_in")," ",SECURE_AUTH_COOKIE," ",wp_generate_auth_cookie($u,$e,"secure_auth");')
set -- $CK; COOKIE="$1=$2; $3=$4"
T=$(date +%s)
ok(){ echo "OK   $*"; }
mal(){ echo "FALLA $*"; FALLAS=$((${FALLAS:-0}+1)); }
L0=$(wc -l < $LOG)

enviar(){ # $1 correo, $2 ruc, $3 cedula -> imprime la URL de redirección o el HTML
  local H; H=$(curl -s -A "$UA" -b "$COOKIE" "$B/asociarte/")
  local N; N=$(echo "$H" | grep -o 'name="rps_nonce" value="[^"]*"' | sed 's/.*value="//;s/"//')
  local TT; TT=$(echo "$H" | grep -o 'name="rps_t" value="[^"]*"' | sed 's/.*value="//;s/"//')
  [ -n "$N" ] || { echo "SIN_FORMULARIO"; return; }
  sleep 6
  curl -s -A "$UA" -b "$COOKIE" -o /tmp/rps-resp.$$ -w '%{redirect_url}' \
    --form-string "rps_nonce=$N" --form-string "rps_t=$TT" --form-string rps_accion=inscripcion --form-string rps_web= \
    --form-string "nombre=Persona De Prueba $T" --form-string "cedula=$3" --form-string "ruc=$2" --form-string "email=$1" \
    --form-string "celular=+595981000000" --form-string pais=Paraguay --form-string institucion=Prueba \
    --form-string "vinculo[]=realizo" --form-string "intereses[]=eventos" --form-string "motivacion=Prueba automática" \
    --form-string acepta=1 --form-string autoriza_directorio=1 "$B/asociarte/"
}

echo "== 1. Formulario"
curl -s -A "$UA" -b "$COOKIE" "$B/asociarte/" | grep -q 'id="rps-form"' && ok "la página /asociarte/ muestra el formulario" || mal "no aparece el formulario"
R=$(enviar "rps-prueba-$T@example.com" "1234567-9" "1234567")
[[ "$R" == *"rps=enviada"* ]] && ok "solicitud enviada ($R)" || mal "envío: $R"
ID=$(wp db query "SELECT id FROM wpw0_rps_socios WHERE email='rps-prueba-$T@example.com'" --skip-column-names)
[ -n "$ID" ] && ok "registro creado (id $ID)" || mal "no se creó el registro"

echo "== 2. Validación"
R=$(enviar "rps-mal-$T@example.com" "12345" "999")
grep -q 'Revisá el RUC' /tmp/rps-resp.$$ && ok "rechaza un RUC sin dígito verificador" || mal "no validó el RUC ($R)"

echo "== 3. Confirmación del correo"
V=$(tail -n +$((L0+1)) $LOG | grep -o "$B/?rps_verificar=[A-Za-z0-9%]*" | tail -1)
[ -n "$V" ] && ok "correo de confirmación con enlace" || mal "no hay enlace de confirmación en el log"
R=$(curl -s -A "$UA" -b "$COOKIE" -o /dev/null -w '%{redirect_url}' "$V")
[[ "$R" == *"rps=verificada"* ]] && ok "enlace confirmado ($R)" || mal "confirmación: $R"
R=$(curl -s -A "$UA" -b "$COOKIE" -o /dev/null -w '%{redirect_url}' "$V")
[[ "$R" == *"rps=vencido"* ]] && ok "el enlace no sirve dos veces" || mal "segundo uso: $R"
tail -n +$((L0+1)) $LOG | grep -q "Asunto: Recibimos tu solicitud" && ok "acuse al postulante" || mal "falta el acuse"
tail -n +$((L0+1)) $LOG | grep -q "secretaria@repae.org.py | Asunto: Solicitud de membresía" && ok "aviso a Secretaría" || mal "falta el aviso a Secretaría"

echo "== 4. Duplicado pendiente"
R=$(enviar "rps-prueba-$T@example.com" "1234567-9" "1234567")
[[ "$R" == *"rps=existe"* ]] && ok "detecta la solicitud ya enviada" || mal "duplicado: $R"

echo "== 5. Admisión"
wp eval 'var_export( rps_registrar_decision( '"$ID"', "aprobada", wp_date("Y-m-d"), "Prueba" ) );' | grep -q true && ok "decisión registrada" || mal "decisión"
wp db query "SELECT numero,estado,user_id FROM wpw0_rps_socios WHERE id=$ID"
UIDN=$(wp db query "SELECT user_id FROM wpw0_rps_socios WHERE id=$ID" --skip-column-names)
wp user get "$UIDN" --field=roles 2>/dev/null | grep -q socio_repae && ok "cuenta con rol Socio REPAE" || mal "rol de la cuenta"
wp post list --post_type=profesional --author="$UIDN" --post_status=draft --format=count | grep -q 1 && ok "ficha del Directorio en borrador" || mal "ficha"
tail -n +$((L0+1)) $LOG | grep -A3 "Asunto: Bienvenida" | grep -q "action=rp" && ok "bienvenida con enlace para la contraseña" || mal "bienvenida"
tail -n +$((L0+1)) $LOG | grep -A3 "Asunto: Bienvenida" | grep -q "mi-perfil" && ok "bienvenida invita al Directorio" || mal "invitación al Directorio"
R=$(enviar "rps-prueba-$T@example.com" "1234567-9" "1234567")
[[ "$R" == *"rps=socio"* ]] && ok "un admitido que vuelve a inscribirse va a Mi cuenta" || mal "admitido duplicado: $R"

echo "== 6. Rechazo"
R=$(enviar "rps-rech-$T@example.com" "7654321-8" "7654321")
ID2=$(wp db query "SELECT id FROM wpw0_rps_socios WHERE email='rps-rech-$T@example.com'" --skip-column-names)
wp eval 'var_export( rps_registrar_decision( '"$ID2"', "rechazada", wp_date("Y-m-d"), "Motivo interno" ) );' | grep -q true && ok "rechazo registrado" || mal "rechazo"
tail -n +$((L0+1)) $LOG | grep -A3 "rps-rech-$T@example.com | Asunto: Sobre tu solicitud" | grep -q "Motivo interno" && mal "el motivo interno llegó al postulante" || ok "el correo de rechazo no expone el motivo interno"

echo "== 7. Mi cuenta (como el socio nuevo)"
CK2=$(wp eval '$u='"$UIDN"'; $e=time()+3600; echo LOGGED_IN_COOKIE,"=",wp_generate_auth_cookie($u,$e,"logged_in"),"; ",SECURE_AUTH_COOKIE,"=",wp_generate_auth_cookie($u,$e,"secure_auth");')
curl -s -A "$UA" -b "$CK2" "$B/mi-cuenta/" | grep -q "Admitido, pago pendiente" && ok "Mi cuenta muestra el estado" || mal "Mi cuenta"
curl -s -A "$UA" -b "$CK2" "$B/mi-perfil/" | grep -q 'acf-form' && ok "el socio nuevo puede abrir su perfil del Directorio" || mal "Mi perfil"

echo "== 8. Pagos (fase 2)"
printf 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' | base64 -d > /tmp/rps-comp.$$.png
H=$(curl -s -A "$UA" -b "$CK2" "$B/mi-cuenta/")
echo "$H" | grep -q 'Subir un comprobante' && ok "Mi cuenta muestra la carga de comprobante" || mal "falta el formulario de comprobante"
N=$(echo "$H" | grep -o 'name="rps_nonce" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
R=$(curl -s -A "$UA" -b "$CK2" -o /dev/null -w '%{redirect_url}' --form-string "rps_nonce=$N" --form-string rps_accion=comprobante \
  --form-string "fecha_pago=$(date +%Y-%m-%d)" --form-string "monto=150.000" -F "comprobante=@/tmp/rps-comp.$$.png;type=image/png" "$B/mi-cuenta/")
[[ "$R" == *"rps=comprobante"* ]] && ok "comprobante recibido" || mal "comprobante: $R"
PID=$(wp db query "SELECT id FROM wpw0_rps_pagos WHERE socio_id=$ID ORDER BY id DESC LIMIT 1" --skip-column-names)
[ -n "$PID" ] && ok "pago en revisión (id $PID)" || mal "no se registró el pago"
F=$(wp db query "SELECT comprobante FROM wpw0_rps_pagos WHERE id=$PID" --skip-column-names)
RUTA=$(wp eval 'echo rps_dir_privado();')
[ -f "$RUTA/$F" ] && [[ "$RUTA" != *public_html* && "$RUTA" != *prueba.repae.org.py/* ]] && ok "comprobante guardado fuera de la carpeta pública" || mal "ruta del comprobante: $RUTA/$F"
tail -n +$((L0+1)) $LOG | grep -q "tesoreria@repae.org.py | Asunto: Comprobante de pago" && ok "aviso a Tesorería" || mal "falta el aviso a Tesorería"
U=$(curl -s -A "$UA" -b "$CK2" "$B/mi-cuenta/" | grep -o 'class="rps-ver-comprobante" target="_blank" href="[^"]*"' | head -1 | sed 's/.*href="//;s/"$//;s/&#038;/\&/g;s/&amp;/\&/g')
C=$(curl -s -A "$UA" -b "$CK2" -o /dev/null -w '%{http_code} %{content_type}' "$U")
[[ "$C" == "200 image/png"* ]] && ok "el socio ve su comprobante" || mal "comprobante para el socio: $C"
C=$(curl -s -A "$UA" -o /dev/null -w '%{http_code}' "$U")
[[ "$C" != "200" ]] && ok "sin sesión no se ve el comprobante ($C)" || mal "comprobante expuesto sin sesión"
wp eval 'wp_set_current_user('"$UID_ADMIN"'); var_export(rps_confirmar_pago('"$PID"'));' | grep -q true && ok "Tesorería confirma" || mal "confirmación"
wp db query "SELECT estado FROM wpw0_rps_socios WHERE id=$ID" --skip-column-names | grep -q activo && ok "el socio pasa a activo" || mal "estado tras el pago"
tail -n +$((L0+1)) $LOG | grep -A3 "Asunto: Constancia de pago" | grep -q "mi-perfil" && ok "constancia de pago con invitación al Directorio" || mal "constancia de pago"
curl -s -A "$UA" -b "$CK2" "$B/?rps_constancia=1" | grep -q 'Constancia de membresía' && ok "constancia de membresía" || mal "constancia de membresía"
COD=$(curl -s -A "$UA" -b "$CK2" "$B/?rps_constancia=1" | grep -o '[0-9]*-[0-9]\{4\}-[0-9A-F]\{6\}' | head -1)
curl -s -A "$UA" -b "$COOKIE" "$B/?rps_verificar_constancia=$COD" | grep -q 'Constancia válida' && ok "verificación de la constancia ($COD)" || mal "verificación: $COD"
curl -s -A "$UA" -b "$COOKIE" "$B/?rps_verificar_constancia=1-2026-ABCDEF" | grep -q 'no válida' && ok "rechaza un código falso" || mal "código falso aceptado"

echo "== 9. Directorio y ciclo"
wp eval 'echo rps_ficha_visible('"$UIDN"') ? "OK   ficha visible (activo y autoriza)\n" : "FALLA ficha oculta\n";'
wp db query "UPDATE wpw0_rps_socios SET estado='inactivo' WHERE id=$ID"
wp eval 'echo rps_ficha_visible('"$UIDN"') ? "FALLA ficha visible con socio inactivo\n" : "OK   ficha oculta si el socio está inactivo\n";'
wp db query "UPDATE wpw0_rps_socios SET estado='activo' WHERE id=$ID"
wp repae-socios ciclo --fecha=$(( $(date +%Y) + 1 ))-01-05 --simular | grep -q 'pasan a por renovar' && ok "ciclo: aviso anual (simulado)" || mal "ciclo aviso"
wp repae-socios ciclo --fecha=$(( $(date +%Y) + 1 ))-07-01 --simular | grep -q 'pasan a inactivo' && ok "ciclo: corte (simulado)" || mal "ciclo corte"
wp repae-socios ciclo --fecha=$(( $(date +%Y) + 1 ))-03-20 --simular | grep -q 'Ningún evento' && ok "ciclo: sin eventos fuera de fecha" || mal "ciclo fuera de fecha"

echo "== 10. Panel"
wp eval 'wp_set_current_user('"$UID_ADMIN"'); if(!function_exists("rps_pantalla_socios")) require RPS_DIR."includes/admin.php"; $_GET["page"]="rps-socios"; ob_start(); rps_pantalla_socios(); $h=ob_get_clean(); echo strlen($h)>2000 ? "OK   panel del padrón (".strlen($h)." bytes)\n" : "FALLA panel\n";'
wp eval 'wp_set_current_user('"$UID_ADMIN"'); if(!function_exists("rps_pantalla_socios")) require RPS_DIR."includes/admin.php"; $_GET["ver"]='"$ID"'; ob_start(); rps_pantalla_socios(); $h=ob_get_clean(); echo strpos($h,"Bitácora")!==false ? "OK   ficha con bitácora\n" : "FALLA ficha\n";'
wp eval 'wp_set_current_user('"$UID_ADMIN"'); if(!function_exists("rps_pantalla_pagos")) require RPS_DIR."includes/admin.php"; ob_start(); rps_pantalla_pagos(); $h=ob_get_clean(); echo strpos($h,"Ingresos por cuotas")!==false ? "OK   panel de pagos\n" : "FALLA panel de pagos\n";'
wp eval 'wp_set_current_user('"$UID_ADMIN"'); if(!function_exists("rps_pantalla_asamblea")) require RPS_DIR."includes/admin.php"; ob_start(); rps_pantalla_asamblea(); $h=ob_get_clean(); echo strpos($h,"Quórum")!==false ? "OK   padrón para asamblea\n" : "FALLA asamblea\n";'

echo "== 11. Limpieza de los datos de prueba"
for U in $(wp user list --search="*@example.com" --field=ID); do wp post delete $(wp post list --post_type=profesional --author=$U --post_status=any --field=ID) --force >/dev/null 2>&1; wp user delete $U --yes >/dev/null; done
for F in $(wp db query "SELECT p.comprobante FROM wpw0_rps_pagos p JOIN wpw0_rps_socios s ON s.id=p.socio_id WHERE s.email LIKE 'rps-%@example.com' AND p.comprobante IS NOT NULL" --skip-column-names); do rm -f "$(wp eval 'echo rps_dir_privado();')/$F"; done
wp db query "DELETE p FROM wpw0_rps_pagos p JOIN wpw0_rps_socios s ON s.id=p.socio_id WHERE s.email LIKE 'rps-%@example.com'"
rm -f /tmp/rps-comp.$$.png
wp db query "DELETE b FROM wpw0_rps_bitacora b JOIN wpw0_rps_socios s ON s.id=b.socio_id WHERE s.email LIKE 'rps-%@example.com'; DELETE FROM wpw0_rps_socios WHERE email LIKE 'rps-%@example.com';"
wp eval 'global $wpdb; foreach ( $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE \"_transient_rps_ip_%\"") as $o ) delete_transient( substr( $o, 11 ) );'
rm -f /tmp/rps-resp.$$
echo "Fallas: ${FALLAS:-0}"
