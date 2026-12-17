# Rediseño del justificante oficial de donación y código de recarga

**Fecha:** 17/12/2026  
**Módulo:** `partilot-panel` (Mailable de confirmación de donación / código de recarga)

## Archivos modificados
- `app/Mail/DonationCodeConfirmationMail.php`
- `resources/views/emails/donation-code-confirmation.blade.php`

## Mejoras aplicadas
- **Estética oficial PARTILOT**: cabecera corporativa con logotipo, título dinámico según modalidad (*Justificante de donación y código de recarga*, *Justificante de código de recarga* o *Justificante de donación de premio*), badge verde **Confirmada** y bloque oscuro con el importe total gestionado y n.º de operación (`D-#000XXX` / `C-#000XXX`).
- **Eager loading y asunto dinámico**: el Mailable precarga `user`, `entity.administration`, `targetAdministration` y `items.participation.set.reserve.lottery`, y adapta el asunto al tipo de operación (`D-#<id>` o `C-#<id>`).
- **Tarjeta destacada del código de recarga**: cuando `importe_codigo > 0`, muestra el código en formato monoespaciado, su valor y la administración/URL de canje.
- **Trazabilidad y seguridad**: código de control único (`D-#<id> · <hash8>` o `C-#<id> · <hash8>`), modalidad, entidad beneficiaria, tipo de donación (anónima sin certificado fiscal o nominal con NIF enmascarado), fecha/hora en `Europe/Madrid` y estado (*Confirmada · Operación irreversible*).
- **Desglose de participaciones**: tabla con código de participación, entidad, sorteo e importe individual del premio resuelto desde `ApiController::getPrizeInfoForReference()`.
