# Devoluciones, Liquidación Económica, PDFs Oficiales, QR y Comunicaciones (PARTILOT)

Documentación técnica de los ajustes implementados en el módulo de **Devoluciones y Liquidación** del panel (`partilot-panel`).

---

## 1. Lógica de Liquidación Económica y Redondeo a Décimos

### Entidad → Administración
Cuando una entidad liquida con la administración de lotería, no es posible fraccionar un décimo físico; por ello, el importe a pagar por la entidad se calcula redondeando **al alza** el importe jugado vendido al múltiplo del precio del décimo del sorteo (`lotteries.ticket_price`, por defecto `20,00 €`):

- **Helper:** `DevolutionsController::roundUpToDecimo(float $amount, ?Lottery $lottery): float`
  - Calcula `round(ceil(($amount - 0.0001) / $ticketPrice) * $ticketPrice, 2)`.
  - Ejemplo (Navidad, décimo `20,00 €`, participación `4,00 € + 1,00 €`): `776` vendidas × `4,00 €` = `3.104,00 €` jugados exactos → **Importe a liquidar: `3.120,00 €`** (`156` décimos).
- **Donativo:** pertenece a la entidad (`776 × 1,00 € = 776,00 €`), no forma parte de la deuda con la administración.
- **Pagos netos y saldo pendiente:**
  - `entityAdministrationNetPaid()` suma los pagos registrados en `devolution_payments` para el pool de la reserva/sorteo.
  - `Saldo pendiente = Importe a liquidar (décimos) - Pagos netos registrados`.
  - Negativo en verde (`surplus`): la entidad ingresó de más en apuntes previos. Positivo en rojo (`debt`): pendiente de abonar.
- **Puntos actualizados en `DevolutionsController`:**
  - `buildConsolidatedDevolutionRows()` (tabla consolidada y modal de apuntes económicos, exponiendo `played_exact` y `played_expected`).
  - `findFullySoldPendingClosuresForUser()`
  - `entityReserveSummary()`
  - `store()`
  - `getLiquidationSummary()` (ramas por `reserve_id`, `set_id` y participaciones seleccionadas).

> **Nota sobre servicios automáticos:** `LotteryDeadlineClosureService` y `EconomicPaymentDeadlineReminderService` mantienen actualmente el cálculo sin redondeo a décimo hasta confirmar si también deben redondear al alza en cierres y recordatorios automáticos.

### Vendedores → Entidad
- **Sin redondeo a décimo:** las liquidaciones de vendedores frente a la entidad se calculan siempre por el importe exacto (PVP) de las participaciones correspondientes.

---

## 2. Informes PDF Oficiales (`DomPDF`)

Todos los PDFs comparten la estética oficial PARTILOT: cabecera con `public/logo.svg` + wordmark `PARTILOT`, distintivos (`Documento oficial` y código identificador), tarjetas de datos de igual altura, KPIs con iconos SVG en base64 (`DevolutionSinglePdfService::buildIcons()`, ya que DomPDF elimina etiquetas `<svg>` inline), participación de referencia, tablas de detalle y pie oficial con QR.

> **CSS en Blade para DomPDF / IDE:** evitar `style="color: {{ ... }};"` inline; usar clases CSS estáticas (`.val-green`, `.val-red`, `.val-dark`) para mantener el código limpio sin errores del validador CSS.

### 2.1. Informe de Devolución (`DEV-XXXX`)
- **Vista:** `resources/views/devolutions/single_pdf.blade.php`
- **Servicio:** `app/Services/DevolutionSinglePdfService.php`
- **Contenido:**
  - Resumen de la reserva con desglose físicas/digitales condicional (las métricas digitales solo se muestran si la reserva tuvo participaciones digitales).
  - Totales de la operación: importe jugado, importe de donación e importe de lotería redondeado a décimos.
  - Detalle fila por fila por participación: `Nº mov.`, `Control visible`, `Código de control (21 dígitos)` desde `Set::$tickets`, `Números jugados`, `Estado origen`, `Estado actual` (enviando las anuladas al final del informe con numeración diferenciada).

### 2.2. Justificante de Apunte Económico (`APU-XXXX`)
- **Vista:** `resources/views/devolutions/economic_entry_pdf.blade.php`
- **Controlador:** `DevolutionsController@downloadEconomicEntryPdf` / `renderEconomicEntryPdfResponse`
- **Contenido:**
  - **Situación económica de la liquidación:** 4 KPIs (`Importe jugado vendido`, `Importe donativo vendido`, `Importe a liquidar (ajustado a décimo)`, `Saldo pendiente`) + cuadro derecho (`Jugado + donativo`, `Donativo vendido`, `Jugado vendido`, `Pagos netos registrados`, `Importe lotería (décimos)`).
  - **Sección propia del apunte (`Detalle de este apunte económico`):** concepto/tipo, fecha, método de pago, observaciones (`entryNotes`) e **Importe pagado en este apunte** destacado.
  - **Participación de referencia** e **Historial de apuntes económicos del bloque**.

### 2.3. Liquidación Económica Final (`LIQ-XXXX`)
- **Vista:** `resources/views/devolutions/final_settlement_pdf.blade.php`
- **Controlador:** `DevolutionsController@downloadFinalSettlementPdf` / `renderFinalSettlementPdfResponse`
- **Contenido:**
  - **Resumen de la reserva:** `Participaciones`, `Vendidas`, `Devueltas`, `Disponibles`, `Anuladas` (con subtotales físicas/digitales si aplica).
  - **Situación económica de la liquidación:** mismo desglose completo con redondeo a décimos en Entidad → Administración (y variante PVP sin redondeo en Vendedores → Entidad).
  - **Participación de referencia** e **Historial completo de apuntes económicos registrados** con fila de total pagado.

---

## 3. Verificación y Descarga Pública por Código QR (URLs Firmadas)

El código QR del pie de los 3 PDFs (y el botón CTA del email) apunta a rutas públicas protegidas con `middleware('signed')` mediante `URL::signedRoute(...)`, permitiendo descargar el PDF original desde cualquier móvil al escanear un documento impreso sin necesidad de iniciar sesión, e impidiendo manipular IDs (devuelve `403` si falta o se altera la firma).

- **Rutas en `routes/web.php`:**
  - `GET /devolutions/qr/devolution/{id}` → `devolutions.qr.devolution` (`DevolutionsController@qrDownloadDevolution`)
  - `GET /devolutions/qr/economic-entry/{paymentId}` → `devolutions.qr.economic-entry` (`DevolutionsController@qrDownloadEconomicEntry`)
  - `GET /devolutions/qr/final-settlement/{entityId}/{lotteryId}/{reserveId}/{tipo}` → `devolutions.qr.final-settlement` (`DevolutionsController@qrDownloadFinalSettlement`)
- **Generación de QR en `DevolutionSinglePdfService::buildQrDataUri()`:**
  - Convierte explícitamente a `(string)` el objeto `HtmlString` devuelto por `QrCode::format('svg')->...->generate($payload)` antes de codificarlo a `data:image/svg+xml;base64,...`.
- **Requisito de entorno:** `APP_URL` en `.env` debe coincidir con la URL pública del panel para que las URLs firmadas del QR y de los correos apunten al dominio correcto.

---

## 4. Vista de la Entidad: "Devolución Vendedor"

Cuando el usuario es de **Entidad** (no Super Admin ni Administración) y entra en `/devolutions?tipo=vendedor`, no se le pide seleccionar su propia entidad: la tabla muestra **directamente una fila por cada vendedor** de su reserva.

- **Controlador:** `DevolutionsController::index()` activa `$isEntitySellerDirectMode` y usa `buildDirectEntitySellerRows()`.
- **Columnas:** `Orden ID` (`#VDxxxx`), `Vendedor`, `Sorteo`, `Número`, `Importe`, `Participaciones`, `Vendidas`, `Disponibles`, `Devueltas`, `Anuladas`, `Liquidación` (pendiente del vendedor, sin redondeo a décimo), `Estado` (`Pendiente` / `Liquidado`).
- **Orden:** primero los vendedores con importe pendiente; después alfabético.
- **Acciones por fila:** `Devolver` (si tiene disponibles), `Liquidar vendedor` (si tiene importe pendiente) y `PDF` de su última devolución.
- **Filtros:** se ocultan `Provincia`, `Localidad` y `Entidad` (solo quedan `Estatus` y `Búsqueda`).
- **Super Admin / Administración:** mantienen la tabla consolidada por entidad con el modal de desglose de vendedores.

### 4.1. "Devolución Administración" para la Entidad
La entidad mantiene la tabla consolidada de su reserva/sorteo para conservar el acceso directo al resumen de situación, al botón de devolución y al modal de **Documentos y justificantes PDF** (`btn-documents-modal`), ocultando únicamente los filtros innecesarios de `Provincia`, `Localidad` y `Entidad`.
- Si tiene **varias** reservas/sorteos, primero selecciona el sorteo/reserva antes de ver la tabla.
- Super Admin y Administración ven todas las entidades y mantienen los filtros completos.

### 4.2. Rendimiento de `index()`
`index()` ya no carga todas las devoluciones con sus participaciones (la vista no las usaba y llevaba el pico de memoria a ~97 MB de 128 MB). Ahora el pico es ~50 MB.

## 5. Comunicaciones por Email y Push en Devoluciones

Cuando `DevolutionsController@store()` procesa una devolución:

1. **Emails (`CommunicationEmailService::sendAndLog`):**
   - **Gestor principal de Entidad:** `App\Mail\DevolutionReturnedToEntityManagerMail` (`emails/devolution-transmission-to-entity-manager.blade.php`).
   - **Gestor principal de Administración:** `App\Mail\DevolutionReturnedToAdministrationMail` (`emails/devolution-transmission-to-administration.blade.php`).
   - **Plantilla compartida:** `resources/views/emails/partials/devolution-official.blade.php`
     - Cabecera oficial con `public/logo.svg` + `PARTILOT` + `Documento oficial` + `DEV-XXXX`.
     - Tono cercano, profesional y riguroso adaptado a cada destinatario.
     - Datos de la operación y estado actual de la reserva (`Totales`, `Vendidas`, `Devueltas`, `Disponibles`, `Anuladas`), sin volcar listados largos de participaciones en el cuerpo HTML y normalizando cualquier referencia antigua a «papeletas» por **participaciones**.
     - Resumen propio de la devolución (sin mezclar apuntes económicos de pagos/saldos).
     - Botón **"Descargar justificante oficial (PDF)"** con la URL firmada y **adjunto automático del PDF oficial** en `attachments()`.
     - Firma (`Equipo de Gestión · PARTILOT`) y footer oficial.
2. **Previsualización local en navegador (solo `APP_ENV=local`):**
   - `GET /dev-mail-preview/devolution/{type}/{id?}` (`type`: `entity` o `admin`).
3. **Notificación Push (Firebase FCM):**
   - `DevolutionsController@notifyDevolutionReturnedBulk()` envía un único push resumen (`↩️ Participaciones devueltas`) al gestor de la entidad (y al vendedor si es flujo de vendedor) cuando hay participaciones devueltas.
