# Entrega: Escrutinio automático, Listas Oficiales SELAE y Modales de Confirmación

Resumen técnico de los cambios implementados en `partilot-panel` listos para integrar y revisar.

---

## 1. Sincronización automática de resultados desde SELAE y respaldos

- **Servicio central:** `app/Services/LotteryResultSyncService.php`
  - Descarga resultados desde `https://www.loteriasyapuestas.es/servicios/buscadorSorteos` agrupando por `draw_date` (máximo 1 petición HTTP por fecha).
  - Solo consulta sorteos celebrados (+20 min tras `draw_date` + `draw_time`) que no tengan registro en `lottery_results`, con backoff escalonado (15 min las primeras 3 h, cada 2 h hasta 24 h, 1 vez/día hasta 7 días).
  - **Importación desde navegador (`importFromJsonPayload`):** permite pegar el JSON oficial obtenido en el navegador del SuperAdmin cuando Akamai/WAF (`HTTP 403`) bloquee la petición directa desde PHP.
  - **Aviso >24 h al SuperAdmin:** `getOverdueLotteriesWithoutResults()` detecta sorteos celebrados hace más de 24 h sin resultados; dispara un correo único (`app/Mail/LotteryResultsMissingAlertMail.php` + `resources/views/emails/lottery-results-missing-alert.blade.php`) y muestra un banner rojo en `resources/views/layouts/layout.blade.php` solo para `SuperAdmin` con enlace directo para cargarlos.
- **Comando y Cron:**
  - `app/Console/Commands/SyncLotteryResultsCommand.php` (`lotteries:sync-results {--force}`) registrado en `app/Console/Kernel.php` cada 15 minutos (`everyFifteenMinutes()->withoutOverlapping()`).
- **Controlador y vista de resultados:**
  - `app/Http/Controllers/LotteryController.php`: `fetchAndSaveResults` (ahora `api_url` es opcional), `importResultsFromJson` (`POST /lottery/import-results-json`), `generateDraftScrutinies` (`POST /lottery/results/{lottery}/generate-draft-scrutinies`).
  - `resources/views/lottery/show_results.blade.php`: rediseño completo con imagen del sorteo a la izquierda, premios principales destacados, extracciones y reintegros en cuadrícula 2×2, botón de carga automática SELAE, importación rápida de JSON desde navegador, acceso directo al editor manual de emergencia (`/lottery/results/edit/{id}`) y botón **Regenerar borradores**.

---

## 2. Listas Oficiales de Premios (PDF SELAE) almacenadas en BD/Storage

- **Migración:** `database/migrations/2026_12_09_180000_add_official_list_pdf_to_lottery_results_table.php`
  - Añade `official_list_pdf_path`, `official_list_pdf_url` y `official_list_pdf_downloaded_at` a `lottery_results`.
- **Modelo:** `app/Models/LotteryResult.php`.
- **Descarga automática y respaldo:**
  - `LotteryResultSyncService::buildOfficialListPdfUrl()` y `downloadAndStoreOfficialListPdf()` descargan automáticamente el PDF oficial siguiendo el patrón `SM_LISTAOFICIAL.A{YYYY}.S{SSS}.pdf` y lo guardan en `storage/app/public/official_lists/`.
  - `LotteryController::downloadOfficialListPdf` (`GET /lottery/results/{lottery}/official-list-pdf`) y `syncOfficialListPdf` (`POST /lottery/results/{lottery}/official-list-pdf/sync`) permiten visualizarlo, reintentar descarga desde SELAE o subir el PDF manualmente.

---

## 3. Escrutinio automático en borrador y corrección auditada por Administración

- **Borradores automáticos al guardar resultados:**
  - `app/Http/Controllers/LotteryScrutinyController.php`: `generateDraftScrutiniesForLottery()` y `runScrutiny(..., $bypassUserScope = true)` generan automáticamente el borrador (`is_scrutinized = true, is_saved = false`) para todas las administraciones con reservas confirmadas en el sorteo (sin sobrescribir los ya confirmados `is_saved = true`). Se dispara automáticamente en `LotteryResultSyncService::upsertLotteryResult()`, `LotteryController@createLotteryResult`, `updateLotteryResult` y `saveResults`.
- **Corrección por Administración antes de confirmar (`is_saved = false`):**
  - Migración: `database/migrations/2026_12_09_130000_create_scrutiny_result_audit_logs_table.php` + modelo `app/Models/ScrutinyResultAuditLog.php`.
  - Ruta y controlador: `POST /lottery/scrutiny/{lottery}/detailed-result/{detailedResult}/adjust` (`LotteryScrutinyController@adjustDetailedResult`).
  - Vista: `resources/views/lottery/scrutiny_results.blade.php` añade el botón **Corregir** por línea (solo en borrador) con modal que permite editar **número premiado** e **importe por décimo**, exige escribir exactamente `CONFIRMAR`, registra log completo (usuario, IP, valores anterior/nuevo, motivo) y envía alerta por email a los `SuperAdmin` (`app/Mail/ScrutinyResultModifiedAlertMail.php` + `resources/views/emails/scrutiny-result-modified-alert.blade.php`).
- **Tabla de `/scrutiny` rediseñada:**
  - `app/Http/Controllers/ScrutinyController.php` (`index`) y `resources/views/scrutiny/index.blade.php`: sustituidas las tarjetas por tabla compacta con estado real de borradores (`Pendiente resultados`, `Listo · Sin reservas`, `Auto OK (X/X)`, `Faltan borradores (X/Y)`), acciones simplificadas en fila, selector **+ Nuevo** para abrir escrutinio por Administración y acceso en cabecera a la **Calculadora 0–99999** rediseñada.

---

## 4. Modales de confirmación y aviso unificados al diseño del panel

- **Reserva creada (`Reserva realizada con éxito`):**
  - `app/Http/Controllers/ReserveController.php` (`store_information`, `sendReceipt` en `POST /reserves/{reserve}/send-receipt`) y `resources/views/reserves/index.blade.php`: muestra resumen de la reserva y switch opcional **Enviar justificante por correo a la Entidad** antes de enviar `ReserveSavedToEntityManagerMail`.
- **Eliminación de Sorteo (`Aviso`):**
  - `resources/views/lottery/index.blade.php`: comprueba `/api/check-delete/lottery/{id}` antes de mostrar el modal; si tiene reservas bloquea con botón único `Aceptar`, y si no tiene reservas pide confirmación con `Aceptar` (naranja) / `Cancelar` (oscuro).
- **Entidad creada con éxito:**
  - `app/Http/Controllers/EntityController.php` (`entity_created_modal`) y `resources/views/entities/index.blade.php`.
- **Administración creada con éxito:**
  - `app/Http/Controllers/AdministratorController.php` (`administration_created_modal`) y `resources/views/admins/index.blade.php`.
- **Liquidación de vendedores (`devolutions/create.blade.php`):**
  - Ajustados visualmente `#modal-disponibles-antes-liquidar` (*Liquidación: participantes disponibles pasan a vendidas*) y `#modal-premio-especial-obligatorio` (*¡Atención! Se requiere Serie y fracción*).
- **Avisos de fecha límite (`partials/lottery-deadline-admin-decision-modal.blade.php` y `partials/lottery-deadline-reminder-modal.blade.php`) y toasts (`.ui-pnotify` en `layouts/layout.blade.php`):**
  - Unificados al diseño del panel (cabecera roja redondeada, botones pill negro/naranja y notificaciones limpias sin forma de cápsula gigante).

---

## 5. Anulación de participaciones desde el módulo de Participaciones

- **Rutas y controlador:** `GET /participations/cancel/candidates` (`participations.cancel.candidates`) y `POST /participations/cancel` (`participations.cancel.store`) en `app/Http/Controllers/ParticipationController.php`.
- **Control de permisos por rol:**
  - **Entidad (gestor responsable) / Administración de Lotería:** solo pueden anular participaciones en estado `disponible` o `asignada` (entregadas a vendedor), nunca `vendida` (ni `pagada`, `devuelta` o ya `anulada`).
  - **Super Administrador:** puede anular también participaciones `vendida`.
- **Interfaz (`resources/views/participations/add.blade.php` y `resources/views/participations/cancel.blade.php`):**
  - Botón naranja **`Anulación`** en la parte superior derecha de los sets/reservas de la entidad que lleva a `GET /participations/cancel/{entity?}` (`participations.cancel.page`), con diseño de rango (`Desde`/`Hasta` con prefijo `1/`) y unidad, resumen lateral, motivo obligatorio y registro completo en `ParticipationActivityLog`.
  - Botón naranja **`Apunte`** (para Administración y SuperAdmin) junto a `Anulación` en `participations/add.blade.php`: lleva a `GET /participations/apunte/{entity?}` (`participations.apunte.page`, vista `resources/views/participations/apunte.blade.php`) con el resumen de Asignación, Liquidación Actual (Total Liquidación, Pagos Registrados, Total a Pagar) y registro combinado de **Pago en Efectivo / Bizum / Transferencia** (`POST devolutions/economic-entries`), con descarga inmediata de justificante PDF y descuento automático en la liquidación final.
