# AGENTS.md — guía operativa para agentes

Este repositorio es un **esqueleto PHP server-rendered** para apps pequeñas/medianas:
Slim 4 + PHP-DI + Eloquent standalone + Phinx + Twig + SQLite. El objetivo es que el
clon funcione en Termux (ARM 32-bit) **sin toolchain de compilación**, sin Node, sin
bundler, sin CDNs y sin paso de build. `app/` es el dominio del usuario; `framework/`
es infraestructura reusable; `framework/scaffolds/*` son demos copiables.

## Invariantes (no romper)

- **Sin build para quien usa el esqueleto.** No agregar pasos que exijan Node, npm,
  bundler ni compilación en el flujo de instalación/migración/ejecución.
- **Sin CDNs ni recursos remotos en runtime.** Assets locales en `public/assets/`
  (o en el scaffold correspondiente), servidos con `integrity="sha384-..."`.
  Si cambiás un asset, recalculá el SRI y actualizá el `<link>`/`<script>`.
- **Sin JS nuevo fuera de los bloques permitidos.** El shell usa bloques inline
  concretos (pre-pintado de tema/sidebar, `shell()`/`toastStack()` de Alpine) y
  `public/assets/app.js` con SRI para la lógica no crítica (toasts, foco, diálogos,
  doble submit). Para los demos, el JS vive en su scaffold y se instala con el demo.
  No agregar `<script>` sueltos ni `onclick` con datos no confiables.
- **URLs siempre por helper.** En Twig `{{ url('/ruta') }}`; en PHP
  `Framework\Http\Url::path('/ruta')`. Nunca literales raíz-absolutos: rompen
  `APP_BASE_PATH`.
- **El estado de un listado se valida contra un whitelist.** Búsqueda, orden y
  filtros de un listado server-rendered se leen con `Framework\Http\ListQuery`:
  el request nunca aporta un nombre de columna (sólo entra lo declarado en
  `search`, `sort` y `filters`) y `Pagination` conserva ese estado en sus
  enlaces. Los listados con búsqueda u orden usan `ListQuery`, nunca un
  `orderBy` con un valor del request. La excepción es `contacts`: su orden es de
  Tabulator (`sort[i][field]`, multi-orden, contrato AJAX) y no estado de URL,
  así que no usa `ListQuery`.
- **Los textos visibles del cromo y de las páginas van por catálogo.** En
  componentes, layouts y páginas se usa `{{ t('clave') }}` (o `|trans`) con la
  clave en inglés; el texto vive en `lang/{es,en}.php`. Desde PHP la misma clave
  sale con `Framework\I18n\Trans::t('clave')` (`t()` y `|trans` son sólo de
  Twig), que es lo que usa un controlador para un flash y lo que usa el validador
  para sus mensajes. No se agregan literales españoles nuevos a layouts,
  componentes, páginas, controladores ni a los demos (`framework/scaffolds/**`).
  El catálogo base `lang/<locale>.php` es del cromo y de la app. Cada demo aporta
  el suyo en `framework/scaffolds/<demo>/lang/<locale>/<demo>.php`, que el
  instalador copia a `lang/<locale>/<demo>.php`: sus claves existen **sólo**
  mientras el demo está instalado, y una clave de demo (`tasks.*`, `contacts.*`,
  `notes.*`, `invoices.*`, `nav.<demo>`) nunca se escribe en el catálogo base.
  Una clave nueva va en los dos idiomas, y la paridad es/en se mantiene **por
  archivo**: `lang/<locale>.php` contra `lang/<locale>.php` y cada catálogo de
  demo contra su pareja. Los metadatos de cada módulo (`label`, `summary`, `why`
  en `config/navigation/<demo>.php`) son CLAVES del catálogo de ese demo que se
  traducen al render, y un JS de scaffold no lleva texto visible: el servidor le
  manda el diccionario (`data-*` con JSON). Los cuatro demos se traducen, nombre
  del módulo incluido (`nav.tasks`/`nav.contacts`/`nav.notes`/`nav.invoices`
  dicen «Tareas»/«Contactos»/«Notas»/«Facturas»): ningún demo deja su texto en un
  solo idioma, salvo las palabras que se escriben igual en los dos («Email», «#»).
  Las fechas y cantidades visibles van por `Framework\I18n\Format` (o los filtros
  `|num`/`|localdate`), nunca por un patrón escrito en la vista, el controlador
  o el scaffold; los valores de formulario y las APIs quedan crudos (ISO y `.`).
- **El locale se resuelve por petición.** Precedencia: `?lang=` > sesión >
  `Accept-Language` > `APP_LOCALE` (default `es`; fallback de catálogo
  `APP_FALLBACK_LOCALE`, default `en`). El orden vive en
  `Framework\I18n\LocaleResolver` (función pura) y lo aplica
  `Framework\Http\Middleware\LocaleMiddleware`, registrado en
  `config/middleware.php` para correr después de `SessionMiddleware`. El
  middleware fija el traductor en **cada** request (el proceso atiende varias:
  nunca se confía en el valor anterior), guarda la elección explícita en la
  sesión sólo si hay una abierta (una API sin sesión negocia con
  `Accept-Language`) y agrega `Vary: Accept-Language`. El visitante elige con el
  selector del footer: `POST /locale`, con CSRF y redirect sólo a rutas locales
  (`redirect_to` no acepta `//host` ni URLs absolutas). Los dos defaults se
  documentan en la guía, no en `.env.example`.
- **Las migraciones son la única fuente del esquema.** No crear tablas a mano ni
  duplicar el esquema en tests. Los seeds son datos, no schema.
- **`app/` es del usuario; `framework/` es reusable.** No metas reglas de negocio
  de una app en `framework/`. `framework/` no debe depender de `App\`.
- **Los demos no se editan a mano en dos lugares.** La fuente es
  `framework/scaffolds/<demo>/`; `composer demo:<demo>:install` copia a `app/`,
  `routes/`, `resources/views/`, `database/` y `tests/`. Si editás una demo ya
  instalada, sincronizá el scaffold o volvé a instalarla.
- **La documentación copiada se regenera, no se mantiene a mano.** Los `.md` de la
  raíz y de `docs/` declaran la ruta del archivo que copian; `composer docs:sync`
  reescribe la copia desde el repo. No hay gate local de documentación: CI corre
  `docs:sync` y exige el árbol limpio, así que el fallo siempre trae su arreglo.
  Un fragmento se marca `excerpt` en el fence y queda afuera.
- **El tutorial se documenta con capturas del resultado.** Toda sección cuyo efecto sea
  visible termina con la captura de ese efecto, tomada del estado que la sección deja. Si
  el efecto es un cambio de idioma, van las dos (es/en) desde la misma pantalla y el mismo
  usuario: la captura es la evidencia, no la descripción de lo que debería verse.

## Mapa rápido

| Ruta | Qué es |
|---|---|
| `app/` | Código de la app: todas las entidades van planas en `app/Models` y `app/Http/Controllers`, que es lo que enseña el tutorial. Los demos siguen esa misma convención (`app/Models/Task.php`), así que instalar uno no crea un namespace `App\<Demo>`; su único agrupamiento es la migración en `database/migrations/<demo>/`, que reserva una banda de versiones (`tasks` 900, `notes` 910, `contacts` 920, `invoices` 930). |
| `framework/Auth` | Sesión, remember-me, throttle, provider de usuarios. |
| `framework/Http` | Controller base, CSRF, Flash, ListQuery, Pagination, Url, middlewares. |
| `framework/Validation` | Validator propio (respect/validation). |
| `framework/I18n` | Traductor (symfony/translation), extensión Twig con `t()`/`trans` y los filtros de formato `num`/`localdate`, `Trans::t()`, `Format` con `LocaleData` (fechas y cantidades por locale, ciclo horario global de 12 h por defecto) y resolutor del locale por request (`?lang=` > sesión > `Accept-Language` > `APP_LOCALE`). |
| `framework/scaffolds/*` | Demos instalables (tasks, contacts, notes, invoices). |
| `routes/*.php` | Rutas por convención; `web.php` primero, el resto alfabético. |
| `resources/views/` | Twig: layouts, componentes, partials. |
| `lang/{es,en}.php` | Catálogo base del cromo y de la app (`clave => texto`); cada demo trae el suyo en `lang/<locale>/<demo>.php` y sólo existe instalado. |
| `database/migrations` | Esquema (Phinx). `database/seeds` datos iniciales. Las migraciones de cada demo viven en `database/migrations/<demo>/`: es la única excepción al layout plano, para reservar la banda de versiones. |
| `tests/` | Tests de la app y de tus entidades: contratos del framework, comportamiento HTTP y scripts. Una carpeta por entidad (`tests/<Entidad>/Http/`, `namespace Tests\<Entidad>\Http`); los tests de cada demo viajan en su scaffold. |
| `scripts/` | `lint`, `docs-sync`, `phpstan`, `migrate-fresh`, `demo`, `serve`, backup. |

## Comandos

```bash
composer install:termux     # Termux/32-bit; en 64-bit: composer install
composer migrate            # aplicar migraciones
composer make:migration Nombre  # crea database/migrations/NNN_nombre.php con el siguiente número libre
composer make:model Nombre      # esqueleto de app/Models/Nombre.php (tabla y fillable)
composer test               # PHPUnit de la app base
composer lint               # lint propio
composer phpstan            # PHPStan nivel 5 (PHAR, sin dependencias)
composer docs:sync          # regenerar las copias de la documentación
composer verify             # gate: lint + phpstan + test + migrate:fresh
composer check:32bit        # gate manual: exit 0 solo en PHP de 32 bits
php -S 127.0.0.1:8080 -t public   # servidor de desarrollo (no usar 0.0.0.0 en LAN)
```

Demos:

```bash
composer demo:tasks:install
composer demo:tasks:remove
composer demo:contacts:install
composer demo:contacts:remove
composer demo:notes:install
composer demo:notes:remove
composer demo:invoices:install
composer demo:invoices:remove
```

`composer verify` **no** instala demos: los tests de scaffold solo corren si el demo
está instalado (CI lo hace con la matriz `demo-round-trip`). Si tocás un scaffold,
instalalo y corré `composer test` antes de cerrar.

## Flujo recomendado

1. Leé `README.md`, `DESIGN.md`, `.ai/steering/` y el scaffold que vas a tocar.
2. Si el cambio es de dominio, hacelo en `app/`; si es infra reusable, en `framework/`.
3. Si agregás una entidad, creá su archivo en `routes/`, su migración y sus vistas;
   no edites `bootstrap/app.php` para registrarla. La migración se crea con
   `composer make:migration Create<Entidad>Table` (el número lo asigna el script) y
   el modelo con `composer make:model <Entidad>`, que deja el esqueleto con el docblock
   de `@property`/`@method` a completar con las columnas de la migración.
4. Si agregás una ruta mutante, incluí el token CSRF (`components/form/csrf.twig`) y
   verificá el comportamiento HTMX (región, `HX-Trigger`, `HX-Push-Url`).
5. Corré `composer verify` y, si corresponde, el demo instalado + `composer test`.
6. Si tocaste un archivo que la documentación copia, corré `composer docs:sync`.

## Definición de "done"

- `composer verify` verde.
- Tests nuevos para la ruta de fallo (no solo el happy path): CSRF inválido,
  404/405, validación, permisos.
- Sin URLs externas nuevas, sin CDNs, sin pasos de build.
- SRI actualizado si cambió un asset.
- `composer docs:sync` aplicado si el cambio toca un archivo que la documentación copia.
- Si el cambio afecta el esquema: migración nueva (no editar una ya aplicada) y
  `composer migrate:fresh` verde.

## Seguridad y datos

- No commits de `.env`, `database/*.sqlite`, `storage/`, backups ni secretos.
- CSRF es global (`Slim\Csrf\Guard`): toda ruta POST/PUT/PATCH/DELETE necesita token.
- Las cookies de sesión/remember-me son HttpOnly y SameSite=Lax; `Secure` se activa
  con `SESSION_SECURE=true` detrás de HTTPS.
- No imprimas tokens, contraseñas ni valores de `.env` en logs o respuestas.
- Los demos son demos: no asumen ownership multiusuario. Si convertís uno en app
  real, agregá `user_id`/autorización antes de exponerlo.

## Limitaciones conocidas

- Tailwind se compila en el navegador con `tailwind-browser`; daisyUI se sirve
  completo. Es una decisión deliberada para no agregar build; implica FOUC y
  dependencia de JS para las utilidades.
- No hay CSP estricta: el stack usa JS inline y Alpine/Tailwind runtime. No agregar
  una CSP que rompa la app sin rediseñar esos puntos.
- `expires_at`/`attempted_at` son enteros Unix: en PHP de 32 bits hay límite en 2038.
- `php -S` es de desarrollo (single-thread); para producción usar nginx/Caddy + PHP-FPM.
