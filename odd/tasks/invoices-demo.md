# Feature: demo padre/hijo `invoices`

Añade un tercer patrón a los demos instalables: dos entidades con relación uno-a-muchos
(factura y sus líneas), con FK real, borrado en cascada y lista anidada. Cierra el hueco
que el propio tutorial declara ("qué no prueba: que el patrón sirva para entidades con
relaciones", `docs/tutorial-crud.md:3460`).

Rama: `feat/invoices-demo`. Banda de migraciones: 930/931.

## Specs

- **S1** El demo se instala y se quita con `composer demo:invoices:install` y
  `composer demo:invoices:remove`, igual que `tasks`, `contacts` y `notes`. La fuente
  vive en `framework/scaffolds/invoices/` y el instalador copia a `app/`, `routes/`,
  `resources/views/`, `database/`, `lang/`, `config/navigation/` y `tests/`.
- **S2** Dos tablas, dos migraciones en la banda 930:
  `invoices` (`id`, `number` string 20 con índice único, `client` string 120,
  `created_at`, `updated_at`) e `invoice_lines` (`id`, `invoice_id` con FK a
  `invoices.id` `ON DELETE CASCADE` e índice, `concept` string 160, `qty` entero,
  `unit_price_cents` entero, `created_at`, `updated_at`). Los modelos son
  `App\Models\Invoice` y `App\Models\InvoiceLine`, planos como el resto de los demos.
- **S3** Los importes se guardan en **centavos enteros**; nunca en coma flotante. El
  total de una factura es `sum(qty * unit_price_cents)` en enteros, y se muestra con
  dos decimales y el separador del locale: `1.234,56` en `es`, `1,234.56` en `en`
  (filtro `|num`). Una factura sin líneas muestra `0,00`.
- **S4** Rutas, todas detrás de `RequireAuthMiddleware` como en los otros demos:
  `GET /invoices` (lista), `POST /invoices` (alta), `GET /invoices/{id}` (detalle con
  sus líneas), `POST /invoices/{id}/lines` (alta de línea),
  `POST /invoices/{id}/lines/{lineId}/delete` (baja de línea) y
  `POST /invoices/{id}/delete` (baja de la factura). Las mutaciones entran por
  `POST`: un formulario HTML sólo envía `GET`/`POST`, así el demo funciona sin JS
  (D5).
- **S5** La lista usa `ListQuery`: `q` busca en `number` y `client`, `sort` acepta sólo
  `number`, `client` y `created_at`, `dir` es `asc`/`desc`, y la paginación conserva el
  estado. Un `sort` fuera del whitelist no llega al SQL: se ignora y se ordena por el
  default. No hay `orderBy` con valores del request fuera de `ListQuery`.
- **S6** El listado carga las líneas de la página con eager loading (`with('lines')`) y
  calcula el total en PHP; ninguna fila dispara una consulta por factura.
- **S7** `POST /invoices` valida `number` (`required|max:20`) y `client`
  (`required|max:120`). Un `number` ya usado responde 422 con el error en el campo
  `number` y no crea la fila; el índice único es la garantía y la consulta previa el
  mensaje. El 422 reabre el modal de alta con los errores por campo.
- **S8** `POST /invoices/{id}/lines` valida `concept` (`required|max:160`), `qty`
  (`required|numeric`, además rango 1..999) y `unit_price` (`required|numeric`, además
  entre 0 y 999.999,99; se interpreta crudo con `.` y se guarda como centavos). Cada fallo de rango o
  de formato produce su propio mensaje de campo en el 422; ninguna línea se escribe si
  algo falla.
- **S9** Un `{id}` de factura inexistente en cualquier ruta del grupo responde 404. Una
  línea que existe pero pertenece a otra factura también responde 404, y no se borra:
  el `{id}` del padre es la autoridad, no el `lineId`.
- **S10** `DELETE /invoices/{id}` borra la factura **y sus líneas** en la misma
  operación, por el `CASCADE` declarado en la migración. La conexión ya corre con
  `foreign_keys` encendidas (`config/container.php:83` `foreign_key_constraints` y
  `tests/Support/SchemaIntegrityTest.php`), así que el demo no toca el pragma ni borra
  hijos a mano; sólo declara la FK y el test cuenta filas.
- **S11** Toda la UI visible del demo pasa por catálogo: `lang/es/invoices.php` y
  `lang/en/invoices.php`, paridad de claves por archivo, incluidas `nav.invoices`,
  `invoices.summary` e `invoices.why` para el sidebar y la ficha de la portada. Fechas
  y cantidades por `Format`/`|num`/`|localdate`; valores de formulario crudos.
- **S12** El demo se integra al resto del esqueleto sin tocar código del framework:
  entrada en `scripts/demo.php` (`tables` con la hija primero, `migrations`,
  `seeder`), scripts de `composer.json`, fila en la matriz `demo-round-trip` de CI con
  su lista de residuos, y mención en las tablas/enumeraciones de demos de `README.md`,
  `AGENTS.md`, la guía y `.ai/steering/`.
- **S13** Los tests del demo viajan con el scaffold en `tests/Invoices/` y cubren: la
  lista con búsqueda/orden/paginación (incluido el `sort` fuera del whitelist), el alta
  válida e inválida, el 422 con errores por campo, el 404 de padre y el 404 de línea
  ajena, el borrado en cascada con conteo de filas en ambas tablas, el rechazo por CSRF
  inválido y el redirect a `/login` sin sesión. La cascada se prueba contando filas, no
  leyendo el pragma.
- **S14** La prosa del tutorial que hoy declara ese techo se corrige: la frase de
  `docs/tutorial-crud.md:3460` deja de afirmar que el patrón no se probó con relaciones
  y apunta al demo. No se agrega capítulo nuevo al tutorial.
- **S15** El total de una factura no puede pasar de 999.999,99 (99.999.999 centavos).
  El alta de una línea que dejaría el total por encima responde 422 con
  `invoices.error_total` en el campo `unit_price` y no escribe fila; una línea que
  cabe se guarda y el detalle sigue renderizando. La comprobación no multiplica antes
  de acotar: en PHP de 32 bits `999 × 99.999.999` sale del entero y se vuelve float,
  y `lineTotalCents()`/`totalCents()` declaran `: int`. El techo y su comparación
  viven en `InvoiceLine` (`MAX_TOTAL_CENTS` y `wouldExceedInvoiceTotal()`), porque
  el alta del controlador no es la única puerta de escritura; la comparación se
  decide con división entera y con la suma contra el total ya guardado.

## Tasks

- **T1** ~~`PRAGMA foreign_keys=ON` en la conexión + test de cascada~~ **descartada**
  (L4): ya está en `config/container.php:83` y lo fija `tests/Support/SchemaIntegrityTest.php`.
- **T2** Scaffold `framework/scaffolds/invoices/`: modelos, migraciones 930/931,
  controlador, rutas, seeder, vistas, catálogos es/en y ficha de navegación. —
  `16d0cb3` (modelos, migraciones, controlador, rutas, seeder) y `beaa87c` (vistas,
  catálogos, navegación).
- **T3** Tests del scaffold (`tests/Invoices/`, 20 tests) y ajuste de los tests que
  enumeraban módulos. — `c86f576`.
- **T4** Glue de instalación: `scripts/demo.php` y `composer.json`. — `b6dbe94`.
- **T5** Matriz de CI y docs enumerados (`README`, `AGENTS`, guía, tutorial,
  `PRODUCT`, `CONTRIBUTING`, `.ai/steering`). — `b6dbe94` (CI) y `0af7a9e` (docs);
  `composer docs:sync` sin cambios pendientes.
- **T6** Gate: `composer verify` verde — lint 148 archivos, PHPStan sin errores, 356
  tests / 6134 aserciones con `invoices` instalado, `migrate:fresh` OK — y la matriz
  de demos completa: tasks 403, contacts 373, notes 361, base sin demos 336, todas
  OK; el `remove` no deja residuos.

## Log

- **L1** «revisa el proyecto, especificamente los demos, y dime alguna idea interesante
  para mejorarlos. Teniendo en cuenta la naturaleza y utilidad de este proyecto.»
- **L2** «este me parece correcto "un demo padre/hijo (demo:projects)"» — aprueba la idea
  A de la propuesta (demo padre/hijo con FK, carga de hijos, ruta anidada y el gotcha
  del pragma).
- **L3** Respuestas del cuestionario: entidades **«invoices + lines»** (opción elegida,
  con su preview: `GET /invoices`, `GET /invoices/{id}/lines`, `POST
  /invoices/{id}/lines`, `DELETE /invoices/{id}`, tablas `invoices` e `lines` con
  `invoice_id`, y totales con `|num` por locale); y PRAGMA **«Activar el pragma en la
  conexión»** (`PRAGMA foreign_keys=ON` junto a WAL).
- **D1** (decisión técnica, no del usuario) La tabla hija se llama `invoice_lines` y el
  modelo `InvoiceLine`, no `lines`: `lines` es un nombre demasiado genérico para una
  base que va a crecer con las entidades del usuario, y la ruta sigue siendo
  `/invoices/{id}/lines`.
- **D2** No se agrega `issued_on`: el `Validator` sólo tiene `required|string|email|
  numeric|max|min` (`framework/Validation/Validator.php:113-124`) y una fecha sin regla
  de validación es un campo roto. El demo muestra `created_at` con `|localdate`, que ya
  es el camino documentado, y no se inventa una regla nueva de framework.
- **D3** `qty` y `unit_price` se validan con `required|numeric` y se acotan con un
  chequeo explícito (1..999 y >= 0), porque `min`/`max` del `Validator` son longitud de
  texto, no rango numérico. Se documenta en el controlador para que nadie lo lea como
  un descuido.
- **L4** Corrección del agente: en la propuesta afirmé que la app "sólo activa
  `PRAGMA journal_mode=WAL`" y que el `CASCADE` no disparaba. Es falso: `config/container.php:83`
  ya declara `foreign_key_constraints => true`, el conector de illuminate/database
  v13.33.0 ejecuta `pragma foreign_keys = ON` (`vendor/illuminate/database/Connectors/SQLiteConnector.php:91-100`)
  y `tests/Support/SchemaIntegrityTest.php` ya prueba el pragma, la declaración de la FK
  y la cascada real de `remember_tokens`. La decisión del usuario ("activar el pragma en
  la conexión") ya estaba tomada y aplicada; T1 se descarta y el demo no requiere ningún
  cambio de framework. La opción de la pregunta se resolvió, no se revirtió.
- **L5** Ajustes de alcance durante la implementación: las mutaciones quedan en
  `POST` y no en `DELETE`/`PUT` (D5); `qty` `"0"` se rechaza con el mensaje genérico
  de `required` y no con `invoices.error_qty` (D6).
- **L6** Evidencia: `composer verify` (lint 148 archivos, PHPStan OK, 356 tests /
  6134 aserciones, migrate:fresh OK); matriz `tasks` 403 / `contacts` 373 / `notes`
  361 / base 336 tests, todas OK, y `composer demo:invoices:remove` sin residuos.
  `composer docs:sync` informó «nada que sincronizar».
- **D5** Las mutaciones usan `POST`, aunque el preview de la opción hablaba de
  `DELETE`: en este stack los formularios sólo envían `GET`/`POST`, y el demo nuevo
  sigue el patrón de `notes` (funciona sin JS) en vez del de `tasks` (htmx con
  verbos reales). El método no describe la intención, la describe la URL.
- **D6** `qty` `"0"` cae en la regla `required` y no en el rango: `notEmpty()` de
  respect/validation trata `"0"` como vacío. El resultado es el correcto —no se
  escribe la línea y el 422 trae un mensaje de campo—, así que se fija con un test
  y se documenta en el controlador en vez de agregar una regla al `Validator`.
- **L7** Revisión nativa (linaje `review-524b1ca2ea841431`, lentes risk/reliability/
  readability): el refutador confirmó R1-001 como CRITICAL e introducido por este
  candidato —`qty` 999 con precio 25.000,00 da 2.497.500.000 centavos, en PHP de 32
  bits desborda `int`, el producto se vuelve float y el `: int` de
  `lineTotalCents()` deja el detalle y el listado en 500 permanente con datos que el
  backend aceptó—. Corrección acotada: S15, `MAX_TOTAL_CENTS` comprobado sin
  multiplicar, clave `invoices.error_total` en los dos catálogos y en el literal de
  `I18nDemosTest`, y dos tests nuevos (358 tests / 6153 aserciones, PHPStan limpio).
- **L8** Comentario del usuario sobre la factura sembrada 12: el detalle muestra
  220.000,00 y «si sumas» daba 212.500,00. No era un defecto de cálculo —la línea
  «Ajuste de importes» tiene cantidad 2 y los 212.500 son la suma de los **precios
  unitarios**—, pero el total estaba arriba de la tabla y no cerraba la columna que
  lo produce. Se movió a un `<tfoot>` con la etiqueta «Total de las líneas», la tabla
  se pinta siempre (sin líneas, el cuerpo lleva una fila que ocupa las columnas) y
  dos tests atan el pie a la suma de los totales **renderizados** de cada fila, no a
  `Invoice::totalCents()`.
- **L9** Pasada de revisión de código y visual con el feedback del usuario. Código:
  una sola constante de techo en el modelo (se eliminó la duplicada `MAX_CENTS`, y
  el mensaje del precio pasó a decir el rango real), la regla del total se movió de
  controlador a `InvoiceLine::wouldExceedInvoiceTotal()`, el test del pie se ata a
  `id="invoice-line-total-<id>"` y no a una clase CSS, y se agregó
  `InvoiceEagerLoadingTest` que cuenta consultas a `invoice_lines` con 2 y con 8
  facturas para fijar S6. Visual (ego-browser, 1280 px, tema oscuro y claro): el
  borrado pasó de `btn-error` con etiqueta en el header a icono ghost con
  `aria-label`, el alta de línea se separó de la tabla con `border-t`, y
  `invoices.lines_count` formatea el número con `|num` (invariante de `Format`).
  El conteo de líneas se fija con un test de 1.000 líneas (`Líneas: 1.000`, no `1000`).
  Gates: 363 tests / 6185 aserciones, PHPStan y lint verdes.
