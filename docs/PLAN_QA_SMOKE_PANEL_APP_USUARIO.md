# Plan QA smoke — Panel · App · Panel de usuario

**Objetivo:** comprobar de punta a punta que los flujos críticos funcionan en los tres clientes contra el mismo backend Laravel (`:8080` local / `panel.partilot.es`).

**Clientes**

| Cliente | Repo / ruta | Puerto local típico |
|---------|-------------|---------------------|
| Panel administración | `h:\xampp3\htdocs\sipart` | Laravel `:8080` o Apache `/sipart/public` |
| App Ionic (vendedor/gestor/usuario) | `H:\Users\Jorge\proyectos\sipart` | `:4200` |
| Panel de usuario (SPA Vue) | `H:\Users\Jorge\proyectos\partilot-webapp` | Vite `:5173` → API `:8080` |

**Principio:** automatizar primero API + runners PHP (baratos, estables); luego E2E UI (Playwright) por humo; app nativa solo en fase 3 (web Ionic basta para la mayoría de regresiones).

---

## 1. Capas de automatización

```
┌─────────────────────────────────────────────────────────────┐
│  Orquestador: scripts/qa-smoke.ps1 (o make qa-smoke)        │
└──────────────────────────┬──────────────────────────────────┘
                           │
     ┌─────────────────────┼─────────────────────┐
     ▼                     ▼                     ▼
[A] PHPUnit +              [B] Playwright        [C] App Ionic
    artisan qa:*           E2E web               (web :4200)
    (API / dominio)        Panel + SPA usuario   smoke + unit Karma
```

| Capa | Qué valida | Herramienta | Frecuencia |
|------|------------|-------------|------------|
| **A — API / dominio** | Auth, wallet, cobro, donación, legal, liquidación | PHPUnit + `php artisan qa:prize-payments --bootstrap` | Cada PR / pre-demo |
| **B — UI web** | Layout, navegación, formularios, iconos, login | Playwright | Nightly + pre-release |
| **C — App** | Misma API vía pantallas Ionic; QR/cámara smoke manual o mock | Karma + Playwright contra `:4200` | Semanal / release |

Ya existe en panel: `PrizePaymentQaRunner` + comando `qa:prize-payments`. Este plan **extiende** ese patrón, no lo sustituye.

---

## 2. Matriz de flujos críticos

### 2.1 Backend / API (capa A) — prioridad P0

| ID | Flujo | Checks |
|----|-------|--------|
| A01 | Login usuario JWT | `POST /api/auth/login-usuario` → token |
| A02 | Registro + términos | `POST /api/auth/register` |
| A03 | Perfil R/W | `GET/PUT /api/profile` (email no editable; NIF lock) |
| A04 | Cartera listado | `GET /api/wallet/participations` |
| A05 | Check + link referencia | check → link / claim pending |
| A06 | Claim código digital | `POST /api/wallet/digital-pending/claim` |
| A07 | Cobrables + cobro IBAN | gates + `POST /api/wallet/cobro` |
| A08 | Donación / código recarga | `POST /api/wallet/donacion` |
| A09 | Historial usuario | `GET /api/wallet/historial` |
| A10 | Public participation-check | 21 dígitos |
| A11 | Sorteos / resultados | lotteries store API |
| A12 | Liquidar devolución | Pagado / Asumir / Anular (panel web o API interna) |
| A13 | Legal acceptances | ya cubierto en parte por `LegalApiTest` |

**Automatización inmediata:** ampliar `PrizePaymentQaRunner` (o nuevo `UserPanelQaRunner`) con A01–A11; A12 como Feature test de `DevolutionsController` / servicio de liquidación.

Comando propuesto:

```bash
php artisan qa:smoke --bootstrap
# alias interno: phpunit PrizePayment + UserPanel + Legal
```

### 2.2 Panel administración (capa B) — P0 UI

| ID | Flujo | Criterio de éxito |
|----|-------|-------------------|
| P01 | Login admin | Dashboard visible |
| P02 | Menú lateral iconos selected | Devolución, Usuarios, etc. muestran `_selected.svg` (no broken image) |
| P03 | Usuarios → ficha | Tabs Datos / Cartera / Historial con iconos OK |
| P04 | Usuario → editar → toast éxito | Persistencia campos |
| P05 | Devoluciones → liquidar | Pagado / Asumir / Anular + feedback |
| P06 | Assets críticos | HTTP 200 a `icons_/*.svg` y `assets/form-groups/*.svg` usados en menú |

Smoke Playwright: login → navegar menús P0 → assert `img` naturalWidth > 0 + sin `broken`.

### 2.3 Panel de usuario Vue (`partilot-webapp`) — P0 UI

| ID | Flujo | Criterio |
|----|-------|----------|
| U01 | `/acceso` splash | Accede / Regístrate visibles en `mobile-stage` |
| U02 | Login → `/app` Home | Tiles Cartera / Escáner / Lotería Social sin solape |
| U03 | Cartera filtros | Fechas alineadas; Filtrar no overflow |
| U04 | Digitalizar menú | 3 opciones; manual / código API |
| U05 | Perfil editable | Nombre/apellidos/teléfono guardan; email disabled |
| U06 | Cobrar / Historial / Sorteos / FAQ | Sheet-head + sin overflow stage |
| U07 | Rails desktop | Comprobar + Sorteos / Ver todos full width |
| U08 | API base | Todas las llamadas a `:8080` (no `:8000`) |

### 2.4 App Ionic — P0 / P1

| ID | Flujo | Prioridad |
|----|-------|-----------|
| M01 | Login usuario / vendedor / gestor | P0 |
| M02 | Cartera + digitalizar (mock cámara) | P0 |
| M03 | Cobro / donación | P0 (alineado QaRunner) |
| M04 | Gestor participaciones / vendedores | P1 |
| M05 | Escáner QR real dispositivo | P2 manual |

---

## 3. Datos de prueba (seed QA)

Reutilizar `PrizePaymentScenarioFactory` + usuarios demo locales:

| Rol | Email (local) | Password |
|-----|---------------|----------|
| Admin panel | `admin@partilot.es` | `12345678` |
| Usuario SPA/app | `jorgesolano92@gmail.com` / demos | `12345678` |
| Vendedor demo | `demo@partilot.es` | `12345678` |
| Gestor Buho | `info@elbuholotero.es` | `12345678` |

`--bootstrap` debe crear entidad + sorteo + participaciones cobrables aisladas y limpiables (como hoy el runner de cobro).

---

## 4. Plan de implementación (fases)

### Fase 0 — Inventario verde (1–2 h)
- [x] Inventario tooling (PHPUnit, `qa:prize-payments`, Karma app, sin Playwright aún)
- [ ] Script `scripts/qa-smoke.ps1` que falle si Laravel `:8080` o Vite/app no responden
- [ ] Check estático de assets: todas las `url('icons_…')` / `form-groups` existen (como el scan de SVG rotos)

### Fase 1 — API smoke unificado (2–4 h) **← empezar aquí**
- [ ] `php artisan qa:smoke --bootstrap` orquestando:
  - `qa:prize-payments --bootstrap`
  - Feature tests wallet/auth/profile
  - Health: `/api` + assets menú
- [ ] Informe markdown único en `storage/qa/smoke-YYYYMMDD.md`

### Fase 2 — Playwright web (1–2 días)
- [ ] Paquete Playwright en monorepo local o en `partilot-webapp` + carpeta `e2e/` del panel
- [ ] Specs: `panel-login-menu.spec.ts`, `usuario-auth-home-cartera.spec.ts`, `usuario-perfil.spec.ts`
- [ ] Fixtures con credenciales `.env.e2e` (no commit secrets)
- [ ] Assert iconos: `expect(img).toHaveJSProperty('naturalWidth', expect.any(Number))` > 0

### Fase 3 — App Ionic smoke (1 día)
- [ ] Playwright contra `http://127.0.0.1:4200` (misma API)
- [ ] Mantener `ng test` / Karma en CI app
- [ ] Checklist manual QR en dispositivo real (P2)

### Fase 4 — CI
- [ ] Job GitHub Actions: PHPUnit + `qa:smoke --bootstrap` en push (sin deploy SSH en el mismo job)
- [ ] Playwright en schedule nightly o `workflow_dispatch`
- [ ] Separar deploy Plesk del gate de calidad

---

## 5. Orquestador local (contrato)

```powershell
# Desde sipart (panel)
.\scripts\qa-smoke.ps1 -SkipUi          # solo capa A
.\scripts\qa-smoke.ps1                  # A + B si Playwright instalado
.\scripts\qa-smoke.ps1 -WithApp         # + Ionic :4200
```

Salida esperada: exit code ≠ 0 si cualquier check falla; resumen por ID (A01, P02, U05…).

---

## 6. Criterio “todo fluye”

Se considera release-ready cuando:

1. `php artisan qa:smoke --bootstrap` verde  
2. Playwright P0 panel + SPA verde contra API local  
3. App web `:4200` login + cartera + cobro smoke verde  
4. Checklist manual corta: liquidar devolución en panel + escanear 1 QR en app real  

---

## 7. Fuera de alcance (por ahora)

- Tests de carga / stress  
- E2E Appium iOS/Android completo  
- Cobertura 100 % de pantallas secundarias (FAQ copy, etc.)  
- Push Firebase end-to-end en CI  

---

## 8. Relación con docs existentes

| Doc | Relación |
|-----|----------|
| `GUIA_QA_TEXTOS_LEGALES_Y_BILLING.md` | Casos legales L1–L9 (manual + API) |
| `proceso_cobro/guia_pruebas_cobro_premios.md` | Cubierto por `qa:prize-payments` |
| Este plan | Smoke transversal 3 clientes + automatización |
