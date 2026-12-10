# Pagos de Premios, Liquidación de Entidad y Pago por Ventanilla

Documentación técnica y funcional de los módulos implementados para el ciclo completo de pagos de premios tras el escrutinio, panel en tiempo real de la Entidad, sección **Pago ventanilla**, configuración bancaria en perfil de Entidad y correcciones en la App móvil.

---

## 1. Comunicaciones automáticas tras guardar el escrutinio

### Flujo y disparador
- Al guardar definitivamente un escrutinio en `LotteryScrutinyController::saveScrutiny()`, se invoca `EntityLotteryPrizePaymentService::syncAfterScrutinySaved($scrutiny)`.
- Tras recalcular `has_sold_digital_participations`, `funds_required_amount` y `funds_status`, se llama a `ScrutinyPrizeNotificationService::sendAfterScrutinySaved($scrutiny)`.
- **Idempotencia:** antes de enviar correos a cada Entidad, se comprueba en `EntityLotteryPrizeActivationLog` si ya existe un registro con `event = 'scrutiny_emails_sent'` y `payload['scrutiny_id'] === $scrutiny->id`.

### Correos generados (diseño oficial PARTILOT)
1. **Para la Administración de Lotería:**
   - Mailable: `App\Mail\ScrutinyPrizeSummaryToAdministrationMail`
   - Vista: `resources/views/emails/scrutiny-prize-summary-to-administration.blade.php`
   - Contenido: importe total global de premios a abonar y tabla desglosada por cada Entidad premiada.
2. **Para cada Entidad premiada:**
   - Mailable: `App\Mail\ScrutinyPrizeSummaryToEntityMail`
   - Vista: `resources/views/emails/scrutiny-prize-summary-to-entity.blade.php`
   - Contenido: total a recibir de la Administración, desglose por set premiado e instrucciones según escenario:
     - `presencial_only`: pago presencial sin ingreso a PARTILOT.
     - `presencial_with_digital`: físicas presencial, **digitales vendidas** a ingresar en PARTILOT (titular, IBAN de `PartilotBillingSetting` y concepto `PREMIOS-S{lottery_id}-E{entity_id}`).
     - `online_partilot`: físicas + digitales vendidas a ingresar en PARTILOT (con titular, IBAN y concepto).
     - `online_entity`: pago online gestionado por la propia entidad.

---

## 2. Panel en tiempo real y Estados en «Liquidación premios» (`/entity-prize-funds`)

### Archivos principales
- Controlador: `App\Http\Controllers\EntityPrizeFundsController`
- Servicio: `App\Services\PrizeFundsReconciliationService` (`buildEntitySummaryForSetting()`, `resolveEntityLifecycleStatus()`)
- Vistas: `resources/views/prize_funds/entity_index.blade.php`, `resources/views/prize_funds/entity_pdf.blade.php`

### Estados del ciclo (`resolveEntityLifecycleStatus`)
1. `paid_completed` → **Liquidado · Todo terminado** (`settlement_status === 'paid'`, muestra fecha de abono).
2. `settlement_emitted` → **Liquidación en curso** (`settlement_status === 'emitted'`).
3. `blocked` → **Pagos bloqueados** (`is_unilaterally_blocked === true`).
4. `pending_deposit` → **Pendiente de pago a PARTILOT** (`funds_status === 'pending'` y `funds_required_amount > 0`).
5. `pending_activation` → **Pendiente de activación** (fondos confirmados/no requeridos, sin activación todavía).
6. `expired_pending_settlement` → **Plazo finalizado · Pendiente liquidación** (3 meses cumplidos y `settlement_status === 'pending'`).
7. `in_collection` → **En plazo de cobro** (dinero recibido, pago activado y dentro del plazo oficial de 3 meses).

### Privacidad y organización
- Los KPIs y tabla muestran únicamente importes agregados (**Ingresado en PARTILOT**, **Pagado a premiados**, **Donado**, **Saldo pendiente** y **Total a recuperar**), sin revelar códigos de recarga ni datos personales.
- Pestañas **En curso** y **Histórico / Cerrados** (`is_archived`). En sorteos presenciales muestra resumen de ventanilla y enlace directo a **Ventanilla**.

---

## 3. Sección «Pago ventanilla» (`/pago-ventanilla`)

### Base de datos y aislamiento
- Migración: `database/migrations/2026_12_09_000001_create_entity_counter_payments_table.php`
- Modelo: `App\Models\EntityCounterPayment`
- **Aislamiento estricto:** los pagos en ventanilla **no modifican** `ParticipationCollection` ni `entity_lottery_prize_settings.funds_deposited_amount`.

### Visibilidad y acceso
- Menú lateral (`resources/views/layouts/layout.blade.php`): visible para usuarios **Entidad** únicamente si tienen al menos un `EntityLotteryPrizeSetting` con `prize_payment_mode = 'presencial'`. Entidades 100 % online no lo ven.
- **SuperAdmin:** acceso directo por URL (`/pago-ventanilla`) sin aparecer en su menú principal.

### Funcionalidades (`CounterPrizePaymentService` + `CounterPrizePaymentsController` + `counter_payments/index.blade.php`)
1. **Selector por `Sorteo + Número`:** agrupa reservas del mismo número en el mismo sorteo (`Set::normalizeReservationNumbersKey`), separando números distintos. Incluye filtro **En curso** vs. **Incluir finalizados** (en modo solo lectura si el sorteo ya cerró).
2. **Cabecera operativa:** imagen de la participación + datos básicos (`N. Sorteo`, `Número/s`, `Importe/Part.`, `Premio/Part.`), contadores físicos (**Físicas Premiadas**, **Físicas Pagadas**, **Físicas Pendientes**) y cuadre económico (**Total Premios Físicos**, **Pagado en Ventanilla**, **Restante que queda a la Entidad**).
3. **Asignación por rango o unidad:** prefijo de serie/set editable aparte (`1/` por defecto) + campos `Desde` / `Hasta` o `Participación`. Valida que la participación pertenezca al grupo, sea **física** (bloquea `1D/`), esté **vendida**, tenga **premio > 0** en escrutinio y no esté ya pagada/cobrada/donada.
4. **Confirmación (`Pagar`):** crea `EntityCounterPayment` con `control_number` (`VP-{lottery}-{entity}-{participation}`) y `security_code` único, y actualiza `collected_at` en la participación física (para que si fue digitalizada en la App conste como cobrada presencialmente).
5. **Modal `Pago Participaciones`:** historial de pagos de ventanilla (*Participación*, *Nº Control*, *Nº Seguridad*, *Importe Premio*, *Fecha y Hora*, *Gestor*) con acción **Anular** (solo en sorteos activos) que revierte `cancelled_at` y limpia `collected_at` si no existe cobro online asociado.
6. **Modal `Resumen General`:** tabla comparativa **Físicas vs. Digitales** (emitidas, vendidas, devueltas, anuladas; importe total de premios, destinado a físicas/digitales, pagado y pendiente de cada tipo).

---

## 4. Cuenta bancaria de liquidación en Perfil y Edición de la Entidad

- **Registro inicial (`entities/add.blade.php`, `add_information.blade.php`):** no solicita cuenta bancaria.
- **Perfil (`resources/views/entities/show.blade.php`):** muestra en solo lectura `Cuenta Bancaria de Liquidación (IBAN)`, titular y NIF/CIF del titular.
- **Edición (`resources/views/entities/edit.blade.php` + `EntityController::update()`):** habilitada para la propia Entidad (además de SuperAdmin) para configurar `billing_iban` (validado con `SpanishIban`), `billing_account_holder` y `billing_account_nif`, registrando `billing_iban_confirmed_at` y `billing_iban_confirmed_by_user_id`.

---

## 5. Correcciones en App móvil (`partilot-app-work`)

- **Verificación de identidad unificada (`IdentityVerificationService` en App + `VerifiesActionIdentity` en Backend):**
  - Además del cobro por transferencia (`apiRegistrarCobro`), se exige confirmación mediante **huella / Face ID** o **contraseña** en:
    1. **Donación y/o generación de códigos de recarga** (`cobrar-gestionar` → `apiRegistrarDonacion`).
    2. **Aceptación online de devoluciones e ingresos/liquidaciones** por el vendedor (`notificacion-detalle` → `apiAcceptDevolution` / `apiAcceptSellerSettlement`).
    3. **Regalar participaciones** (`cartera` → `apiGiftToUser`).
  - **Verificación de identidad in-app al solicitar cobro (sin email de verificación):** antes de registrar la solicitud de cobro, la App valida que el usuario tenga todos los datos personales completos (`nombre`, `apellidos`, `nif`) y solicita **huella / Face ID** (si tiene biometría activada) o **contraseña**. El backend verifica `verification_method` (`biometric` / `password` con `Hash::check`), ejecuta `$col->markVerified()` directamente y **no envía `TransferCollectionVerificationMail`**, evitando que el usuario pierda el plazo por no confirmar un correo.
  - `omitirDatos()` limpia `datosPersonales` y `procesarDonacionAPI()` envía `nombre`, `apellidos` y `nif` solo si `certificadoFiscal === true`, asegurando que en backend (`ParticipationController.php` línea 2543) `$anonima` sea `true` cuando el usuario pulsa **Omitir**.
  - `cerrarMensajeExito()` comprueba `(this.codigoRecarga || this.resultadoDonacion?.codigo_pendiente)` para no perder el segundo aviso en **Donación + Código pendiente**.
  - Añadido flag `submitting` en `ejecutarCobroDefinitivo()` y `procesarDonacionAPI()` contra dobles envíos.
- **Aceptación online de devoluciones y liquidaciones:** sincronizados en `partilot-app-work` los 5 archivos (`devolutions.service.ts`, `in-app-notifications.service.ts`, `notification-kind.labels.ts`, `notificacion-detalle.page.ts`, `notificacion-detalle.page.html`).

---

## 6. Despliegue y verificación

```bash
php artisan migrate
php artisan view:cache && php artisan view:clear
```
