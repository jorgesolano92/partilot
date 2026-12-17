# Sustitución de `manager_password` por palabra de seguridad

## Motivo del cambio
Solicitar la contraseña privada del gestor principal de una entidad para que el Super Administrador o un operador autorizado ejecute cambios críticos obliga a compartir credenciales personales y bloquea actuaciones urgentes.

Se sustituye esa comprobación por una **palabra/frase de confirmación explícita**, manteniendo la seguridad mediante la sesión autenticada del usuario y el registro completo en auditoría (`participation_activity_logs`, `entity_lottery_prize_activation_logs` e `impersonated_by_user_id` cuando aplica).

## Flujos actualizados

1. **Cambio de estado de participaciones (Super Admin)**
   - Controlador: `app/Http/Controllers/ParticipationController.php` (`statusChangeStore`)
   - Vista: `resources/views/participations/status_change.blade.php`
   - Cambio: eliminado `manager_password` y `Hash::check` contra la contraseña del gestor; se mantiene la palabra de confirmación `CAMBIAR` y el motivo obligatorio.

2. **Reversión de participación física vendida a disponible**
   - Controlador: `app/Http/Controllers/ParticipationController.php` (`entityRevertSoldStore`)
   - Vista: `resources/views/participations/entity_revert_sold.blade.php`
   - Cambio: sustituido `manager_password` por `confirm_word` (`CONFIRMAR CAMBIO`).

3. **Actualización de contacto presencial de pago de premios**
   - Controlador: `app/Http/Controllers/EntityLotteryPrizeSettingsController.php` (`updatePresencialContact`)
   - Vistas: `resources/views/counter_payments/index.blade.php` y `resources/views/lottery/show_entity_prizes.blade.php`
   - Cambio: sustituido `manager_password` por `confirm_word` (`CONFIRMAR CAMBIO`).

## Verificación
- Tests Feature en `tests/Feature/SecurityConfirmationPhraseTest.php`:
  - Cambio de estado por SuperAdmin con `CAMBIAR` sin contraseña de gestor (incluyendo inserción real de `status_changed_superadmin` en `participation_activity_logs`).
  - Rechazo con frase incorrecta en reversión de venta física y actualización de contacto presencial.
  - Guardado correcto de contacto presencial con `CONFIRMAR CAMBIO`.
