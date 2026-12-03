# Resultados QA — Cobro de premios

| Campo | Valor |
|-------|-------|
| Fecha | 2026-12-03 12:57:46 |
| Entorno | local |
| Comando | `php artisan qa:prize-payments --bootstrap` |
| Bootstrap | sí |
| Resumen | **19/20 OK**, 1 fallos |
| Estado global | **FAIL** |

## Fallos

- **D.3.1** (D): Nativa digital rechazada en presencial
  - Esta participación solo se cobra online (digital o digitalizada).

## Detalle por sección

| ID | Sección | Check | Resultado | Detalle |
|----|---------|-------|-----------|---------|
| A.1 | A | Tabla entity_lottery_prize_settings existe | OK | — |
| A.2 | A | Tabla entity_lottery_prize_activation_logs existe | OK | — |
| A.3 | A | Tabla participation_collection_items existe | OK | — |
| A.4 | A | Columna online_payer en settings | OK | — |
| A.5 | A | Columna wallet_mode en participations | OK | — |
| B.1 | B | lockModeFromDevolution online PARTILOT | OK | Modo online PARTILOT bloqueado en settings |
| B.3 | B | Online sin activar → funds pending | OK | funds_status=pending, online_enabled=0 |
| B.3b | B | Presencial habilitado permite pago físico | OK | — |
| B.C | B | Online entidad (legacy) cobrable sin fondos PARTILOT | OK | Enhorabuena!! Tu participación tiene un premio de 50,00€. |
| B.4.1 | B | GET /api/wallet/participations | OK | HTTP 200 |
| B.4.2 | B | Participación premiada con payment_blocked (sin activación) | OK | block_reason=not_activated |
| B.4.3 | B | GET cobrables excluye bloqueadas | OK | Cobrables: 0 |
| B.4.4 | B | POST /api/wallet/cobro rechaza si bloqueado | OK | HTTP 422: El campo confirmacion cobro irreversible es obligatorio. |
| B.4.5 | B | POST /api/wallet/donacion rechaza si bloqueado | OK | HTTP 422: El campo confirmacion operacion irreversible es obligatorio. (and 1 more error) |
| D.3.1 | D | Nativa digital rechazada en presencial | FAIL | Esta participación solo se cobra online (digital o digitalizada). |
| D.3.2 | D | Participación ya cobrada → LOPD en presencial | OK | Esta participación ya ha sido gestionada. |
| ANX.1 | Anexo | GET check → can_digitalize / can_store_in_warehouse | OK | status=can_link |
| ANX.2 | Anexo | POST store-warehouse | OK | Participación guardada en almacén. |
| ANX.3 | Anexo | wallet_mode=storage en BD | OK | wallet_mode=storage |
| ANX.4 | Anexo | Almacén excluido de cobrables | OK | En cobrables: no (bien) |

_Generado automáticamente. Ver `proceso_cobro/guia_pruebas_cobro_premios.md` sección J._
