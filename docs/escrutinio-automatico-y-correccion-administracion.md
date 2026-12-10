# Escrutinio automático, resultados SELAE y corrección por Administración

Este documento define el flujo objetivo de **Sorteos → Resultados → Escrutinio → Confirmación** en `partilot-panel`, para sustituir el comportamiento manual actual y sellar la asignación de premios con control de la Administración de Lotería y auditoría para SuperAdmin.

> **Estado actual detectado en auditoría (sin cambios de código aplicados):**
> - `app/Console/Kernel.php` **no tiene** ningún comando programado para crear sorteos futuros ni para descargar resultados automáticamente desde SELAE.
> - `LotteryController.php` (`celebrados=false` / `buscadorSorteos`, `fetchAndSaveResults`, `fetchSpecificResults`, `editLotteryResults`) ya conoce las URLs de SELAE, pero en `show_results.blade.php` pide una `URL de la API` manual cuando el sorteo no tiene `lottery_results`.
> - `ScrutinyController@index` filtra por `whereHas('result')`, por lo que cualquier sorteo sin resultados cargados **desaparece** de la pantalla de Escrutinios.
> - `LotteryScrutinyController@runScrutiny` genera el borrador (`is_scrutinized = true, is_saved = false`) y `save()` confirma (`is_saved = true`) ejecutando `syncAfterScrutinySaved()`. Actualmente faltan la edición completa de números + importes en borrador, la doble confirmación con palabra de seguridad, el log de auditoría y el aviso por correo al SuperAdmin.

---

## 1. Alta de sorteos (Manual por SuperAdmin)

- La creación y configuración de sorteos en `lotteries` sigue siendo **manual** por parte del SuperAdmin (código/nombre de sorteo, fecha, hora, tipo de sorteo y precio del décimo).
- No se crean sorteos automáticamente desde cron.

---

## 2. Descarga automática de resultados y listas oficiales (SELAE, sin saturar llamadas)

### Objetivo
Que una vez celebrado un sorteo dado de alta en el sistema, Partilot obtenga automáticamente los resultados oficiales desde **SELAE** (datos públicos oficiales, 100% legal y sin depender de GAdmin), sin saturar de peticiones y permitiendo también **forzar la descarga manualmente** desde el panel.

### Estrategia para no hacer llamadas innecesarias
1. **Solo sorteos que lo necesiten:**
   - El comando programado (`Kernel.php`, ej. `lotteries:sync-results`) **solo** busca sorteos en `lotteries` que cumplan todas estas condiciones:
     - Su `draw_date` + `draw_time` ya han pasado (más un margen de cortesía, ej. +15–30 min desde la hora del sorteo).
     - **No tienen** todavía registro en `lottery_results` (en cuanto se guardan, el sorteo sale de la cola y **no vuelve a consultarse**).
   - Si no hay ningún sorteo pendiente de resultado, el cron **no hace ninguna llamada HTTP**.
2. **Frecuencia escalonada (backoff) y agrupación:**
   - **Primeras 3 horas tras el sorteo:** reintento cada **15–30 minutos** hasta que SELAE publique los resultados completos.
   - **Entre 3 y 24 horas después:** espaciado a cada **2–4 horas** (por si hubo retraso en listas oficiales).
   - **Más de 24–48 horas:** pasa a revisión diaria o manual para no dejar bucles infinitos.
   - Si hubiera varios sorteos en la misma fecha, se reutiliza la respuesta de esa fecha (`buscadorSorteos?game_id=LNAC&celebrados=true&fechaInicioInclusiva=...&fechaFinInclusiva=...`) en una única petición.
3. **Forzado manual en el panel:**
   - El SuperAdmin conserva un botón directo de **Obtener / Actualizar resultados** en el sorteo (construyendo la URL de SELAE automáticamente a partir de la fecha del sorteo, sin obligar a pegar una URL manual en `show_results.blade.php`).
4. **Impacto en la pantalla de Escrutinios:**
   - En cuanto `lottery_results` existe, el sorteo pasa a aparecer automáticamente en la vista de Escrutinios para las Administraciones de Lotería con participaciones en ese sorteo.
5. **Importante — Sin asignación automática de premios:**
   - Cargar los resultados en `lottery_results` **no** asigna premios a las participaciones de los usuarios/entidades. Solo deja el sorteo listo para que cada Administración ejecute y confirme su escrutinio.

---

## 3. Escrutinio por la Administración de Lotería (Borrador vs. Confirmado)

### Fase A — Escrutinio en borrador (`is_scrutinized = true`, `is_saved = false`)
1. La Administración entra en Escrutinios y pulsa **Generar Escrutinio / Escrutar** sobre el sorteo cuyos resultados ya ha cargado el sistema.
2. El sistema calcula los premios de sus participaciones en base a `lottery_results` y los muestra en pantalla para revisión del lotero.
3. **Estado en esta fase:** es un **borrador**. Las participaciones **todavía no** tienen el premio asignado de forma definitiva ni se notifican premios ni se habilita liquidación/pago.

### Fase B — Confirmación definitiva (`is_saved = true`)
1. Cuando la Administración verifica que los números e importes son correctos, pulsa **Confirmar Escrutinio**.
2. Solo en este momento (`is_saved = true`):
   - Se asignan definitivamente los premios a cada participación (`syncAfterScrutinySaved()`).
   - Se disparan las notificaciones/resúmenes de premios correspondientes a entidad/administración.
   - El escrutinio queda **bloqueado** para ediciones posteriores.

---

## 4. Corrección por la Administración antes de confirmar (Números e Importes)

Si antes de confirmar (`is_saved = false`) el lotero detecta un error en los resultados cargados —ya sea en un **número premiado** o en un **importe de premio**—, puede corregirlo **bajo su responsabilidad**, siguiendo estas reglas obligatorias:

1. **Ámbito de edición:**
   - Permitir editar **tanto números** (1º premio, 2º premio, extracciones, terminaciones, reintegros, etc.) **como importes** mientras `is_saved = false`.
   - Al modificar cualquier número o importe, el sistema recalcula automáticamente el borrador del escrutinio de esa Administración antes de permitir confirmar.
2. **Modal de confirmación estricta (palabra de seguridad):**
   - Tanto al editar un número como al editar un importe, debe mostrarse un modal de advertencia explicando que va a alterar resultados oficiales bajo su responsabilidad.
   - Para poder guardar el cambio, el usuario debe escribir explícitamente una **palabra de confirmación** (por ejemplo, `CONFIRMAR`). Hasta que no coincida exactamente, el botón de guardar permanece deshabilitado.
3. **Log de auditoría obligatorio:**
   - Cada modificación debe quedar registrada en base de datos (tabla de auditoría de escrutinio/resultados) con:
     - `lottery_id` (sorteo)
     - `administration_id` (administración que realiza el cambio)
     - `user_id` (usuario que ejecuta la acción)
     - `field` / tipo de cambio (`number` o `amount`, y categoría afectada)
     - `old_value` (valor anterior)
     - `new_value` (valor nuevo)
     - `confirmation_word` / confirmación explícita y `ip_address` / `created_at`
4. **Aviso automático por correo al SuperAdmin:**
   - Inmediatamente tras guardarse una corrección (de número o de importe), el sistema envía un **correo electrónico de alerta al SuperAdmin** con:
     - Administración y usuario que hizo el cambio.
     - Sorteo afectado.
     - Detalle exacto: campo modificado, valor anterior → valor nuevo y fecha/hora.
   - **Finalidad:** permitir que el SuperAdmin compruebe al instante si el fallo venía de SELAE/sistema (y corregirlo a tiempo para el resto de administraciones antes de que confirmen su escrutinio) o si ha sido un error de la propia administración.

---

## 5. Notas legales y técnicas sobre fuentes externas (GAdmin vs. SELAE)

- **Fuente recomendada para Partilot:** los endpoints públicos de **SELAE** (`loteriasyapuestas.es`), que ya se utilizan parcialmente en `LotteryController.php`. Son datos públicos oficiales y no dependen de licencias de terceros.
- **Uso de la API de GAdmin (como en El Búho Lotero):**
  - En El Búho Lotero (`GadminProtocolService`), la app se comunica mediante un protocolo XML cifrado propietario con el backend de GAdmin asociado a la licencia de esa administración (`apiKey: elbuhodelarioja.com`).
  - Reutilizar esa conexión/credenciales desde **Partilot** (plataforma multi-administración distinta) **no es viable ni legalmente recomendable**: vulneraría los términos de licencia del software propietario de GAdmin (cesión/uso por terceros no licenciados) y expondría a Partilot a bloqueos o revocación de acceso.
  - Si en el futuro se quisiera integrar GAdmin en Partilot, requeriría **acuerdo/autorización expresa y credenciales propias** emitidas por el proveedor de GAdmin para Partilot.
