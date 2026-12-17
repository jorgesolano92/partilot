# Devoluciones: sets multi-número, liquidación, sesión y ceros a la izquierda

Resumen de las correcciones aplicadas en el flujo de devoluciones y liquidación (caso de referencia: sorteos con premio especial y sets con varios números por participación, como Constitución 98 `098/25`).

## 1. Sets multi-número: importe por participación vs. importe por número

En sets con varios números jugados (p. ej. 5 números a `2,00 €` cada uno), `sets.played_amount` almacena el importe **por número** (`2,00 €`), mientras que el importe real jugado **por participación** es `10,00 €` (`Set::administrationLiquidationUnitPrice()` / `Set::pricePerParticipation()`).

Se unificó el cálculo por participación completa en:
- **`DevolutionsController::index()`**: listado de devoluciones/liquidación de Administración (carga `reserve:id,reservation_numbers` y usa `administrationLiquidationUnitPrice($set)`).
- **`DevolutionsController::entitiesPendingAdminDevolutionClosure()`**: cálculo de `played_amount` y `full_decimos_count`.
- **`DevolutionsController::liquidate()`**: cálculo de `$lotteryAmount` en el desglose económico.
- **`DevolutionsController::getLiquidationSummary()`**: cálculo de `playedExact` en las ramas de reserva, set completo y respaldo sin `reserve_id` (tanto vendedor como entidad→administración).
- **`DevolutionReservePdfService`**: precio unitario por participación en el PDF consolidado de reserva (`$set->pricePerParticipation()`).
- **`DevolutionSinglePdfService`**: total jugado vendido en el PDF individual (`$st->administrationLiquidationUnitPrice()`).

## 2. Descuento de pagos previos y premio especial al guardar (`store`)

- **`DevolutionsController::store()`**: en devoluciones Entidad → Administración se descuenta `entityAdministrationNetPaid(...)` al calcular `$expectedPay`, evitando exigir de nuevo pagos ya registrados.
- **Premio especial (serie/fracción)**: `computeAdministrationSpecialPrizeUnits()` cuenta físicas no devueltas/no anuladas más digitales vendidas usando `administrationLiquidationUnitPrice($set)`, y tanto `appendSpecialPrizeSummaryFields()` como `store()` alinean los décimos requeridos con `full_decimos_count` y el importe redondeado a décimo.

## 3. Sesión web en jobs síncronos

- **`ProcessDevolutionTask`** y **`ProcessDevolutionDeleteTask`**: cuando la cola se ejecuta en modo síncrono (`QUEUE_CONNECTION=sync`), `Auth::login($user)` seguido de `Auth::logout()` en el bloque `finally` destruía la sesión web del usuario activo y provocaba `401 Unauthenticated` en la siguiente petición (`POST /devolutions/sell-available`).
- Se sustituyó por `Auth::setUser($user)` solo cuando el usuario en curso no coincide, restaurando el usuario anterior (o `forgetUser()`) sin cerrar la sesión HTTP.

## 4. Ceros a la izquierda en búsqueda de participaciones

- **`DevolutionsController::validateParticipations()`** y **`resources/views/devolutions/create.blade.php`**: normalización previa de `desde`, `hasta` y `participation_id` para que tanto `000480` como `480` se validen como entero y coincidan con `participations.participation_number`.
