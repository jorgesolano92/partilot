# Fix: Cálculo de importes en participaciones multinúmero (Wallet y Ventas)

## Problema detectado
Al escanear o consultar una participación de un set con múltiples números (por ejemplo, 5 números jugando `2,00€` cada uno y `2,00€` de donativo), la app móvil mostraba:
- Jugado: `2,00 €`
- Donativo: `2,00 €`
- Total: `4,00 €`

En lugar del importe real de la participación:
- Jugado: `10,00 €` (`5 números × 2,00 €`)
- Donativo: `2,00 €`
- Total: `12,00 €`

## Causa raíz
El problema estaba en el **backend Laravel** (`app/Http/Controllers/ParticipationController.php`), no en la app Ionic:
- En `sets.played_amount` se guarda el importe jugado **por número** (`2.00`), mientras que `$set->pricePerParticipation()` calcula el precio total de la participación teniendo en cuenta todos los números de la reserva.
- `formatParticipationForWallet()` (usado por `/api/wallet/participations/check` y la cartera) y `apiGetMySales()` (ventas físicas y ventas digitales pendientes) estaban leyendo `$set->played_amount` directamente sin multiplicar por la cantidad de números.

## Solución aplicada
En `partilot/partilot-panel/app/Http/Controllers/ParticipationController.php`:
1. Se ha centralizado el cálculo en el método privado `resolveSetParticipationAmounts(Set $set): array`:
   - `total = round($set->pricePerParticipation(), 2)`
   - `donativo = round((float) ($set->donation_amount ?? 0), 2)`
   - `jugado = max(0.0, round($total - $donativo, 2))`
2. Se ha sustituido el cálculo directo en:
   - `formatParticipationForWallet()`
   - `apiGetMySales()` (tanto ventas físicas como ventas digitales pendientes)
   - `apiCheckSellerParticipation()` (reutilizando el mismo helper para evitar duplicación)

## Verificación
- `php -l partilot/partilot-panel/app/Http/Controllers/ParticipationController.php`: sin errores de sintaxis.
- `GET /api/wallet/participations/check?referencia=833268466530507455882` (Set 1, 5 números × 2€ + 2€): devuelve `importeJugado = 10`, `donativo = 2`, `importeTotal = 12`.
- `GET /api/wallet/participations/check?referencia=873172249258479316544` (Set 2, 5 números × 2€ + 3€): devuelve `importeJugado = 10`, `donativo = 3`, `importeTotal = 13`.
