# Guía paso a paso — Framework base en Termux (Slim 4 + Eloquent + Twig + HTMX/Alpine/daisyUI)

Stack confirmado: Slim 4, php-di, phpdotenv, Eloquent (Capsule standalone), Phinx, **respect/validation**, Twig, slim/csrf, **monolog/monolog**, whoops (solo dev), PHPUnit/PHPStan (calidad), SQLite3, HTMX + Alpine.js + **daisyUI 5 as-is** (los tres vendorizados, cero CDN en producción), estructura de carpetas al estilo Laravel.

> Nota sobre `respect/validation`: buena decisión — su repo tiene actividad reciente, a diferencia de `illuminate/validation` standalone (pesado) o alternativas abandonadas.
>
> Nota sobre daisyUI: se usa **as-is**, temas claro/oscuro por defecto, sin personalizar. Nada de `dark:` utilities (el tema lo gobierna `data-theme`), nada de JS de terceros, nada de variantes `is-drawer-*` (no existen en el CSS linkeado — verificado, capítulo 14).

> **Las copias de archivos que hay en esta guía se regeneran, no se mantienen a mano.** Cada bloque que declara un archivo del repo (`framework/scaffolds/tasks/resources/views/pages/tasks/_list.twig`, por ejemplo) es una copia literal de ese archivo: `composer docs:sync` la reescribe desde el repo y CI exige que la copia commiteada coincida. Un fragmento (un método suelto, tres líneas de un array) se marca `excerpt` en el info string y queda fuera del control. El motivo es medido: la primera vez que se comparó, **27 de 56 copias estaban viejas** (una vista tenía tres features de atraso).

## Índice
1. Preparar Termux
2. Instalar Composer
3. Estructura de carpetas (Laravel-way)
4. Dependencias del backend
5. Variables de entorno (`.env.example` + `.env`)
6. Contenedor DI (con base resiliente)
7. Bootstrap de la app y pipeline de middlewares
8. Sesiones nativas (middleware propio)
9. Rutas, controladores y auth (login/logout/remember-me)
10. Modelos Eloquent (+ User y RememberToken)
11. Migraciones con Phinx (+ seed del admin)
12. Validación estilo Laravel sobre respect/validation
13. CSRF en formularios Twig
14. Frontend: assets vendorizados + SRI (nada de CDN)
15. Shell de la app: sidebar, header, temas y footer
16. Ejemplo funcional de punta a punta (lista de tareas con HTMX + paginación reutilizable)
17. Levantar el servidor y mantenerlo vivo (+ backup)
18. El capítulo que de verdad importa: 32 bits
19. Antes de exponer la app fuera de tu teléfono
20. Testing: testear el esqueleto, no la demo (+ suite de auth y paginación)
21. Troubleshooting: síntomas, no theory
22. Cómo verificar esta guía tú mismo
23. Archivos que existen pero NO se replican

---

## 1. Preparar Termux

Verifica primero tu arquitectura y actualiza los repos:

```bash
uname -m
# armv7l -> 32-bit ARM | aarch64 -> 64-bit ARM

pkg update -y && pkg upgrade -y
termux-setup-storage
```

Si `pkg update` trae paquetes muy viejos para tu arquitectura, cambia de mirror antes de seguir:

```bash
termux-change-repo
```

Instala lo básico:

```bash
pkg install php git curl wget unzip nano -y
```

Verifica PHP y que traiga soporte de SQLite (en Termux normalmente viene incluido en el mismo paquete `php`, no como paquete aparte):

```bash
php -v
php -m | grep -i sqlite
# deberías ver: pdo_sqlite y sqlite3
```

Si no aparecen, busca el módulo suelto con `pkg search php` — pero en la gran mayoría de instalaciones de Termux ya viene compilado adentro.

## 2. Instalar Composer

```bash
curl -sS https://getcomposer.org/installer -o composer-setup.php
php composer-setup.php --install-dir="$PREFIX/bin" --filename=composer
rm composer-setup.php
composer --version
```

Para evitar que el solver de dependencias se quede sin memoria (el problema clásico con Eloquent en 32 bits), déjalo seteado de forma permanente en tu shell. Ojo: el valor es `1024M`, NO `-1` (cap. 18.1 explica por qué `-1` te mata sin mensaje):

```bash
echo 'export COMPOSER_MEMORY_LIMIT=1024M' >> ~/.bashrc
source ~/.bashrc
```

## 3. Estructura de carpetas (Laravel-way)

```bash
mkdir -p ~/proyectos && cd ~/proyectos
mkdir mi-app && cd mi-app

mkdir -p app/Http/Controllers/Auth app/Http/Middleware app/Models framework/Auth framework/Http/Middleware framework/Validation framework/Docs framework/Support framework/I18n app/Support
mkdir -p bootstrap config database/migrations database/seeds lang
mkdir -p public/assets resources/views/layouts resources/views/layouts/parts resources/views/components resources/views/pages
mkdir -p routes storage/logs storage/cache/twig storage/sessions
mkdir -p tests/Http tests/Support
```

Árbol final (lo que va a git; `storage/`, `vendor/`, `.env` y la base NO viajan, ver `.gitignore` en el cap. 5):

```
mi-app/
├── framework/
│   ├── Auth/
│   │   ├── Auth.php
│   │   ├── RememberMe.php
│   │   ├── RememberToken.php
│   │   ├── Throttle.php
│   │   └── UserProvider.php
│   ├── Http/
│   │   ├── Controller.php
│   │   ├── CsrfTokens.php
│   │   ├── Flash.php
│   │   ├── ListQuery.php
│   │   ├── Pagination.php
│   │   ├── Url.php
│   │   └── Middleware/
│   │       ├── SessionMiddleware.php
│   │       ├── SecurityHeadersMiddleware.php
│   │       ├── RememberMeMiddleware.php
│   │       └── RequireAuthMiddleware.php
│   ├── Validation/
│   │   └── Validator.php
│   ├── Docs/
│   │   └── CodeBlocks.php          # tooling de docs, no runtime
│   ├── Support/
│   │   └── Env.php                 # lectura tipada del entorno (get/bool/int)
│   ├── I18n/
│   │   ├── LocaleResolver.php      # locale de cada request (función pura: ?lang= > sesión > cabecera > default)
│   │   ├── Trans.php               # Trans::t() para PHP (flashes, scripts)
│   │   ├── TranslatorFactory.php   # traductor: catálogos de lang/ + default APP_LOCALE
│   │   └── TranslationExtension.php # t() y |trans en Twig, sin twig-bridge
│   └── scaffolds/
│       ├── tasks/                  # demo opcional: composer demo:tasks:install
│       │   ├── app/{Models,Http/Controllers}/
│       │   ├── database/{migrations,seeds}/tasks/
│       │   ├── resources/views/pages/tasks/
│       │   ├── routes/tasks.php
│       │   └── tests/Tasks/
│       ├── notes/                  # demo del tutorial, en inglés: composer demo:notes:install
│       │   ├── app/{Models,Http/Controllers}/
│       │   ├── database/{migrations,seeds}/notes/
│       │   ├── resources/views/pages/notes/
│       │   ├── routes/notes.php
│       │   └── tests/Notes/
│       ├── contacts/               # demo Tabulator: composer demo:contacts:install
│       │   ├── app/{Models,Http/Controllers}/
│       │   ├── database/{migrations,seeds}/contacts/
│       │   ├── public/assets/{vendor/tabulator,css,js}/
│       │   ├── resources/views/pages/contacts/
│       │   ├── routes/contacts.php
│       │   └── tests/Contacts/
│       └── invoices/               # demo padre/hijo: composer demo:invoices:install
│           ├── app/{Models,Http/Controllers}/
│           ├── database/{migrations,seeds}/invoices/
│           ├── resources/views/pages/invoices/
│           ├── routes/invoices.php
│           └── tests/Invoices/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   └── Auth/
│   │   │       └── AuthController.php
│   │   └── Middleware/
│   │       └── README.md           # middleware propio de la app
│   ├── Models/
│   │   └── User.php
│   └── Support/
│       └── README.md               # helpers propios de la app
├── bootstrap/
│   └── app.php
├── config/
│   ├── auth.php
│   ├── container.php
│   └── middleware.php
├── database/
│   ├── migrations/
│   │   ├── 001_create_users_table.php
│   │   ├── 002_create_remember_tokens_table.php
│   │   ├── 003_login_attempts.php
│   │   ├── 004_add_login_attempts_index.php
│   │   └── 005_add_rotated_at_to_remember_tokens.php
│   ├── seeds/
│   │   ├── AdminSeeder.php
│   │   └── DatabaseSeeder.php
│   └── database.sqlite             # se autocrea; NO va a git
├── lang/
│   ├── es.php                      # catálogo por defecto (S7: el español no cambia)
│   └── en.php                      # fallback
├── public/
│   ├── assets/                     # vendorizado, SÍ va a git
│   │   ├── tailwind-browser-4.3.3.js
│   │   ├── htmx-2.0.11.min.js
│   │   ├── alpine-3.17.4.min.js
│   │   └── daisyui-5.7.46.css
│   └── index.php
├── resources/
│   └── views/
│       ├── layouts/app.twig        # shell: sidebar+topbar+footer
│       ├── layouts/auth.twig       # acceso, sin shell
│       ├── layouts/parts/          # head, topbar, sidebar, toasts, footer, ink-tokens
│       ├── components/{ui,form,feedback,list,table,pagination}/ # reutilizable
│       ├── pages/home.twig
│       ├── pages/auth/login.twig
│       └── pages/errors/error.twig # standalone a propósito (cap. 7.1)
├── routes/
│   └── web.php                     # raíz + login/logout (rutas base)
├── storage/                        # se autocrea; NO va a git
│   ├── cache/twig/
│   ├── logs/
│   └── sessions/
├── tests/
│   ├── bootstrap.php
│   ├── Http/{AuthTest,BasePathTest,ErrorHandlingTest,LoginThrottleTest,RoutingTest,SecurityHeadersTest}.php
│   └── Support/{AppFactory,HttpTestCase,ValidatorTest,FlashTest,...}.php
├── .env                            # local; NO va a git (se genera de .env.example)
├── .env.example                    # SÍ va a git
├── .gitattributes
├── .gitignore
├── composer.json
├── composer.lock                   # SÍ va a git (cap. 18.1)
├── phinx.php
└── phpunit.xml
```

El demo de tareas no vive en `app/` por defecto: está en `framework/scaffolds/tasks/` y `composer demo:tasks:install` lo copia a `app/Models/Task.php`, `app/Http/Controllers/TaskController.php`, `resources/views/pages/tasks/`, `database/{migrations,seeds}/tasks/`, `tests/Tasks/`, `routes/tasks.php`, `config/navigation/tasks.php` (la entrada del módulo en el menú) y `lang/{es,en}/tasks.php` (sus claves de traducción). Sin ese comando, la app base queda limpia. El layout es plano, el mismo del tutorial: el demo no crea un namespace `App\Tasks`; lo único que agrupa por demo es la migración, en `database/migrations/tasks/`, para reservar la banda 900.

Hay cuatro demos (`tasks`, `contacts`, `notes` e `invoices`); el segundo, `contacts`, trae un CRUD de contactos y listado **Tabulator 6.7.1** vendorizado con SRI. El seed genera 100 contactos y la tabla filtra, pagina y ordena en el servidor (`filterMode`, `paginationMode` y `sortMode` en `'remote'` dentro de `contacts-tabulator.js`, con los filtros de cabecera nativos de la librería: 10 filas por defecto, selector 5/10/25/50/100). Se instala con `composer demo:contacts:install` y se quita con `composer demo:contacts:remove`. El cuarto, `invoices`, es el único con relación uno-a-muchos: `invoices` e `invoice_lines` con FK `ON DELETE CASCADE`, ruta anidada `/invoices/{id}/lines` y totales sumados en centavos enteros; se instala con `composer demo:invoices:install` y se quita con `composer demo:invoices:remove`. El instalador genérico vive en `scripts/demo.php` y resuelve el scaffold por nombre.

## 4. Dependencias del backend

```bash
composer init --name="tuusuario/mi-app" --type=project --require="php:>=8.4.1" --no-interaction

composer require slim/slim slim/psr7
composer require php-di/php-di
composer require vlucas/phpdotenv
composer require illuminate/database
composer require twig/twig slim/twig-view
composer require slim/csrf
# Sin ^ el instalador te trae respect/validation 3.x, donde Validator pasó a
# ser una interface: V::create(), assert() y las excepciones anidadas que usa
# este código ya no existen. Capítulo 12 roto en la primera request.
composer require "respect/validation:^2.0"
composer require monolog/monolog
# Catálogos del cromo con el traductor de Symfony (cap. 15.3). Illuminate ya la
# traía como transitiva de nesbot/carbon; declararla la fija como dependencia
# directa y evita que un cambio de carbon se la lleve puesta.
composer require symfony/translation

composer require robmorgan/phinx:^0.13
composer require --dev filp/whoops
composer require --dev phpunit/phpunit
```

> **Techo duro: Phinx queda en `^0.13`, y no es conservadurismo.** Verificado contra
> Packagist: las líneas 0.14, 0.15 y 0.16 exigen `php-64bit` (la 0.16.12 ni siquiera
> pide `php` a secas, pide `php-64bit >= 8.1` directo). En un ARM de 32 bits eso es
> imposible por arquitectura, no por versión: ningún bump dentro de esas líneas te
> salva. La 0.13.4 (`php >= 7.2`, sin requisito 64-bit) es la última instalable, y
> la API que usa esta guía (`change()`, `table()->...->create()`, `migrate`,
> `rollback -t 0`, `status`) es idéntica entre ambas. Si upstream algún día quita
> el requisito, se re-evalúa; mientras tanto, `^0.13` es techo, no pin.

> **PHP ≥ 8.4.1 obligatorio, sin atajos.** No lo fija un solo pin: `illuminate/database ^13.33`
> exige `^8.3`, y `symfony/clock` y `symfony/translation` (dependencias de runtime de
> Illuminate) más `phpunit/phpunit ^13.3` exigen `>=8.4.1`. Con un PHP menor no instala
> ni por clon (el lock falla el platform check) ni desde cero. Verifica primero con
> `php -v` (cap. 22.4); si tu Termux trae uno viejo, actualiza el paquete `php` antes de
> seguir. No hay fallback documentado porque implicaría retroceder varios pins a la vez.
>
> **Trade-off de pinear `respect/validation:^2.0`:** hoy resuelve a **2.5.0**, que
> corre limpio sobre PHP 8.5 (cero deprecations). La línea 3.x exige **PHP >= 8.5**
> y cambia la API (`Validator` interface, sin `V::create()` ni excepciones
> anidadas): subirla obligaría a elevar el piso del proyecto y reescribir el
> capítulo 12. Mientras el piso siga en 8.4.1, `^2.0` es lo correcto.

`composer.json` completo (incluye scripts para Termux y autoload optimizado):

```json
{
    "name": "szchmausser/slim4-homemade-framework",
    "type": "project",
    "description": "Esqueleto PHP server-rendered, offline y sin build para Termux/32-bit: Slim 4, Twig, HTMX, Alpine, SQLite y demos instalables.",
    "license": "MIT",
    "keywords": [
        "php",
        "slim",
        "slim4",
        "twig",
        "htmx",
        "alpinejs",
        "sqlite",
        "termux",
        "offline",
        "no-build",
        "scaffold",
        "server-rendered"
    ],
    "homepage": "https://github.com/szchmausser/slim4-homemade-framework",
    "authors": [
        {
            "name": "Vioscar Rivero"
        }
    ],
    "support": {
        "issues": "https://github.com/szchmausser/slim4-homemade-framework/issues"
    },
    "require": {
        "php": ">=8.4.1",
        "ext-mbstring": "*",
        "ext-pdo_sqlite": "*",
        "ext-sqlite3": "*",
        "illuminate/database": "^13.33",
        "monolog/monolog": "^3.12",
        "php-di/php-di": "^7.1",
        "respect/validation": "^2.0",
        "robmorgan/phinx": "^0.13",
        "slim/csrf": "^1.5",
        "slim/psr7": "^1.8",
        "slim/slim": "^4.15",
        "slim/twig-view": "^3.4",
        "symfony/translation": "^8.1",
        "twig/twig": "^3.30",
        "vlucas/phpdotenv": "^5.7"
    },
    "require-dev": {
        "filp/whoops": "^2.18",
        "phpunit/phpunit": "^13.3"
    },
    "autoload": {
        "psr-4": {
            "App\\": "app/",
            "Framework\\": "framework/",
            "Tests\\": "tests/"
        },
        "exclude-from-classmap": [
            "/framework/scaffolds/"
        ]
    },
    "scripts": {
        "serve": "@php scripts/serve.php",
        "migrate": "phinx migrate",
        "make:migration": "@php scripts/make-migration.php",
        "make:model": "@php scripts/make-model.php",
        "push": "bash scripts/push-termux.sh",
        "db:backup": "php scripts/db-backup.php",
        "test": "phpunit",
        "lint": "@php scripts/lint.php",
        "docs:sync": "@php scripts/docs-sync.php",
        "phpstan": "@php scripts/phpstan.php",
        "migrate:fresh": "@php scripts/migrate-fresh.php",
        "demo:tasks:install": "@php scripts/demo.php install tasks",
        "demo:tasks:remove": "@php scripts/demo.php remove tasks",
        "demo:install": "@php scripts/demo.php install tasks",
        "demo:remove": "@php scripts/demo.php remove tasks",
        "demo:contacts:install": "@php scripts/demo.php install contacts",
        "demo:contacts:remove": "@php scripts/demo.php remove contacts",
        "demo:notes:install": "@php scripts/demo.php install notes",
        "demo:notes:remove": "@php scripts/demo.php remove notes",
        "verify": [
            "@lint",
            "@phpstan",
            "@test",
            "@migrate:fresh"
        ],
        "install:termux": "composer install --prefer-dist --no-scripts",
        "check:termux": "@php -r \"echo PHP_INT_SIZE === 4 ? '32-bit PHP detectado' : '64-bit PHP', PHP_EOL;\"",
        "check:32bit": "@php -r \"exit(PHP_INT_SIZE === 4 ? 0 : 1);\""
    },
    "config": {
        "optimize-autoloader": true,
        "sort-packages": true
    }
}
```

```bash
composer dump-autoload -o
composer check:termux   # te dice si tu PHP es de 32 o 64 bits
```

En el teléfono, para instalar dependencias usa SIEMPRE el script low-mem (banderas que bajan el pico del solver), nunca un `update` pelado:

```bash
composer install:termux
# equivalente a: COMPOSER_MEMORY_LIMIT=1024M composer install --prefer-dist --no-scripts
# (SIN --no-dev a propósito: en el teléfono necesitas PHPUnit; Phinx ya vive
# en require para que `composer migrate` funcione incluso en un deploy
# --no-dev. --no-dev solo ahorra memoria en el SOLVER del update.)
```

## 5. Variables de entorno

`.env.example` (este SÍ se commitea — es la referencia documentada):

```
# Copia a .env y ajusta a tu máquina:
#   cp .env.example .env
# .env nunca se commitea (está en .gitignore).
APP_ENV=local
APP_DEBUG=false

# Opcional: si no se setea, la app usa database/database.sqlite relativo
# al proyecto. En Termux, si clonaste en otro path, descomenta y pon TU absoluto:
# DB_DATABASE=/data/data/com.termux/files/home/proyectos/mi-app/database/database.sqlite
#DB_DATABASE=

SESSION_NAME=mi_app_session
```

Genera tu `.env` local:

```bash
cp .env.example .env
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"  # si algún día necesitas firmar cookies
```

> **DB_DATABASE es opcional.** Si no está, la app usa `database/database.sqlite`
> relativo al proyecto y lo crea solo (cap. 6). El path absoluto del ejemplo es
> para el caso "cloné en otro lado". La causa N.º 1 de "la app no arranca y ni
> siquiera muestra el error bonito" era justamente un path inexistente: ahora
> verías un `RuntimeException` accionable en vez del stack crudo (cap. 21.3).
>
> **`APP_LOCALE` y `APP_FALLBACK_LOCALE` no están en `.env.example`.** El default
> (`es`, con fallback `en`) vive en código, así que un clon arranca en español
> sin configurar nada; si querés otro idioma, agregá la línea a mano en tu
> `.env` (que no se versiona) como se explica en el cap. 15.3.

`.gitignore` completo:

```
/vendor/
/database/*.sqlite
/database/*.sqlite-journal
/database/*.sqlite-wal
/database/*.sqlite-shm
/storage/logs/*.log
/storage/cache/
/storage/sessions/
/storage/backups/
/storage/demo-state/
/.phpunit.cache/
/tests/.phpunit.result.cache
.env
.atl/
/.impeccable/

# Runtime de agentes/GSD: DB, ejecuciones, revisiones y config local no se versionan.
/.gsd/
/.mcp.json
/.bg-shell/
/.claude/
```

Fíjate qué cubre y por qué: la base y sus sidecars de WAL (`-wal`/`-shm`, cap. 18.6 — sin ellos el backup va incompleto pero al repo no van nunca), las sesiones (datos reales de usuarios), el caché de Twig, y `.env` (secretos locales). `composer.lock` **sí** se commitea a propósito: con el lock, `install` no resuelve dependencias — en 32 bits es la diferencia entre 10 segundos y un OOM (cap. 18.1). `public/assets/` SÍ va a git (vendorizado: clonar ya trae el frontend).

`.gitattributes` completo (una línea que salva el SRI):

```
# Evita que Git convierta LF->CRLF en assets vendorizados.
# Si cambia un byte, el SRI del layout falla y la app queda sin JS sin error visible.
public/assets/* binary
*.min.js binary
*.min.css binary
```

Sin esto, un checkout en Windows reescribe los `.js` a CRLF, el hash `integrity` deja de matchear y el navegador **rechaza el script en silencio**: página sin HTMX/Alpine y cero errores en el log. Es el tipo de bug que te hace dudar de todo menos del culpable.

## 6. Contenedor DI

`config/container.php` completo. Dos cosas cambiaron respecto a la primera versión de esta guía: la base tiene **default relativo + autocreación** (ya no revienta con path inexistente) y el `failureHandler` del CSRF distingue HTMX de formularios normales:

```php
<?php

declare(strict_types=1);

use Framework\Http\Flash;
use Framework\Http\Middleware\LocaleMiddleware;
use Framework\Http\Middleware\RememberMeMiddleware;
use Framework\Http\Middleware\RequireAuthMiddleware;
use Framework\Http\Middleware\SecurityHeadersMiddleware;
use Framework\Http\Url;
use Framework\I18n\Trans;
use Framework\I18n\TranslationExtension;
use Framework\I18n\TranslatorFactory;
use Illuminate\Database\Capsule\Manager as Capsule;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Slim\Csrf\Guard;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Views\Twig;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\TwigFunction;
use Framework\Support\Env;

return [
    ResponseFactoryInterface::class => \DI\autowire(ResponseFactory::class),

    LoggerInterface::class => function () {
        $logger = new Logger('app');
        // RotatingFileHandler escribe app-YYYY-MM-DD.log y conserva
        // LOG_MAX_FILES (default 14). Un StreamHandler único crecía sin límite.
        $logger->pushHandler(new RotatingFileHandler(
            __DIR__ . '/../storage/logs/app.log',
            Env::int('LOG_MAX_FILES', 14),
            Env::bool('APP_DEBUG')
                ? Level::Debug
                : Level::Info,
            true,
            0600
        ));
        return $logger;
    },

    Capsule::class => function () {
        // Default relativo al proyecto; .env solo lo overridea. Sin esto un
        // clon fresco o un path absoluto de otro teléfono revienta en el
        // PRAGMA antes del error middleware (ver 20.3): QueryException cruda.
        $db = Env::get('DB_DATABASE') ?? __DIR__ . '/../database/database.sqlite';

        if ($db !== ':memory:') {
            $dir = dirname($db);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            if (!file_exists($db) && !touch($db)) {
                throw new \RuntimeException(
                    "No se pudo crear la base SQLite en '{$db}'. Ejecuta `pwd` en la raíz y corrige DB_DATABASE en .env (guía cap. 5/20.3)."
                );
            }
            if (file_exists($db) && !is_writable($db)) {
                throw new \RuntimeException(
                    "La base SQLite en '{$db}' no es escribible. Revisa permisos o corrige DB_DATABASE en .env (guía cap. 5/20.3)."
                );
            }
            @chmod($db, 0600);
        }

        $capsule = new Capsule();
        $capsule->addConnection([
            'driver'   => 'sqlite',
            'database' => $db,
            'prefix'   => '',
            // SQLite deja las FK apagadas por conexión. Sin este flag el
            // ON DELETE CASCADE de remember_tokens nunca corre y el esquema
            // miente: las migraciones declaran la FK pero la base la ignora.
            'foreign_key_constraints' => true,
            // Si otra conexion tiene el lock, esperar hasta 5 s en vez de
            // depender del default del SAPI. PDO_SQLITE ya espera 60 s, pero
            // un valor explicito hace el fallo predecible.
            'busy_timeout' => 5000,
        ]);
        $capsule->setAsGlobal();
        $capsule->bootEloquent();

        // Mejora la concurrencia lectura/escritura de SQLite
        $capsule->getConnection()->statement('PRAGMA journal_mode=WAL;');

        return $capsule;
    },

    // Traductor de la app (S2). La interfaz de contratos y no la clase
    // concreta: es lo que consumen la extensión de Twig y cualquier código
    // propio, y el día que cambie la implementación no hay firmas que tocar.
    // El default de la resolución por request sale de APP_LOCALE (S6), así
    // que un clon sin .env arranca en español; el locale activo lo cambia
    // `LocaleMiddleware` en cada petición sobre este mismo objeto.
    //
    // Se registra en `Trans` acá, en el único lugar donde se construye el
    // traductor: es el mismo objeto que usa Twig, así que un controlador que
    // hace `Trans::t(...)` y una plantilla que hace `t(...)` no pueden quedar en
    // idiomas distintos. Sin este registro `Trans` arma su propio traductor con
    // los mismos defaults, pero sería una segunda copia.
    TranslatorInterface::class => static function (): TranslatorInterface {
        $translator = TranslatorFactory::create();
        Trans::register($translator);

        return $translator;
    },

    // El contrato de traducción sólo promete `getLocale()`; cambiar el idioma en
    // caliente lo declara `LocaleAwareInterface`, que implementa el `Translator`
    // concreto. El middleware de locale pide esa capacidad y recibe ESTE mismo
    // objeto (no una copia): el que ya consumen Twig y `Trans`.
    LocaleAwareInterface::class => static function (ContainerInterface $c): LocaleAwareInterface {
        $translator = $c->get(TranslatorInterface::class);

        if (!$translator instanceof LocaleAwareInterface) {
            throw new \RuntimeException(
                'El traductor de la app tiene que implementar LocaleAwareInterface para resolver el locale por request.'
            );
        }

        return $translator;
    },

    Twig::class => function (ContainerInterface $c) {
        $twig = Twig::create(__DIR__ . '/../resources/views', [
            // Con 'cache' => false, Twig re-parsea cada .twig en cada request:
            // en un ARM de 32 bits eso se nota. El caché va a disco;
            // bootstrap/app.php ya crea el directorio y /storage/cache/ ya está
            // en .gitignore.
            'cache'       => __DIR__ . '/../storage/cache/twig',
            'auto_reload' => true, // en dev recompila al cambiar una plantilla
        ]);

        // `url('/tasks')` global para las plantillas (S13): es la ÚNICA vía
        // por la que una URL llega al HTML, así que no puede quedar una
        // raíz-absoluta olvidada en un href. Con APP_BASE_PATH vacío devuelve
        // la misma cadena que estaba escrita a mano y nada cambia.
        $twig->getEnvironment()->addFunction(new TwigFunction('url', [Url::class, 'path']));

        // `t('clave')` y `|trans` en TODAS las plantillas, layouts y scaffolds
        // incluidos: la extensión se registra una vez acá, no vista por vista.
        $translator = $c->get(TranslatorInterface::class);
        $twig->getEnvironment()->addExtension(new TranslationExtension($translator));

        // `lang="..."` del <html>: valor de arranque (APP_LOCALE). El locale
        // real de cada petición lo fija LocaleMiddleware, que reemplaza este
        // global antes de que se renderice cualquier vista.
        $twig->getEnvironment()->addGlobal('app_locale', $translator->getLocale());

        // Idiomas con catálogo y el nombre de cada uno en su propio idioma.
        // Son propiedades de los archivos de `lang/`, no de la petición, así
        // que se calculan una vez al construir Twig; el selector del footer los
        // usa tal cual. `locale.name` de cada catálogo da el nombre nativo.
        $twig->getEnvironment()->addGlobal('locale_names', TranslatorFactory::localeNames());

        // `current_path` (la página actual, sin prefijo de despliegue) es por
        // request: la fija LocaleMiddleware con el <form> del selector. El
        // valor de arranque existe para que Twig lo considere un global
        // existente: después del primer render uno nuevo lanzaría
        // `LogicException` («…the extensions have already been initialized»),
        // mientras que actualizar uno que ya está es la operación soportada.
        $twig->getEnvironment()->addGlobal('current_path', '/');

        // Catálogo de módulos: todos los scaffolds que declaran metadatos en
        // config/navigation/, estén instalados o no. La portada los lista con
        // su estado; el sidebar solo muestra los instalados.
        $demoModules = [];

        foreach (glob(__DIR__ . '/../framework/scaffolds/*', GLOB_ONLYDIR) ?: [] as $scaffold) {
            $demo = basename($scaffold);
            $metaFile = $scaffold . '/config/navigation/' . $demo . '.php';

            if (!is_file($metaFile)) {
                continue;
            }

            $meta = require $metaFile;

            if (!is_array($meta) || !isset($meta['label'], $meta['href'], $meta['key'])) {
                continue;
            }

            // Los defaults van a la derecha: si el archivo define la clave, gana
            // la suya.
            $demoModules[] = $meta + [
                'demo'      => $demo,
                'icon'      => 'list',
                'position'  => 100,
                'summary'   => '',
                'installed' => is_file(__DIR__ . '/../routes/' . $demo . '.php'),
            ];
        }

        usort(
            $demoModules,
            // `key` y no `label`: la etiqueta es una clave de catálogo y ordarla
            // por texto dependía del idioma del archivo.
            static fn (array $a, array $b): int => [$a['position'], $a['key']] <=> [$b['position'], $b['key']]
        );

        $twig->getEnvironment()->addGlobal('demo_modules', $demoModules);

        // El menú se arma por convención: Inicio siempre está, y cada módulo
        // aporta su entrada en config/navigation/<modulo>.php. El archivo lo
        // instala y lo quita el demo, así que su presencia es el interruptor y
        // el sidebar no tiene que saber de ningún demo en particular.
        //
        // `label` es una CLAVE y no texto: este array se arma una vez por
        // proceso (el Twig es singleton) y el locale es por request, así que el
        // texto se resuelve en la plantilla. Resolverlo acá dejaría el menú del
        // primer visitante pegado para todos los demás.
        $navigation = [
            ['label' => 'nav.home', 'href' => '/', 'icon' => 'home', 'key' => 'home', 'position' => 0],
        ];

        foreach (glob(__DIR__ . '/navigation/*.php') ?: [] as $navigationFile) {
            $item = require $navigationFile;

            if (!is_array($item) || !isset($item['label'], $item['href'], $item['key'])) {
                continue;
            }

            $navigation[] = $item + ['icon' => 'list', 'position' => 100];
        }

        usort(
            $navigation,
            // Igual que en `demo_modules`: la clave es estable, la etiqueta es
            // catálogo y cambia con el idioma.
            static fn (array $a, array $b): int => [$a['position'], $a['key']] <=> [$b['position'], $b['key']]
        );

        $twig->getEnvironment()->addGlobal('navigation_items', $navigation);

        // Datos de ejecución para el pie del shell. No son configuración de
        // producto: describen dónde está corriendo la app ahora mismo.
        $twig->getEnvironment()->addGlobal('php_version', PHP_VERSION);
        $twig->getEnvironment()->addGlobal('app_env', Env::get('APP_ENV', 'local'));

        return $twig;
    },

    Guard::class => function (ContainerInterface $c) {
        $responseFactory = $c->get(ResponseFactoryInterface::class);

        // Tres trampas aquí. Las tres producen el mismo síntoma — un 500
        // desde adentro del middleware, es decir el error que estamos
        // tratando de evitar.
        //
        // 1. `Slim\Csrf\Exception\RequestTokenException` NO EXISTE. El paquete
        //    solo tiene Guard.php y nunca lanza: llama a
        //    handleFailure($request, $handler).
        // 2. Ese handler recibe DOS argumentos: el ServerRequestInterface y un
        //    RequestHandlerInterface. No una Response, y no una excepción.
        //    Firma de más = ArgumentCountError.
        // 3. El constructor es (ResponseFactoryInterface, string $prefix,
        //    &$storage, ?callable $failureHandler, ...). Si el closure va en la
        //    posición 3, cae en $storage, queda descartado en silencio y
        //    $failureHandler queda null. Por eso el prefix va explícito y el
        //    handler va NOMBRADO.
        return new Guard(
            $responseFactory,
            'csrf',
            // Por defecto este parámetro es false: el token se valida una vez
            // y se BORRA. Eso está bien para un form que se repinta entero,
            // pero aquí no es lo que pasa: el submit exitoso devuelve
            // `_panel.twig`, que no incluye los hidden del CSRF, y el form
            // queda con el token ya consumido. Resultado: el primer alta anda
            // (200) y el segundo tira 303 con la página vieja — la tarea se
            // pierde sin ningún error visible.
            //
            // Con true el token vive toda la sesión. El trade-off es real: la
            // protección CSRF sigue siendo la misma (el atacante no puede
            // leerlo), pero pierdes la protección contra replay de un token
            // único. Si prefieres el token de un solo uso, la alternativa es
            // devolver los hidden frescos en cada partial.
            persistentTokenMode: true,
            failureHandler: function (
                ServerRequestInterface $request,
                RequestHandlerInterface $handler
            ) use ($responseFactory): ResponseInterface {
                // Sin handler, slim/php-csrf responde 400 "Failed CSRF check!"
                // en text/plain. Este handler lo convierte en algo que la app
                // sabe manejar: redirect para formularios normales, y 400 +
                // HX-Trigger para HTMX (un redirect ahí rompería el swap).
                $response = $responseFactory->createResponse();

                if ($request->getHeaderLine('HX-Request') !== '') {
                    return $response
                        ->withStatus(400)
                        ->withHeader('HX-Trigger', json_encode([
                            'csrf' => Trans::t('auth.csrf_reload'),
                        ]));
                }

                // Sin htmx no hay toast que escuchar, así que el aviso tiene
                // que viajar en el flash y aparecer donde el usuario cae: el
                // login, que es la vista que renderiza `flash_error`. El texto
                // sale del catálogo: el Guard corre adentro de
                // `LocaleMiddleware`, así que el locale de la petición ya está
                // fijado.
                Flash::set('error', Trans::t('auth.csrf_login'));

                // Prefijado como todo redirect: un 303 a '/login' desde /app
                // deja al usuario en la raíz del dominio, que no es esta app.
                return $response->withStatus(303)->withHeader('Location', Url::path('/login'));
            },
        );
    },

    SecurityHeadersMiddleware::class => \DI\autowire(SecurityHeadersMiddleware::class),

    RememberMeMiddleware::class => \DI\autowire(RememberMeMiddleware::class),
    LocaleMiddleware::class => \DI\autowire(LocaleMiddleware::class),
    RequireAuthMiddleware::class => \DI\autowire(RequireAuthMiddleware::class),
];
```

## 7. Bootstrap de la app y pipeline de middlewares

`bootstrap/app.php` completo. Cambios respecto a la primera versión: `safeLoad()` (no revienta sin `.env` — clave en un clon fresco), autocreación de `storage/` + `database/` antes del container, y registro de rutas **por convención**: `web.php` primero y después el resto de `routes/*.php` por orden alfabético, así agregar una entidad no obliga a editar este archivo —que es justamente el que está copiado aquí:

```php
<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Framework\Auth\UserProvider;
use Framework\Http\Url;
use DI\ContainerBuilder;
use Dotenv\Dotenv;
use Illuminate\Database\Capsule\Manager as Capsule;
use Slim\Factory\AppFactory;

Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();

/** @var array{model: class-string<\Illuminate\Database\Eloquent\Model>} $auth */
$auth = require __DIR__ . '/../config/auth.php';
UserProvider::configure($auth['model']);

// Un clon fresco no trae storage/ ni .env: sin estos dirs Monolog y Twig
// fallan en silencio o con paths inexistentes. Se crean aquí, antes del
// container, para que el primer boot ya sea usable.
foreach (['storage/logs', 'storage/cache/twig', 'storage/sessions', 'database'] as $dir) {
    $path = __DIR__ . '/../' . $dir;
    if (!is_dir($path)) {
        mkdir($path, 0777, true);
    }
}

$containerBuilder = new ContainerBuilder();
$containerBuilder->addDefinitions(__DIR__ . '/../config/container.php');
$container = $containerBuilder->build();

// Forzamos la construcción del Capsule ahora: php-di es "lazy" y si nadie
// lo pide explícitamente por DI, Eloquent nunca queda conectado.
$container->get(Capsule::class);

AppFactory::setContainer($container);
$app = AppFactory::create();

// S13: el prefijo de ruta es parte de la RUTA registrada, no un detalle de las
// plantillas. Con APP_BASE_PATH=/app, una request a /app/login matchea la ruta
// /login (y /login, sin el prefijo, deja de existir). Sin prefijo es '' y el
// router se comporta exactamente como antes.
$app->setBasePath(Url::base());

(require __DIR__ . '/../config/middleware.php')($app);

// Las rutas se registran por convención: web.php primero (es el arranque del
// framework) y después el resto por orden alfabético. Agregar una entidad es
// dejar su archivo en routes/, sin editar este archivo: este archivo está
// copiado en docs/, y editarlo obligaba a correr docs:sync cada vez.
$routeFiles = glob(__DIR__ . '/../routes/*.php') ?: [];
sort($routeFiles);

$web = __DIR__ . '/../routes/web.php';
if (is_file($web)) {
    (require $web)($app);
    $routeFiles = array_values(array_filter($routeFiles, static fn (string $f): bool => $f !== $web));
}

foreach ($routeFiles as $routeFile) {
    (require $routeFile)($app);
}

return $app;
```

`config/middleware.php` completo — respeta el pipeline LIFO, con un agregado necesario: **Body Parsing Middleware**, que Slim tampoco trae activado por defecto y que necesitas para leer `$_POST`/JSON antes de que el Guard de CSRF pueda validar el token del formulario:

```php
<?php

declare(strict_types=1);

use Framework\Http\Middleware\LocaleMiddleware;
use Framework\Http\Middleware\RememberMeMiddleware;
use Framework\Http\Middleware\SecurityHeadersMiddleware;
use Framework\Http\Middleware\SessionMiddleware;
use Framework\I18n\Trans;
use Psr\Log\LoggerInterface;
use Slim\App;
use Slim\Csrf\Guard;
use Slim\Exception\HttpException;
use Slim\Views\Twig;
use Slim\Views\TwigMiddleware;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Framework\Support\Env;

return function (App $app) {
    $container = $app->getContainer();
    $debug = Env::bool('APP_DEBUG');
    $isLocal = Env::get('APP_ENV', 'local') === 'local';

    // Valida el token CSRF
    $app->add(Guard::class);

    // Parsea form-urlencoded/JSON antes de que Guard lo necesite
    $app->addBodyParsingMiddleware();

    // Inyecta helpers de ruta a Twig
    $app->add(TwigMiddleware::create($app, $container->get(Twig::class)));

    // Resuelve la ruta solicitada
    $app->addRoutingMiddleware();

    // Entre sesión y routing: resume remember-me con la sesión ya abierta.
    // En orden de ejecución corre justo después de SessionMiddleware.
    $app->add(RememberMeMiddleware::class);

    // Locale por request. Necesita la sesión ya abierta (ahí se recuerda la
    // elección del visitante) y tiene que fijar el idioma antes de que se
    // renderice cualquier vista. add() es LIFO: se registra ANTES de
    // SessionMiddleware para ejecutarse DESPUÉS de ella. Orden real de
    // ejecución, de afuera hacia adentro: SecurityHeaders → error → Session →
    // Locale → RememberMe → routing → Twig → BodyParsing → Guard → ruta.
    $app->add(LocaleMiddleware::class);

    // Arranca la sesión nativa para toda la app
    $app->add(SessionMiddleware::class);

    // Captura errores de todas las capas de abajo
    $errorMiddleware = $app->addErrorMiddleware($debug, true, true);

    // Los headers tienen que ENVOLVER al error middleware,
    // porque es él quien genera las respuestas 404 y 500 — y esas también
    // necesitan los headers. Como add() es LIFO, lo que se agrega ÚLTIMO es lo
    // más externo: por eso esta línea va aquí abajo y no arriba del todo.
    $app->add(SecurityHeadersMiddleware::class);

    // Whoops solo en desarrollo. En producción el mensaje va al log y la
    // respuesta es genérica: sin registro, un error es indistinguible de que
    // la app simplemente no funcionara.
    $whoops = null;
    if ($debug && $isLocal && class_exists(\Whoops\Run::class)) {
        $whoops = new \Whoops\Run();

        // Dos líneas que NO son opcionales, y que sin tests en web no vas a
        // ver nunca: `new Whoops\Run()` arranca con allowQuit=true y
        // sendHttpCode=500. Con los defaults, quien maneja la excepción es
        // Whoops y no el error handler: manda el código 500 para TODA la
        // excepción (incluido un 404) y sale del proceso con exit(1)
        // justo ahí — SecurityHeadersMiddleware queda sin ejecutar, así que
        // la página de error se sirve SIN X-Content-Type-Options. Los tests
        // pasan igual porque PrettyPageHandler no renderiza en SAPI cli.
        $whoops->allowQuit(false);
        $whoops->sendHttpCode(false);

        $whoops->pushHandler(new \Whoops\Handler\PrettyPageHandler());
    }

    $errorMiddleware->setDefaultErrorHandler(
        function ($request, Throwable $exception) use ($app, $container, $whoops) {
            // El status sale de la excepción, no está hardcodeado. Un 404 tiene
            // que seguir siendo 404: si devuelves 500, los navegadores, los
            // proxies y los buscadores lo interpretan como "el servidor se cayó".
            $status = $exception instanceof HttpException ? $exception->getCode() : 500;
            if ($status < 400 || $status > 599) {
                $status = 500; // un PDOException puede traer un errno cualquiera
            }

            $logger = $container->get(LoggerInterface::class);
            $context = ['exception' => $exception, 'uri' => (string) $request->getUri()];

            // 5xx es un error tuyo: se registra como error. 4xx es el cliente
            // pidiendo algo que no existe — un 404 no merece una línea de error
            // en el log, o cualquier url que alguien pruebe te lo inunda.
            $status >= 500
                ? $logger->error($exception->getMessage(), $context)
                : $logger->info($exception->getMessage(), $context);

            if ($whoops !== null && $status >= 500) {
                ob_start();
                $whoops->handleException($exception);
                $body = ob_get_clean();
            } else {
                $body = null;
                try {
                    $twig = $container->get(Twig::class);

                    // El locale del error. Este handler corre FUERA de
                    // `LocaleMiddleware` (el error middleware se agrega después
                    // y envuelve a la sesión y al locale) y la respuesta que
                    // arma es nueva, así que no hereda ni el idioma ni el
                    // `Vary` que el middleware puso en la suya. Se resuelve acá
                    // con la MISMA función —misma precedencia— y el `Vary` se
                    // agrega a mano abajo. Si la excepción fue tan temprana que
                    // no hay sesión ni cabecera usable, el resolutor cae en
                    // `APP_LOCALE`: la página de error sale en el idioma por
                    // defecto, nunca en el que dejó la petición anterior.
                    $twig->getEnvironment()->addGlobal(
                        'app_locale',
                        LocaleMiddleware::apply($request, $container->get(LocaleAwareInterface::class))
                    );

                    // El mensaje sale del catálogo y del CÓDIGO de estado, no
                    // del texto de la excepción: el del vendor viene en inglés
                    // ("Not found.") y puede arrastrar detalles internos. El
                    // código queda a la vista para que soporte lo pueda pedir.
                    // Un código sin texto propio cae al genérico, como antes.
                    $message = Trans::t(match ($status) {
                        404 => 'error.not_found',
                        403 => 'error.forbidden',
                        405 => 'error.method_not_allowed',
                        400, 419 => 'error.bad_request',
                        default => 'error.server',
                    });

                    $template = $request->hasHeader('HX-Request')
                        ? 'pages/errors/_htmx.twig'
                        : 'pages/errors/error.twig';

                    $rendered = $twig->render(
                        $app->getResponseFactory()->createResponse($status),
                        $template,
                        [
                            'code'    => $status,
                            'message' => $message,
                        ]
                    );

                    // Render() escribe en el stream SIN rebobinar, así que con
                    // el cursor al final getContents() devuelve SIEMPRE ''.
                    // Con APP_DEBUG=false (producción) eso significa un 404 o
                    // un 500 con body vacío y sin ningún error que te avise.
                    $stream = $rendered->getBody();
                    $stream->rewind();
                    $body = $stream->getContents();
                } catch (Throwable $renderFailure) {
                    // Si la plantilla de error también falla, no conviene lanzar otra
                    // excepción desde aquí: se entra en un bucle. Degradamos a texto.
                    $logger->critical('No se pudo renderizar la vista de error', [
                        'exception' => $renderFailure,
                    ]);
                    $body = 'Error ' . $status . '.';
                }
            }

            $response = $app->getResponseFactory()->createResponse($status);
            $response->getBody()->write($body);

            // Ver el comentario del locale, arriba: esta respuesta no pasó por
            // `LocaleMiddleware`, así que sin el `Vary` explícito un caché
            // guarda el 404 en un idioma y lo sirve a todos.
            return $response->withHeader('Vary', 'Accept-Language');
        }
    );
};
```

### 7.1 La vista de error (404, 500 y compañía)

El error handler de arriba renderiza `pages/errors/error.twig`, que recibe `code` y `message`. El mensaje llega ya traducido (sale del código de estado y del catálogo, nunca del texto de la excepción, que viene en inglés del vendor) y el `lang` del documento es el locale resuelto de la petición, así que un 404 con `?lang=en` sale en inglés (cap. 15.3.2):

`resources/views/pages/errors/error.twig`:

```twig
<!DOCTYPE html>
<html lang="{{ app_locale }}" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ t('error.title', {'%code%': code, '%app%': t('app.name')}) }}</title>

    {# Sin favicon el navegador pide /favicon.ico y esta página autónoma
       costaría un 404 extra. Son ~55 bytes. #}
    <link rel="icon" type="image/svg+xml" href="{{ url('/favicon.svg') }}">

    {# Mismo pre-pintado de tema que los otros dos layouts, y la ÚNICA línea
       de JS de esta página. Sin el script, corregir `data-theme` después del
       paint mostraría el flash que los otros layouts evitan. #}
    <script>try{document.documentElement.dataset.theme=localStorage.getItem('theme')||(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light')}catch(e){document.documentElement.dataset.theme='light'}</script>

    {# Página autónoma a propósito: NO extiende layouts/app.twig. Un error no
       necesita sidebar, toasts ni los scripts de Alpine/htmx, y ese peso se
       paga caro en 32 bits (cap. 17). Sólo el bundle de daisyUI que la app ya
       vendoriza: un <link> cuesta ~60 bytes, y sin él todas las clases de
       abajo quedan inertes, que es exactamente el defecto que esto arregla.
       Sin el build de Tailwind no hay JIT: aquí NO se usan utilidades
       (`flex`, `p-6`, `text-6xl`), sólo nombres que el bundle define, y el
       resto va como reglas en el <style> de abajo. #}
    <link rel="stylesheet" href="{{ url('/assets/daisyui-5.7.46.css') }}">

    <style>
        /* Lo que en el resto de la app aporta el JIT de Tailwind y esta página
           no carga: el preflight que saca el margen del body, el alto de
           viewport y el centrado del texto. El fondo y la tinta del body ya
           vienen de tokens en el `class` (bg-base-200/text-base-content, que
           el bundle sí define) y siguen a `data-theme`: aquí no hay un color
           fijo que se quede en claro cuando el tema es oscuro. */
        body { margin: 0; }
        .error-main { min-height: 100dvh; }
        /* El `hero-content` de daisyUI es una fila: aquí la marca va ARRIBA de
           la tarjeta, así que se apila. */
        .error-main .hero-content { flex-direction: column; }
        .error-body { align-items: center; text-align: center; }

        /* El título es el único `h1` de la página y usaba `card-title` (18 px,
           600): se leía como encabezado de tarjeta, no como el título de la
           pantalla. Esto es `text-2xl font-bold` escrito como CSS, porque aquí
           no hay JIT que compile la utilidad. */
        .error-title { font-size: 1.5rem; line-height: 2rem; font-weight: 700; }

        /* Misma marca que layouts/auth.twig (components/ui/logo.twig + "Mi App")
           y linkeada a `/`, para que el error también sea el producto y no un
           cartel suelto. Las utilidades del partial (h-8, rounded-lg,
           bg-primary) no existen sin JIT, así que la caja se dibuja aquí con
           los mismos tokens; el `size` del include deja sólo esta clase. */
        .error-brand { display: inline-flex; align-items: center; gap: .5rem; font-size: 1.125rem; font-weight: 700; }
        .error-logo { display: inline-flex; align-items: center; justify-content: center; height: 2rem; width: 2rem; border-radius: .5rem;
                      background-color: var(--color-primary); color: var(--color-primary-content); }
        .error-logo svg { height: 1.25rem; width: 1.25rem; }
    </style>
</head>
<body class="bg-base-200 text-base-content">
    {# El mensaje llega YA traducido desde config/middleware.php y sale del
       código de estado, no del texto de la excepción: el del vendor viene en
       inglés y puede arrastrar detalles internos. El código queda a la vista
       para que soporte lo pueda pedir. El `lang` del documento es el locale
       resuelto por la petición, no un `es` fijo: esta página es lo último que ve
       un visitante en inglés si algo se rompe. #}
    <main class="hero error-main">
        <div class="hero-content">
            <a href="{{ url('/') }}" class="error-brand" aria-label="{{ t('layout.brand_home', {'%app%': t('app.name')}) }}">
                {% include 'components/ui/logo.twig' with { size: 'error-logo' } %}
                <span>{{ t('app.name') }}</span>
            </a>
            <div class="card card-border bg-base-100">
                <div class="card-body error-body">
                    <span class="badge badge-neutral">{{ t('error.badge', {'%code%': code}) }}</span>
                    <h1 class="error-title">{{ message }}</h1>
                    {% include 'components/ui/button.twig' with {
                        label: t('error.back_home'),
                        href: url('/'),
                        extra_class: 'btn-block'
                    } only %}
                </div>
            </div>
        </div>
    </main>
</body>
</html>
```

**Deliberadamente NO extiende `layouts/app.twig` — y sí carga el bundle de daisyUI.** La página es autónoma: no usa el layout, ni la sesión, ni Alpine/HTMX, pero linkea `daisyui-5.7.46.css` porque sus clases (`hero`, `card`, `badge`, `btn`) salen de ahí, y sin ese `<link>` el error se vería como texto plano. Si el layout es justamente lo que se rompió, una página que dependa de él vuelve a fallar — y como el error handler se ejecuta dentro del error handler, entras en un loop hasta que se te queda la memoria: por eso el único asset que carga son los ~60 bytes de un `<link>`, no los `.js` del shell. El handler la envuelve en `try/catch` y degrada a texto plano si algo se rompe igual.

Los 404 y 405 salen gratis de este mismo handler: Slim lanza `HttpNotFoundException` y `HttpMethodNotAllowedException`, el `ErrorMiddleware` las captura y nos llegan con su código correcto. No hace falta una ruta catch-all.

### 7.2 Headers de seguridad

`framework/Http/Middleware/SecurityHeadersMiddleware.php`:

```php
<?php

declare(strict_types=1);

namespace Framework\Http\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Framework\Support\Env;

/**
 * Cabeceras de seguridad que este stack puede sostener.
 *
 * Es el middleware más externo del pipeline: envuelve al error middleware para que
 * las páginas 404 y 500 también salgan con las cabeceras. Se registra al final en
 * `config/middleware.php` porque `add()` es LIFO y lo último agregado es lo primero
 * en ejecutarse.
 *
 * No incluye Content-Security-Policy: el shell usa JS inline y Alpine/Tailwind en el
 * navegador, y una CSP estricta los rompería.
 */
class SecurityHeadersMiddleware implements MiddlewareInterface
{
    /**
     * Agrega las cabeceras a la respuesta que devuelve el resto del pipeline y, con
     * SESSION_SECURE, HSTS.
     */
    public function process(Request $request, Handler $handler): Response
    {
        $response = $handler->handle($request);

        $response = $response
            // El navegador deja de adivinar el tipo: sin esto, un archivo servido
            // como octet-stream que en realidad es HTML se ejecuta. Es la cabecera
            // más barata de todo el set.
            ->withHeader('X-Content-Type-Options', 'nosniff')

            // Nadie puede embeber la app en un iframe y hacerte hacer clic sin
            // querer (clickjacking). La alternativa moderna sería
            // `frame-ancestors 'none'`, pero eso exige adoptar una CSP entera.
            ->withHeader('X-Frame-Options', 'DENY')

            // Los assets son locales con SRI, pero la app puede enlazar a sitios
            // externos. Sin esto, cada salida manda la URL completa —con paths y
            // query string— en el header Referer.
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')

            // La app no usa cámara, micrófono ni geolocalización: negarlos por
            // defecto evita que una dependencia o un iframe los pidan.
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // HSTS solo cuando la app se sirve por HTTPS. Se gatea con el mismo flag
        // que las cookies `Secure`: activarlo en desarrollo local deja al navegador
        // recordando un HTTPS que el servidor no habla.
        if (Env::bool('SESSION_SECURE')) {
            $response = $response->withHeader(
                'Strict-Transport-Security',
                'max-age=31536000'
            );
        }

        return $response;
    }
}
```

Registralo en `config/container.php` (`SecurityHeadersMiddleware::class => \DI\autowire(...)`) y agrégalo al pipeline **después** del error middleware, como en el capítulo 7.

El orden importa: `addErrorMiddleware` es el que *genera* las respuestas 404/500, así que los headers tienen que agregarse **por fuera** de él o las páginas de error salen limpias.

### 7.3 Middlewares de auth: dónde van y por qué ahí

Dos middlewares más, con posiciones distintas por motivos distintos. En `config/container.php` (fragmento: las dos líneas que importan):

```php excerpt
RememberMeMiddleware::class => \DI\autowire(RememberMeMiddleware::class),
RequireAuthMiddleware::class => \DI\autowire(RequireAuthMiddleware::class),
```

`framework/Http/Middleware/RememberMeMiddleware.php` (global: resume la sesión desde la cookie remember):

```php
<?php

declare(strict_types=1);

namespace Framework\Http\Middleware;

use Framework\Auth\RememberMe;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;

/**
 * Resuelve la sesión desde la cookie remember-me cuando la petición no trae
 * usuario.
 *
 * Corre justo después de SessionMiddleware —la sesión tiene que estar abierta para
 * que `Auth::login()` escriba en ella— y antes de las rutas protegidas. La rotación
 * produce un `Set-Cookie` nuevo, y solo sirve si viaja en esta misma respuesta:
 * aplicado en otro lado, el token nuevo nunca llegaría al navegador.
 */
final class RememberMeMiddleware implements MiddlewareInterface
{
    /**
     * Intenta el resume antes de delegar y adjunta el `Set-Cookie` al final.
     *
     * El header se calcula antes de que exista la respuesta, así que se suma a la
     * que devuelve el handler.
     */
    public function process(Request $request, Handler $handler): Response
    {
        $outgoing = empty($_SESSION['user_id'])
            ? RememberMe::resumeFromCookie()
            : null;

        $response = $handler->handle($request);

        return $outgoing === null
            ? $response
            : $response->withAddedHeader('Set-Cookie', $outgoing);
    }
}
```

En `config/middleware.php`, entre routing y sesión (en ejecución corre justo después de `SessionMiddleware`, con la sesión ya abierta y antes de resolver la ruta):

```php excerpt
    // 3ro: resuelve la ruta solicitada
    $app->addRoutingMiddleware();

    // Entre sesión y routing: resume remember-me con la sesión ya abierta.
    // En orden de ejecución corre justo después de SessionMiddleware.
    $app->add(RememberMeMiddleware::class);

    // 2do: arranca la sesión nativa para toda la app
    $app->add(SessionMiddleware::class);
```

`framework/Http/Middleware/RequireAuthMiddleware.php` (NO global: se agrega por grupo, solo a `/tasks`):

```php
<?php

declare(strict_types=1);

namespace Framework\Http\Middleware;

use Framework\Auth\Auth;
use Framework\Http\Flash;
use Framework\Http\Url;
use Framework\I18n\Trans;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;

/**
 * Puerta de las rutas protegidas: sin usuario en la sesión no se llega al
 * controlador.
 *
 * Se agrega por grupo de rutas (`->add(RequireAuthMiddleware::class)`) y no al
 * pipeline global, porque el login y la portada tienen que ser públicos. En htmx
 * una redirección no produce una navegación: el XHR la sigue y el HTML del login
 * terminaría cambiado dentro de la región, así que ahí responde 200 con
 * `HX-Redirect` para que el navegador abra la página completa.
 */
final class RequireAuthMiddleware implements MiddlewareInterface
{
    /**
     * Recibe la fábrica de respuestas porque al cortar el pipeline no hay respuesta
     * previa que modificar.
     */
    public function __construct(private ResponseFactoryInterface $responseFactory) {}

    /**
     * Deja pasar si hay sesión; si no, manda al login con el aviso que explica por
     * qué.
     *
     * El flash se escribe antes del 303 y lo consume la pantalla de acceso en el GET
     * siguiente. Sale del catálogo con `Trans::t()`: el middleware corre dentro de
     * `LocaleMiddleware`, así que el idioma de la petición ya está resuelto y el
     * aviso no puede quedar en el idioma del proceso. La rama htmx usa
     * `HX-Redirect` y no `Location` porque el XHR sigue el redirect y el login se
     * cambiaría dentro de la región.
     */
    public function process(Request $request, Handler $handler): Response
    {
        if (Auth::check()) {
            return $handler->handle($request);
        }

        if ($request->getHeaderLine('HX-Request') !== '') {
            return $this->responseFactory->createResponse(200)
                ->withHeader('HX-Redirect', Url::path('/login'));
        }

        Flash::set('error', Trans::t('auth.login_required'));

        return $this->responseFactory->createResponse(303)
            ->withHeader('Location', Url::path('/login'));
    }
}
```

El 200 + `HX-Redirect` es deliberado (no 401): htmx procesa ese header en respuestas completadas sin meterse en el camino de error. El 401 es para APIs; aquí queremos navegación.

## 8. Sesiones nativas (middleware propio)

Slim no trae middleware de sesión — lo escribimos nosotros:

`framework/Http/Middleware/SessionMiddleware.php`:

```php
<?php

declare(strict_types=1);

namespace Framework\Http\Middleware;

use Framework\Support\Env;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;

/**
 * Abre la sesión nativa de PHP y aplica sus políticas de vencimiento.
 *
 * Corre antes que cualquier middleware que lea `$_SESSION` —la sesión de auth, el
 * remember-me y el almacén del Guard del CSRF— y una sola vez por petición: si la
 * sesión ya está activa no hace nada. Configura nombre, cookie y ruta de
 * almacenamiento desde el entorno, y vence las sesiones autenticadas por
 * inactividad o por antigüedad absoluta.
 */
class SessionMiddleware implements MiddlewareInterface
{
    public const DEFAULT_IDLE_TIMEOUT = 7200;      // 2 horas

    public const DEFAULT_ABSOLUTE_TIMEOUT = 43200; // 12 horas

    /**
     * Parámetros de la cookie de sesión.
     *
     * @return array{lifetime: int, path: string, httponly: bool, samesite: string, secure: bool}
     */
    public static function cookieParams(): array
    {
        return [
            'lifetime' => 0,     // 0 = cookie de sesión, expira al cerrar el navegador
            'path'     => '/',
            'httponly' => true,  // inaccesible desde document.cookie
            'samesite' => 'Lax', // capa extra; el token CSRF sigue siendo la defensa real
            'secure'   => Env::bool('SESSION_SECURE'),
        ];
    }

    /**
     * Nombre de sesión saneado: PHP solo acepta letras, números, guion y guion
     * bajo.
     *
     * Un valor con espacios o `;` puede romper la cookie o inyectar atributos, y
     * uno vacío deja la sesión sin nombre; por eso hay un fallback fijo.
     */
    public static function sessionName(): string
    {
        $name = preg_replace('/[^A-Za-z0-9_-]/', '', (string) Env::get('SESSION_NAME', 'mi_app_session'));

        return is_string($name) && $name !== '' ? $name : 'mi_app_session';
    }

    /**
     * Directorio de los archivos de sesión.
     *
     * `SESSION_SAVE_PATH` gana si está definido; si no, `storage/sessions` en la
     * raíz del proyecto, que el bootstrap crea en cada clon.
     */
    public static function savePath(): string
    {
        $configured = (string) Env::get('SESSION_SAVE_PATH', '');

        return $configured !== ''
            ? $configured
            : dirname(__DIR__, 3) . '/storage/sessions';
    }

    /**
     * Segundos de inactividad tolerados; `0` desactiva el vencimiento por
     * inactividad.
     */
    public static function idleTimeout(): int
    {
        return max(0, Env::int('SESSION_IDLE_TIMEOUT', self::DEFAULT_IDLE_TIMEOUT));
    }

    /**
     * Tope absoluto de vida de la sesión, en segundos; `0` lo desactiva.
     *
     * También se usa como `gc_maxlifetime` para que el recolector de PHP no borre
     * una sesión que la aplicación todavía considera válida.
     */
    public static function absoluteTimeout(): int
    {
        return max(0, Env::int('SESSION_ABSOLUTE_TIMEOUT', self::DEFAULT_ABSOLUTE_TIMEOUT));
    }

    /**
     * Arranca la sesión si nadie la abrió todavía y vence la que corresponda;
     * después delega en el resto del pipeline.
     *
     * La configuración se aplica antes de `session_start()` porque PHP no acepta
     * cambiar nombre ni cookie después, y el vencimiento se evalúa al final porque
     * los datos de la sesión recién están disponibles con `session_start()`.
     */
    public function process(Request $request, Handler $handler): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            $savePath = self::savePath();
            if (!is_dir($savePath)) {
                // El bootstrap crea `storage/sessions`, pero un path configurado
                // puede no existir todavía: se crea con 0700 y el `@` silencia el
                // fallo de creación.
                @mkdir($savePath, 0700, true);
            }

            session_name(self::sessionName());
            session_save_path($savePath);
            session_set_cookie_params(self::cookieParams());

            // Modo estricto: rechaza ids que PHP nunca emitió (fijación de sesión).
            // `use_only_cookies` mantiene el id fuera de la URL.
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');

            $absolute = self::absoluteTimeout();
            if ($absolute > 0) {
                // El recolector no debe borrar una sesión que la app todavía
                // considera válida; el vencimiento real lo aplica este middleware.
                ini_set('session.gc_maxlifetime', (string) $absolute);
            }

            session_start();
            $this->expireIfStale();
        }

        return $handler->handle($request);
    }

    /**
     * Vence la sesión por inactividad o por tope absoluto, y refresca la marca de
     * actividad.
     *
     * Solo se aplica a sesiones autenticadas: un formulario público abierto toda la
     * tarde no debería perder el CSRF por la mitad. Al vencer vacía los datos y
     * regenera el id, así el usuario vuelve a entrar.
     */
    private function expireIfStale(): void
    {
        if (!isset($_SESSION['user_id'])) {
            return;
        }

        $now = time();
        $idle = self::idleTimeout();
        $absolute = self::absoluteTimeout();

        $lastActivity = isset($_SESSION['last_activity']) ? (int) $_SESSION['last_activity'] : null;
        $createdAt = isset($_SESSION['created_at']) ? (int) $_SESSION['created_at'] : null;

        $idleExpired = $idle > 0 && $lastActivity !== null && ($now - $lastActivity) > $idle;
        $absoluteExpired = $absolute > 0 && $createdAt !== null && ($now - $createdAt) > $absolute;

        if ($idleExpired || $absoluteExpired) {
            $_SESSION = [];
            session_regenerate_id(true);

            return;
        }

        $_SESSION['last_activity'] = $now;
        $_SESSION['created_at'] ??= $now;
    }
}
```

De paso, un helper de flash al estilo `session()->flash()` de Laravel:

`framework/Http/Flash.php`:

```php
<?php

declare(strict_types=1);

namespace Framework\Http;

/**
 * Mensajes de un solo uso hasta la petición siguiente.
 *
 * Es el puente entre una mutación y el GET al que redirige: el controlador hace
 * `set()` antes del 303 y `Controller::render()` consume con `get()`, que borra la
 * clave para que el aviso no reaparezca al refrescar. También lo escriben
 * RequireAuthMiddleware y el failure handler del CSRF, que no tienen una vista
 * propia donde mostrar el aviso.
 */
class Flash
{
    /**
     * Deja un mensaje para la próxima lectura en el canal indicado (`error`,
     * `success`, `info`).
     *
     * Si ya había uno en ese canal, se pierde: el contrato es un aviso por canal.
     *
     * @param string $key canal del aviso, no su texto
     */
    public static function set(string $key, string $message): void
    {
        $_SESSION['flash'][$key] = $message;
    }

    /**
     * Devuelve el mensaje del canal y lo borra en el mismo paso, o null si no hay.
     *
     * El `is_string` protege el render: una sesión manipulada o un valor corrupto
     * devuelve null en vez de lanzar un TypeError por el tipo de retorno.
     */
    public static function get(string $key): ?string
    {
        $message = $_SESSION['flash'][$key] ?? null;
        unset($_SESSION['flash'][$key]);

        return is_string($message) ? $message : null;
    }
}
```

### 8.1 Auth, remember-me y tokens CSRF compartidos

Tres clases de soporte para el cap. 9.2. La security-critical es `RememberMe`: cualquier cambio ahí merece relectura y suite verde.

`framework/Auth/Auth.php` (sesión de auth sobre la sesión nativa; solo guarda el id):

```php
<?php

declare(strict_types=1);

namespace Framework\Auth;

use Illuminate\Database\Eloquent\Model;

/**
 * Estado de autenticación de la petición, guardado en la sesión nativa que abre
 * SessionMiddleware.
 *
 * Guarda solo el id del usuario: el modelo se relee en cada request con
 * UserProvider, así que un usuario borrado deja la sesión sin efecto y ningún
 * dato suyo queda congelado en la sesión. Lo consultan RequireAuthMiddleware, el
 * render de los controladores y el handler de la portada; lo escribe el login.
 */
final class Auth
{
    /**
     * Id del usuario autenticado, o null si la petición es anónima.
     *
     * Lee `$_SESSION['user_id']` y lo castea a entero: la sesión es un array sin
     * tipo declarado, así que el valor no viene garantizado.
     */
    public static function id(): ?int
    {
        $id = $_SESSION['user_id'] ?? null;
        return $id === null ? null : (int) $id;
    }

    /**
     * ¿Hay usuario en la sesión? Es el atajo booleano que consulta
     * RequireAuthMiddleware para decidir si deja pasar la petición.
     */
    public static function check(): bool
    {
        return self::id() !== null;
    }

    /**
     * Modelo del usuario de la petición, o null si no hay sesión.
     *
     * Delega en UserProvider, que es quien sabe qué clase de usuario usa la app;
     * cuesta una query por clave primaria indexada.
     */
    public static function user(): ?Model
    {
        $id = self::id();
        return $id === null ? null : UserProvider::find($id);
    }

    /**
     * Marca la sesión como autenticada.
     *
     * Regenera el id de sesión antes de escribir el usuario: un id conocido de
     * antemano deja de servir (fijación de sesión). Anota `created_at` y
     * `last_activity`, que SessionMiddleware mide para el vencimiento absoluto y
     * por inactividad.
     *
     * @param int $id clave primaria del usuario que acaba de autenticarse
     */
    public static function login(int $id): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $now = time();
        $_SESSION['user_id'] = $id;
        $_SESSION['created_at'] = $now;
        $_SESSION['last_activity'] = $now;
    }

    /**
     * Borra los datos de la sesión y regenera el id, sin destruirla.
     *
     * La sesión sigue activa a propósito: el aviso que el controlador escribe
     * después de llamar aquí se guarda al cerrar el request, y el próximo GET
     * emite su par CSRF en esta misma sesión. `session_destroy()` cortaría las
     * dos cosas.
     */
    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}
```

`framework/Auth/RememberMe.php` (split-token con rotación — leer los comentarios, SON el diseño):

```php
<?php

declare(strict_types=1);

namespace Framework\Auth;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Framework\Support\Env;

/**
 * Mantiene la sesión entre visitas con un par selector/validator en cookie.
 *
 * La cookie lleva `selector:validator`. El selector es la clave de la fila y
 * viaja en claro porque es el índice de búsqueda; el validator se guarda solo
 * como hash bcrypt, así que una copia de la tabla no alcanza para armar una
 * cookie válida. Cada uso rota el par: el anterior queda como tombstone y, si
 * reaparece, se interpreta como robo y se queman todos los tokens del usuario.
 */
final class RememberMe
{
    public const COOKIE = 'remember';

    /** Vida del token y `Max-Age` de la cookie: 30 días, en segundos. */
    public const TTL = 2592000;

    /** Cuánto sobrevive un tombstone antes de la poda: 1 hora, en segundos. */
    public const ROTATION_GRACE = 3600;

    /**
     * Emite un par nuevo para el usuario y lo devuelve en claro, listo para la
     * cookie.
     *
     * Los dos secretos salen de `random_bytes`; de la base solo se guarda el hash
     * bcrypt del validator. El par en claro vive únicamente en el valor de
     * retorno: quien llama lo entrega como cookie y no lo registra.
     *
     * @param int $userId dueño del token, por clave primaria
     */
    public static function create(int $userId): string
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));

        RememberToken::create([
            'selector'         => $selector,
            'user_id'          => $userId,
            'hashed_validator' => password_hash($validator, PASSWORD_DEFAULT),
            'expires_at'       => time() + self::TTL,
        ]);

        return $selector . ':' . $validator;
    }

    /**
     * Header `Set-Cookie` completo para el par, o el que borra la cookie.
     *
     * `HttpOnly` y `SameSite=Lax` son fijos; `Secure` se agrega con
     * SESSION_SECURE porque sobre HTTP local el navegador descartaría la cookie.
     * El `Path` es `/`: la cookie cubre todo el dominio, no solo el prefijo de
     * despliegue.
     *
     * @param string $pair  valor crudo que devolvió create()
     * @param bool   $clear true emite la cookie ya vencida
     */
    public static function cookieHeader(string $pair = '', bool $clear = false): string
    {
        $secure = Env::bool('SESSION_SECURE')
            ? '; Secure'
            : '';

        if ($clear) {
            return self::COOKIE . '=; Path=/' . $secure . '; HttpOnly; SameSite=Lax; Max-Age=0';
        }

        return self::COOKIE . '=' . $pair . '; Path=/' . $secure
            . '; HttpOnly; SameSite=Lax; Max-Age=' . self::TTL;
    }

    /**
     * Intenta abrir la sesión desde la cookie y devuelve el `Set-Cookie` que
     * corresponde a esta respuesta, o null si no hay nada que hacer.
     *
     * El orden de los cortes importa: primero los tombstones vencidos, después el
     * selector, después el tombstone (replay), el usuario, el vencimiento y por
     * último el validator. Una cookie mal formada o un selector desconocido se
     * ignoran; un vencimiento, un usuario borrado o un replay devuelven el header
     * que limpia la cookie. Un fallo de base de datos sube al error handler.
     *
     * La rotación va en una transacción sobre la conexión de Eloquent y la
     * sesión se abre después del commit, para que un rollback no deje una sesión
     * autenticada sin cookie detrás.
     */
    public static function resumeFromCookie(): ?string
    {
        $raw = $_COOKIE[self::COOKIE] ?? '';
        if ($raw === '' || !str_contains($raw, ':')) {
            return null;
        }

        [$selector, $validator] = explode(':', $raw, 2);

        self::pruneRotated();

        $row = RememberToken::query()->where('selector', $selector)->first();
        if ($row === null) {
            return null; // selector desconocido: no hay fila que quemar, se ignora
        }

        if ($row->rotated_at !== null) {
            // Replay: el par presentado ya se rotó, así que existen dos copias
            // vivas. Se quema la familia entera, incluido el token nuevo que
            // emitió la rotación; la cookie que trajo el replay también se borra.
            RememberToken::query()->where('user_id', (int) $row->user_id)->delete();
            return self::cookieHeader(clear: true);
        }

        $user = UserProvider::find((int) $row->user_id);
        if ($user === null) {
            // Usuario borrado: la fila quedó huérfana, se limpia y no se loguea.
            $row->delete();
            return self::cookieHeader(clear: true);
        }

        if ((int) $row->expires_at <= time()) {
            $row->delete(); // vencimiento normal: solo esa fila, sin alarma
            return self::cookieHeader(clear: true);
        }

        if (!password_verify($validator, $row->hashed_validator)) {
            // El selector existe pero el secreto no coincide: ese par no lo emitió
            // la app. Se queman todos los tokens del usuario y se limpia la cookie.
            RememberToken::query()->where('user_id', (int) $user->getKey())->delete();
            return self::cookieHeader(clear: true);
        }

        $userId = (int) $user->getKey();

        // Rotación atómica: el tombstone de la fila presentada y el alta del
        // reemplazo entran juntos. Si el proceso cae entre las dos sentencias, la
        // cookie del navegador deja de resolver y el usuario queda deslogueado en
        // silencio, porque un selector inexistente se ignora sin error.
        // `transaction()` usa la misma conexión que los modelos —Eloquent ya está
        // booteado sobre este Capsule, ver config/container.php—, así que las dos
        // operaciones caen adentro. La closure recibe la conexión y no la usa: el
        // tipo está para dejar explícito que aquí no se abre una aparte.
        //
        // La sesión se abre después del commit a propósito: si la transacción
        // revierte, no queda una sesión autenticada sin cookie que la respalde.
        $pair = Capsule::connection()->transaction(
            static function (Connection $connection) use ($row, $userId): string {
                // Tombstone en vez de delete: si el token viejo reaparece,
                // `resumeFromCookie()` lo reconoce como replay y quema la familia.
                $row->rotated_at = time();
                $row->save();

                return self::create($userId);
            }
        );

        Auth::login($userId);

        return self::cookieHeader($pair);
    }

    /**
     * Borra los tombstones más viejos que la ventana de gracia.
     *
     * Se llama al comienzo de cada resume: sin esto la tabla crecería con cada
     * rotación. La ventana también acota la detección de replay, porque pasado
     * ese plazo el selector viejo ya no está y un replay se ve como desconocido.
     */
    public static function pruneRotated(): void
    {
        RememberToken::query()
            ->whereNotNull('rotated_at')
            ->where('rotated_at', '<', time() - self::ROTATION_GRACE)
            ->delete();
    }

    /**
     * Elimina todos los tokens de un usuario: cualquier cookie emitida antes deja
     * de resolver, en este navegador y en cualquier otro.
     *
     * Lo llama el logout, que además limpia la cookie de la respuesta.
     */
    public static function clearUser(int $userId): void
    {
        RememberToken::query()->where('user_id', $userId)->delete();
    }
}
```

`framework/Http/CsrfTokens.php`, la fuente única de las cuatro variables que espera el partial de CSRF (controladores y closures de ruta):

```php
<?php

declare(strict_types=1);

namespace Framework\Http;

use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Csrf\Guard;

/**
 * Los cuatro valores que espera `components/form/csrf.twig`, en un solo lugar.
 *
 * Los controladores llegan por `Controller::csrf()` y las closures de ruta lo
 * llaman directo cuando renderizan sin controlador (la portada, que igual necesita
 * el formulario de logout del layout). Sin este punto único, cada pantalla tendría
 * que conocer las claves del Guard y el nombre del atributo que deja el middleware.
 */
final class CsrfTokens
{
    /**
     * Lee del request el par que emitió el Guard y lo devuelve con los nombres que
     * usa la plantilla.
     *
     * No genera tokens: el middleware `Guard` ya los dejó como atributos de la
     * petición; aquí solo se renombran a `csrf_name_key`, `csrf_name`,
     * `csrf_value_key` y `csrf_value`.
     *
     * @return array<string, mixed>
     */
    public static function fields(Request $request, Guard $guard): array
    {
        $nameKey  = $guard->getTokenNameKey();
        $valueKey = $guard->getTokenValueKey();

        return [
            'csrf_name_key'  => $nameKey,
            'csrf_name'      => $request->getAttribute($nameKey),
            'csrf_value_key' => $valueKey,
            'csrf_value'     => $request->getAttribute($valueKey),
        ];
    }

    /**
     * Invalida el par emitido antes del login.
     *
     * El id de sesión ya se regenera en `Auth::login()`; vaciar el almacén del
     * Guard cierra la ventana de un token capturado en un formulario público (la
     * pantalla de acceso en un equipo compartido). El próximo GET emite uno nuevo.
     */
    public static function rotate(Guard $guard): void
    {
        $nameKey = $guard->getTokenNameKey();
        $prefix = str_ends_with($nameKey, '_name') ? substr($nameKey, 0, -5) : 'csrf';

        if (isset($_SESSION[$prefix]) && is_array($_SESSION[$prefix])) {
            $_SESSION[$prefix] = [];
        }
    }
}
```

> **Advertencia honesta sobre remember-me en red local:** en `127.0.0.1` es seguro; en un wifi abierto sin TLS, un token de 30 días está *más* expuesto que una cookie de sesión (ventana más larga para olfatearlo). Si la app va a vivir en red local, primero el túnel/TLS del cap. 19, después remember-me.

## 9. Rutas, controladores y auth

`routes/web.php` completo. Novedades respecto al CRUD pelado: rutas de auth (login/logout públicas, `/tasks` protegido por grupo) y la home que pasa `user_*` + CSRF porque el layout los necesita en todo render:

```php
<?php

declare(strict_types=1);

use Framework\Auth\Auth;
use Framework\Http\CsrfTokens;
use Framework\Http\Middleware\LocaleMiddleware;
use Framework\Http\Url;
use Framework\I18n\LocaleResolver;
use Framework\I18n\Trans;
use Framework\I18n\TranslatorFactory;
use App\Http\Controllers\Auth\AuthController;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Csrf\Guard;
use Slim\Views\Twig;

return function (App $app) {
    /**
     * Ruta local segura para el redirect del selector de idioma.
     *
     * El campo `redirect_to` lo escribe el cliente y el servidor lo devuelve
     * como `Location`: aceptar `//host` o una URL absoluta sería un redirect
     * abierto, el vector clásico para mandar a un usuario ya autenticado a una
     * copia del login. Se exige una ruta que empiece con UNA barra y se
     * rechazan barras invertidas (los navegadores las normalizan a `/`, así que
     * `/\evil.example` termina en `//evil.example`) y caracteres de control
     * (inyección de cabecera). Todo lo demás —ausente incluido— cae en la
     * portada.
     */
    $localPath = static function (mixed $value): string {
        if (!is_string($value)) {
            return '/';
        }

        $path = trim($value);

        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
            return '/';
        }

        if (str_contains($path, '\\') || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return '/';
        }

        return $path;
    };

    // Selector de idioma del footer. POST y no GET: cambia la elección guardada
    // en la sesión, así que es una mutación y el Guard la protege con CSRF como
    // a cualquier otro POST. Vive en web.php porque es parte del shell, no de
    // una entidad.
    $app->post('/locale', function (ServerRequestInterface $request, ResponseInterface $response) use ($localPath) {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];

        $requested = $data['lang'] ?? null;
        $locale = is_string($requested)
            ? LocaleResolver::find($requested, TranslatorFactory::availableLocales())
            : null;

        // Un código sin catálogo se ignora: la sesión no puede quedar apuntando
        // a un idioma que no existe. Sin sesión abierta no hay dónde recordarlo
        // y tampoco es un error: el redirect sigue, simplemente no persiste.
        if ($locale !== null && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[LocaleMiddleware::SESSION_KEY] = $locale;
        }

        return $response
            ->withStatus(303)
            ->withHeader('Location', Url::path($localPath($data['redirect_to'] ?? null)));
    });

    // Ruta raiz: pagina de presentacion del stack, con status 200. Sin ella
    // GET / devuelve 404 y el boton "Volver al inicio" de pages/errors/error.twig
    // vuelve a ser un link muerto. Pública a propósito (la pide la app, no ella).
    // El layout necesita csrf (form de logout) y usuario: como aquí se renderiza
    // directo sin Controller, van explícitos con la misma fuente (CsrfTokens).
    $app->get('/', function ($request, $response) use ($app) {
        $container = $app->getContainer();

        // Guard se resuelve aquí (en request), no al registrar: al construirse
        // exige sesión iniciada y en registro todavía no hay ninguna.
        return $container->get(Twig::class)->render($response, 'pages/home.twig', [
            'active'      => 'home',
            'user_id'     => Auth::id(),
            'user_email'  => Auth::user()?->getAttribute('email'),
            'breadcrumbs' => [
                // La miga la pinta el header del shell tal cual, así que acá va el
                // TEXTO y no la clave: este closure corre en cada petición, con el
                // locale ya resuelto por `LocaleMiddleware`. Una clave acá
                // imprimiría `nav.home` en el header.
                ['label' => Trans::t('nav.home'), 'icon' => 'home', 'current' => true],
            ],
            ...CsrfTokens::fields($request, $container->get(Guard::class)),
        ]);
    });

    $app->get('/login', [AuthController::class, 'show']);
    $app->post('/login', [AuthController::class, 'store']);
    $app->post('/logout', [AuthController::class, 'destroy']);
};
```

El `->add()` al grupo protege las 6 rutas de un saque; `/`, `/login` y `/logout` quedan públicas. El logout es POST a propósito (con CSRF del Guard global): un logout por GET se dispara con un link externo sin que quieras.

**Por qué la raíz renderiza una página y no una redirección.** `pages/errors/error.twig` (cap. 7.1) cierra con `<a href="/">Volver al inicio</a>`. Sin una ruta en `/`, ese botón es un link muerto: se llega a un 404, se pulsa "volver al inicio" y se recibe **el mismo 404**. La ruta responde `200` con `home.twig` y no redirige. De paso es el health check más barato que existe y el test de humo más económico del proyecto (cap. 20.6).

**`active` le dice al layout qué item del menú resaltar.** El shell (`layouts/app.twig`, cap. 15) pinta `menu-active` según esa variable. Solo la página completa la necesita — los parciales HTMX no llevan nav, así que las demás acciones ni la pasan.

### 9.1 Controlador base reutilizable

Antes de `TaskController`, una decisión: el payload de respuesta (flash + CSRF) y el `render()` se iban a repetir en cada controlador futuro. En Laravel no se nota porque el framework te da `view()`, `View::share()` y view composers; aquí esa maquinaria no existe, así que va la versión mínima: una clase base abstracta con hook.

`framework/Http/Controller.php`:

```php
<?php

declare(strict_types=1);

namespace Framework\Http;

use Framework\Auth\Auth;
use Framework\I18n\Trans;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Csrf\Guard;
use Slim\Views\Twig;

/**
 * Base de los controladores: toda respuesta HTML sale con los datos comunes de la
 * aplicación.
 *
 * `render()` compone el payload que esperan las vistas —usuario, flash ya
 * consumido, tokens CSRF y lo que agregue `viewDefaults()`— y suma el `$extra` de
 * la acción. `redirect()` es el cierre estándar de una mutación y los dos
 * `breadcrumbs*()` arman la forma que lee el header del shell. Ningún controlador
 * arma esas piezas por su cuenta.
 */
abstract class Controller
{
    /**
     * Orden en que se muestran los avisos cuando una acción deja más de uno (por
     * ejemplo, falla la validación y además había un info pendiente).
     */
    private const FLASH_ORDER = ['error', 'success', 'info'];

    /**
     * Si el flash de una página completa (sin htmx) se pinta como toast y no como
     * banner.
     *
     * `true` por defecto porque el layout del shell pinta `toast_items` y no pinta
     * banner: con `false`, un controlador nuevo perdería el aviso sin ningún error.
     * Pon `false` solo si tu layout renderiza el banner inline desde `flash_*`.
     */
    protected bool $toastFlash = true;

    /**
     * Recibe Twig y el Guard por inyección de dependencias; el controlador nunca
     * los resuelve del container. El Guard entra porque `render()` emite el par
     * CSRF de cada formulario.
     */
    public function __construct(protected Twig $view, protected Guard $guard) {}

    /**
     * Renderiza la plantilla con los datos comunes de la aplicación.
     *
     * Consume el flash —`Flash::get()` lo borra: un aviso se ve una sola vez—,
     * emite el par CSRF y arma la precedencia de variables: el `$extra` de la
     * acción gana sobre `viewDefaults()`, y este sobre los datos comunes. Con
     * `HX-Request` el aviso viaja como evento y el HTML sale sin `toast_items`,
     * para que no se vea dos veces.
     *
     * @param array<string, mixed> $extra variables de esta acción
     */
    protected function render(Request $request, Response $response, string $template, array $extra = []): Response
    {
        // `user_*` viaja en cada render y los parciales lo ignoran: una PK
        // indexada cuando hay sesión, null cuando no. Lo usa el bloque de
        // usuario/salir del layout.
        $user = Auth::user();

        // Único consumidor del flash: si se agrega un tipo de aviso, entra en
        // FLASH_ORDER y se lee aquí.
        $flash = [];
        foreach (self::FLASH_ORDER as $type) {
            $flash[$type] = Flash::get($type);
        }

        // Un aviso, un canal, elegido por el request:
        // - htmx: viaja en `HX-Trigger-After-Swap` y el HTML sale sin banner. Si
        //   viajara por los dos lados, se vería dos veces.
        // - página completa: banner inline, porque ahí no hay evento de htmx que
        //   escuchar.
        if ($request->hasHeader('HX-Request')) {
            $response = $this->withToasts($response, $flash);
            $flash = ['error' => null, 'success' => null, 'info' => null];
        }

        $toastItems = [];
        if (!$request->hasHeader('HX-Request') && $this->toastFlash) {
            foreach (self::FLASH_ORDER as $type) {
                if ($flash[$type] !== null && $flash[$type] !== '') {
                    $toastItems[] = ['message' => $flash[$type], 'type' => $type];
                }
            }
        }

        return $this->view->render($response, $template, [
            'flash_error'   => $flash['error'],
            'flash_success' => $flash['success'],
            'flash_info'    => $flash['info'],
            'toast_items'   => $toastItems,
            'user_id'       => $user?->getKey(),
            'user_email'    => $user?->getAttribute('email'),
            ...$this->csrf($request),
            ...$this->viewDefaults(),
            ...$extra,
        ]);
    }

    /**
     * Redirección de después de una mutación: 303 + `Location`.
     *
     * 303 (See Other) y no 302: le indica al cliente que el siguiente pedido sea
     * un `GET`, así refrescar la pantalla de destino no reenvía el formulario. Es
     * el patrón POST/Redirect/GET, y por eso las mutaciones cierran con un
     * redirect y no con la página ya renderizada.
     *
     * @param string $to     ruta destino, sin base path: se resuelve con Url::path()
     * @param int    $status 303 por defecto; 301/302 solo si tienes una razón
     */
    protected function redirect(Response $response, string $to, int $status = 303): Response
    {
        return $response->withStatus($status)->withHeader('Location', Url::path($to));
    }

    /**
     * Dos migas: Inicio y la pantalla actual.
     *
     * La forma la lee el header del shell (`{label, href?, icon?, current?}`):
     * `icon` viaja solo cuando hay icono —una miga con `icon => null` pinta un
     * hueco— y `current` marca la última para que se pinte como texto y no como
     * enlace.
     *
     * La miga raíz sale del catálogo (`nav.home`) y NO es una clave: el shell
     * pinta `crumb.label` tal cual, así que acá tiene que llegar el texto del
     * locale de la petición. `Trans::t()` corre en cada render, después de que
     * `LocaleMiddleware` fijó el idioma; `$label`/`$action` los pasa quien llama
     * ya traducidos (los scaffolds usan `Trans::t('nav.tasks')`).
     *
     * @param string      $label texto de la pantalla, sin prefijo de marca
     * @param string|null $icon  nombre del icono; null cuando la pantalla no lleva
     *
     * @return list<array<string, mixed>>
     */
    protected function breadcrumbs(string $label, ?string $icon = null): array
    {
        $current = ['label' => $label];

        if ($icon !== null) {
            $current['icon'] = $icon;
        }

        $current['current'] = true;

        return [
            ['label' => Trans::t('nav.home'), 'href' => Url::path('/')],
            $current,
        ];
    }

    /**
     * Tres migas: Inicio, el listado padre y la acción actual.
     *
     * La miga raíz se traduce igual que en `breadcrumbs()`.
     *
     * El `href` entra tal cual: quien llama decide si es un `Url::path()` o una URL
     * propia. Es un método aparte y no un parámetro opcional de `breadcrumbs()`
     * porque las dos formas se leen distinto y con tres argumentos posicionales una
     * llamada no dice cuál se está armando.
     *
     * @param string $href destino del listado padre, ya resuelto con Url::path()
     *
     * @return list<array<string, mixed>>
     */
    protected function breadcrumbsFor(string $label, string $href, string $action): array
    {
        return [
            ['label' => Trans::t('nav.home'), 'href' => Url::path('/')],
            ['label' => $label, 'href' => $href],
            ['label' => $action, 'current' => true],
        ];
    }

    /**
     * Emite los avisos de una acción htmx como evento `toasts`.
     *
     * `After-Swap` y no `HX-Trigger` a secas: htmx lo dispara con el DOM nuevo ya
     * en su lugar, así el toast no puede aparecer antes que la lista. El payload
     * es un objeto porque htmx entrega `detail` tal cual solo en ese caso; un
     * array quedaría envuelto en `{value: [...]}`. El layout escucha
     * `$event.detail.items`.
     *
     * `JSON_UNESCAPED_UNICODE` acorta el header de los mensajes en castellano y
     * `JSON_INVALID_UTF8_SUBSTITUTE` es la red: un byte inválido no puede tumbar la
     * respuesta con un TypeError de `withHeader()`.
     *
     * @param array<string, string|null> $flash
     */
    private function withToasts(Response $response, array $flash): Response
    {
        $items = [];
        foreach (self::FLASH_ORDER as $type) {
            if ($flash[$type] !== null && $flash[$type] !== '') {
                $items[] = ['message' => $flash[$type], 'type' => $type];
            }
        }

        if ($items === []) {
            return $response;
        }

        return $response->withHeader('HX-Trigger-After-Swap', (string) json_encode(
            ['toasts' => ['items' => $items]],
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        ));
    }

    /**
     * Variables que este controlador agrega a todas sus vistas sin repetir `$extra`
     * en cada acción (marca, menú, flags). Vacío por defecto: es un punto de
     * extensión, no una utilidad.
     *
     * Precedencia en `render()`: el `$extra` de la acción gana sobre esto, y esto
     * gana sobre los datos comunes y el CSRF. La resuelve el orden de los spreads
     * del array de la vista.
     *
     * @return array<string, mixed>
     */
    protected function viewDefaults(): array
    {
        return [];
    }

    /**
     * Los cuatro campos CSRF que espera `components/form/csrf.twig`, resueltos por
     * `CsrfTokens::fields()`.
     *
     * @return array<string, mixed>
     */
    protected function csrf(Request $request): array
    {
        return CsrfTokens::fields($request, $this->guard);
    }
}
```

El orden del merge es el contrato: flash + CSRF, después defaults del controlador, después `$extra` de la acción. Lo puntual siempre gana a lo general. Y php-di autowirea el constructor heredado sin configuración: el próximo controlador nace con `extends Controller` y listo.

`framework/scaffolds/tasks/app/Http/Controllers/TaskController.php`:

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Framework\Http\Controller;
use Framework\Http\Flash;
use Framework\Http\ListQuery;
use Framework\Http\Pagination;
use Framework\Http\Url;
use Framework\I18n\Trans;
use Framework\Validation\Validator;
use App\Models\Task;
use Illuminate\Support\Carbon;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpNotFoundException;

/**
 * Controlador de `tasks`: las seis acciones y el único render de su pantalla.
 *
 * Capa controlador. Slim lo invoca desde `routes/tasks.php`; suma `ListQuery`
 * para el estado del listado, `Pagination` para el recorte, `Validator` para el
 * título, `Flash` para los avisos y `Controller::render()` para la plantilla. El
 * modelo vive en `app/Models/Task.php`, el layout plano que enseña la convención.
 *
 * Para tu entidad, copia las acciones que necesites y deja `respond()` como el
 * único lugar que elige plantilla y estado.
 */
class TaskController extends Controller
{
    /**
     * Slice paginado más la metadata, para toda respuesta de esta ruta: la página
     * completa y el swap parcial necesitan la paginación al día.
     *
     * `ListQuery` resuelve búsqueda, orden y filtro desde el query string contra
     * el whitelist de abajo: el request sólo puede elegir `title` o `created_at`
     * para ordenar, `status` sólo vale `pendiente` o `completado`, y la búsqueda
     * sólo toca `title`. La página y el tamaño siguen saliendo de `Pagination`.
     *
     * El `orderBy('id', 'desc')` final es el desempate estable: dos tareas creadas en
     * el mismo segundo comparten `created_at`, y sin el id el orden dependería
     * del plan de SQLite. El id es una columna del código, nunca del request.
     *
     * @return array<string, mixed>
     */
    private function pageData(Request $request): array
    {
        $listQuery = ListQuery::fromRequest($request, [
            'search'  => ['title'],
            'sort'    => ['title', 'created_at'],
            'default' => ['created_at', 'desc'],
            'filters' => ['status' => ['pendiente', 'completado']],
        ]);

        $query = $listQuery->apply(Task::query());
        // Desempate estable: se llama como sentencia y no se encadena, porque
        // `Builder` reenvía `orderBy` al query builder y una cadena haría que
        // PHPStan pierda el tipo Eloquent. La columna es del código, no del request.
        $query->orderBy('id', 'desc');

        $listing = Pagination::fromRequest(
            $query,
            $request,
            // El base_url sale de la URL canónica de la lista: conserva la
            // búsqueda y el filtro, y el prefijo ya viene aplicado. Los enlaces
            // del paginador y el HX-Push-Url lo heredan.
            $listQuery->url(Url::path('/tasks'))
        );

        return [
            'tasks'      => $listing['items'],
            'pagination' => $listing,
            'list_query' => $listQuery,
        ];
    }

    /** `GET /tasks`. Sólo delega en `respond()`: el endpoint no arma datos. */
    public function index(Request $request, Response $response): Response
    {
        return $this->respond($request, $response);
    }

    /**
     * Render de la pantalla: elige plantilla y estado, y suma los datos comunes.
     *
     * La llaman las seis acciones, así que el `active`, la miga y la paginación
     * viven aquí y no se repiten en cada una. Con `HX-Request` devuelve sólo el
     * panel; sin él, la página completa.
     *
     * @param array<string, mixed> $extra  datos del llamador: errores, lo tipeado, `editing_id`
     * @param int                  $status estado HTTP; 422 cuando un dato no valida
     */
    private function respond(Request $request, Response $response, array $extra = [], int $status = 200): Response
    {
        // El orden del merge importa: `pageData()` primero, así un `$extra` no
        // puede pisar `tasks` ni `pagination`.
        $data = $this->pageData($request) + $extra + [
            'active' => 'tasks',
            'breadcrumbs' => $this->breadcrumbs(Trans::t('nav.tasks'), 'tasks'),
        ];

        // La plantilla la elige el request y no la acción: `_panel.twig` es la
        // región que se intercambia e `index.twig` la página que extiende el
        // shell. Devolver el documento entero dentro del panel lo duplicaría.
        $response = $this->render(
            $request,
            $response,
            $request->hasHeader('HX-Request') ? 'pages/tasks/_panel.twig' : 'pages/tasks/index.twig',
            $data
        );

        // Un 422 no es una posición nueva de la lista: es el mismo panel con el
        // mensaje al lado del campo. Empujar la URL canónica ahí sería una
        // entrada de historial por un intento que no cambió nada.
        if ($status !== 200) {
            return $response->withStatus($status);
        }

        // Sin `HX-Request` no se emite: la página entera ya trae su propia URL.
        if (!$request->hasHeader('HX-Request') || !isset($data['pagination'])) {
            return $response;
        }

        // La posición se publica desde acá y no con un `hx-push-url` fijo en la
        // plantilla: `Pagination` recorta la página pedida al rango real, así que
        // sólo el servidor que renderizó sabe qué página mostró. `pageUrl()`
        // conserva la búsqueda, el orden y el filtro de `base_url`.
        $pagination = $data['pagination'];

        // La URL empujada es la canónica de la vista y no la de la acción:
        // `/tasks/5/toggle` sólo acepta POST, y recargarla sería un 404.
        return $response->withHeader('HX-Push-Url', Pagination::pageUrl(
            $pagination['base_url'],
            $pagination['current_page'],
            $pagination['per_page']
        ));
    }

    /**
     * `POST /tasks`. Valida el título, guarda y vuelve al panel con el aviso; si
     * no valida, responde 422.
     */
    public function store(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();

        $validator = Validator::make($data, [
            'title' => 'required|max:120',
        ]);

        if ($validator->fails()) {
            // El campo de alta vive fuera de `#tareas-panel`, así que el swap no
            // lo toca: el toast es el único canal del mensaje. El 422 evita que
            // el formulario se limpie y el usuario pierda lo tipeado.
            Flash::set('error', $validator->firstError() ?? Trans::t('tasks.invalid_data'));

            return $this->respond($request, $response, [
                'errors' => $validator->errors(),
            ], 422);
        }

        Task::create(['title' => $data['title']]);
        Flash::set('success', Trans::t('tasks.created'));

        // El panel vuelve completo, no sólo la lista: el aviso se emite en este
        // mismo swap.
        return $this->respond($request, $response);
    }

    /**
     * `DELETE /tasks/{id}`. Borra y vuelve al panel con el aviso.
     */
    public function destroy(Request $request, Response $response, array $args): Response
    {
        $deleted = Task::destroy((int) $args['id']);

        // `destroy()` de un id inexistente no falla: devuelve 0. Con htmx el panel
        // vuelve con un aviso; sin htmx no hay panel adonde avisar, así que el
        // recurso que no existe responde 404.
        if ($deleted === 0 && !$request->hasHeader('HX-Request')) {
            throw new HttpNotFoundException($request);
        }

        Flash::set(
            $deleted > 0 ? 'success' : 'error',
            $deleted > 0 ? Trans::t('tasks.deleted') : Trans::t('tasks.not_found')
        );

        return $this->respond($request, $response);
    }

    /**
     * `GET /tasks/{id}/edit`. Vuelve el panel entero con esa fila en modo
     * formulario.
     */
    public function edit(Request $request, Response $response, array $args): Response
    {
        // La edición es inline: sin `editing_id` la lista no sabe qué fila abrir.
        $task = Task::find((int) $args['id']);

        // Con htmx un 404 metería la página de error dentro del panel, así que un
        // id inexistente vuelve como panel con aviso. El flash no se consume acá:
        // lo levanta `render()`, que decide si va inline o en el header.
        if ($task === null) {
            if (!$request->hasHeader('HX-Request')) {
                // Sin htmx es un navegador pidiendo un recurso que no existe:
                // 404 real, con la página de error. Un 200 con un cartel le
                // mentiría al protocolo.
                throw new HttpNotFoundException($request);
            }

            Flash::set('error', Trans::t('tasks.not_found'));
        }

        return $this->respond($request, $response, [
            'editing_id' => $task?->id,
        ]);
    }

    /**
     * `PUT /tasks/{id}`. Guarda el título; un fallo de validación devuelve 422 con
     * la fila en modo formulario.
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $task = Task::find((int) $args['id']);

        // Mismo criterio que en `edit()`: con htmx un 404 llegaría al panel como
        // HTML ajeno. Sin htmx es un recurso que no existe: 404.
        if ($task === null) {
            if (!$request->hasHeader('HX-Request')) {
                throw new HttpNotFoundException($request);
            }

            Flash::set('error', Trans::t('tasks.not_found'));

            return $this->respond($request, $response, [
                'editing_id' => null,
            ]);
        }

        $data = (array) $request->getParsedBody();

        $validator = Validator::make($data, [
            'title' => 'required|max:120',
        ]);

        if ($validator->fails()) {
            // Sin flash: el mensaje ya se lee pegado al campo (`errors.title`) y
            // un banner con el mismo texto lo diría dos veces.
            return $this->respond($request, $response, [
                'editing_id'    => $task->id,
                // Sin esto el input se repinta con el título guardado y el
                // usuario pierde lo que escribió justo cuando aparece el error.
                'editing_title' => $data['title'] ?? '',
                'errors'        => $validator->errors(),
            ], 422);
        }

        $task->update(['title' => $data['title']]);
        Flash::set('success', Trans::t('tasks.updated'));

        return $this->respond($request, $response, [
            'editing_id'    => null,
            'editing_title' => null,
        ]);
    }

    /**
     * `POST /tasks/{id}/toggle`. Alterna `pendiente` y `completado`, guardando
     * `completed_at` al completar y limpiándola al volver atrás.
     *
     * Vuelve el panel entero con la lista actualizada.
     */
    public function toggle(Request $request, Response $response, array $args): Response
    {
        $task = Task::find((int) $args['id']);

        // Mismo criterio que en `edit()`: panel con aviso si el request es de
        // htmx, y 404 si es un navegador pidiendo un recurso inexistente.
        if ($task === null) {
            if (!$request->hasHeader('HX-Request')) {
                throw new HttpNotFoundException($request);
            }

            Flash::set('error', Trans::t('tasks.not_found'));

            return $this->respond($request, $response);
        }

        if ($task->status === 'completado') {
            $task->update(['status' => 'pendiente', 'completed_at' => null]);
            Flash::set('success', Trans::t('tasks.marked_pending'));
        } else {
            $task->update(['status' => 'completado', 'completed_at' => Carbon::now()]);
            Flash::set('success', Trans::t('tasks.completed'));
        }

        return $this->respond($request, $response);
    }
}
```

Tres cosas que este controlador deja por escrito y que antes estaban implícitas:

1. **`index()` tiene dos respuestas y la elige el header `HX-Request`.** Sin el branch, el botón "Cancelar" mete un `<html>` completo dentro del panel.
2. **Un id que no existe sólo responde 200 + flash cuando la request trae `HX-Request`**: con htmx, la página de error dentro del panel sería peor. **Sin ese header es un 404 de verdad** (`HttpNotFoundException`, que es lo que el protocolo pide) **y nunca en silencio** (el `?->update()` mudo se fue).
3. **En fallo de validación se conserva lo tipeado** (`editing_title`), no el valor guardado. Twig autoescapea, así que comillas o `<script>` tipeados salen neutrales.

Y una deliberada: cada acción cierra con `return $this->respond($request, $response)`, y `respond()` arma el payload común (paginación + flash + CSRF) y elige el template según el request (`tasks/_panel.twig` con `HX-Request`, la página completa sin él). Como en Laravel repites `return view(...)`: cada acción declara su respuesta, se encuentra con un grep, cero magia. Un helper que fije el template a ciegas (`panel()`) o un default en la firma ahorran 20 caracteres a cambio de esconder información — mal negocio.

### 9.2 AuthController: login, logout y remember-me

Diseño v1 deliberadamente chico: login + logout + remember-me + usuario inicial por seed. **Sin registro público** (achica superficie: enumeración, spam de cuentas) y **sin reset por email** (en Termux no hay MTA; eso es otro proyecto con SMTP externo). Cero dependencias nuevas: `password_hash`/`password_verify` son núcleo PHP, 32-bit safe.

`app/Http/Controllers/Auth/AuthController.php`:

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use Framework\Auth\Auth;
use Framework\Auth\RememberMe;
use Framework\Auth\Throttle;
use Framework\Auth\UserProvider;
use Framework\Http\Controller;
use Framework\Http\CsrfTokens;
use Framework\Http\Flash;
use Framework\Http\Url;
use Framework\I18n\Trans;
use Framework\Validation\Validator;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class AuthController extends Controller
{
    /**
     * Hash bcrypt valido de una clave aleatoria, con el mismo coste que usa
     * password_hash(PASSWORD_DEFAULT) en PHP >= 8.4. Cuando el email no existe
     * se verifica contra este hash en vez de saltarse password_verify: un hash
     * invalido (o de otro coste) tarda distinto y vuelve a enumerar cuentas
     * por timing. Debe tener 60 caracteres o bcrypt lo rechaza al instante.
     */
    public const DUMMY_HASH = '$2y$12$hmGwg9QWNfE1u1JP/s90ReQugq9oOeSa4YlxVNYaQFX3/eCtS84G2';

    // Mismo mensaje (y misma clave) para credenciales malas y para cuenta
    // throttled: el texto se busca en el catálogo al momento de avisar, no se
    // guarda en una constante, porque la constante se resolvería una sola vez
    // —al cargar la clase— y no sabría en qué idioma está la petición.
    private const INVALID_CREDENTIALS_KEY = 'auth.invalid_credentials';

    /**
     * Aviso del bloqueo por intentos fallidos.
     *
     * Es un texto propio y no el de credenciales inválidas: el contador es por
     * email + IP (y por IP), así que anunciarlo no dice nada sobre si la cuenta
     * existe —sólo refleja los fallos que ya hizo ese origen— y evita que el
     * usuario legítimo crea que su clave se rompió cuando el login ni siquiera la
     * está comparando.
     */
    private const THROTTLED_KEY = 'auth.throttled';

    public function show(Request $request, Response $response): Response
    {
        if (Auth::check()) {
            return $this->redirect($response, '/');
        }

        return $this->render($request, $response, 'pages/auth/login.twig', [
            'active' => 'login',
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $email = trim((string) ($data['email'] ?? ''));

        $validator = Validator::make($data, [
            'email'    => 'required|email|max:160',
            'password' => 'required|max:72',
        ]);

        if ($validator->fails()) {
            // Errores por campo y NO flash: el aviso tiene que quedar pegado al
            // input que lo causó, que es lo único que dice qué corregir. El
            // flash sigue siendo el canal de credenciales y de throttling,
            // que no son un campo del formulario.
            //
            // 422 y no 200: el formulario se re-renderiza igual (es la única
            // forma de mostrar el mensaje sin JS), pero un login con campos
            // inválidos no se completó. El 200 le decía al cliente —y al log
            // del servidor— que la petición había salido bien.
            return $this->render($request, $response, 'pages/auth/login.twig', [
                'active' => 'login',
                'email'  => $email,
                'errors' => $validator->errors(),
            ])->withStatus(422);
        }

        // IP del cliente para el throttling. En CLI/tests puede no venir.
        $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'desconocida');

        // Antes de tocar la base de usuarios: si ya hay demasiados fallos no se
        // gasta bcrypt ni se busca al usuario. El aviso es el del bloqueo, no el de
        // credenciales inválidas: con el texto genérico, una clave correcta seguía
        // respondiendo «Credenciales inválidas.» y el usuario no tenía forma de
        // saber que el login no la estaba comparando.
        if (Throttle::tooMany($email, $ip) || Throttle::tooManyByIp($ip)) {
            Flash::set('error', Trans::t(self::THROTTLED_KEY));

            return $this->render($request, $response, 'pages/auth/login.twig', [
                'active' => 'login',
                'email'  => $email,
            ]);
        }

        $user = UserProvider::findByEmail($email);

        // Dummy bcrypt cuando el email no existe: así el tiempo de respuesta
        // no delata si la cuenta existe o no (enumeración por timing).
        $hash = $user === null ? self::DUMMY_HASH : (string) $user->getAttribute('password_hash');
        $password = (string) ($data['password'] ?? '');

        if ($user === null || !password_verify($password, $hash)) {
            Throttle::hit($email, $ip);

            // Genérico a propósito: nunca decir si falló el email o la clave.
            Flash::set('error', Trans::t(self::INVALID_CREDENTIALS_KEY));

            return $this->render($request, $response, 'pages/auth/login.twig', [
                'active' => 'login',
                'email'  => $email,
            ]);
        }

        // Login válido: se perdona el historial de fallos de este email + IP.
        Throttle::clear($email, $ip);

        // Rehash silencioso si cambió el algoritmo o el costo.
        if (password_needs_rehash((string) $user->getAttribute('password_hash'), PASSWORD_DEFAULT)) {
            $user->setAttribute('password_hash', password_hash($password, PASSWORD_DEFAULT));
            $user->save();
        }

        Auth::login((int) $user->getKey());
        CsrfTokens::rotate($this->guard);

        $response = $this->redirect($response, '/');

        if (!empty($data['remember'])) {
            $response = $response->withAddedHeader(
                'Set-Cookie',
                RememberMe::cookieHeader(RememberMe::create((int) $user->getKey()))
            );
        }

        return $response;
    }

    public function destroy(Request $request, Response $response): Response
    {
        $id = Auth::id();
        if ($id !== null) {
            RememberMe::clearUser($id);
        }

        Auth::logout();
        Flash::set('info', Trans::t('auth.logged_out'));

        $response = $this->redirect($response, '/login');

        return $response->withAddedHeader('Set-Cookie', RememberMe::cookieHeader(clear: true));
    }
}
```

El login es un form normal (sin HTMX): navega de verdad con 303. Cuatro detalles que importan y son fáciles de hacer mal:

1. **Mensaje genérico** (`Credenciales inválidas.`) + **dummy bcrypt** con email inexistente: ni el texto ni el tiempo delatan si la cuenta existe. El bloqueo por intentos es la excepción y tiene aviso propio (`auth.throttled`): se consulta antes de buscar al usuario y cuenta fallos del par email + IP y de la IP, así que tampoco revela si la cuenta existe.
2. **`session_regenerate_id(true)`** al entrar y salir (vive en `Auth::login/logout`, cap. 8.1): fijación de sesión.
3. **Logout quema todo**: filas remember del usuario + cookie expirada, no solo la sesión.
4. **Rehash silencioso**: si PHP sube el costo default, los hashes viejos migran solos al próximo login.

## 10. Modelos Eloquent (+ User y RememberToken)

`framework/scaffolds/tasks/app/Models/Task.php`:

```php
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Modelo de la entidad `tasks`: qué columnas se escriben y con qué tipo se leen.
 *
 * Capa modelo. Describe la fila y nada más: la tabla la crea la migración
 * `900_create_tasks_table.php`, el controlador escribe a través de este modelo y
 * las vistas reciben sus instancias.
 *
 * La tabla tampoco se declara: Eloquent la deriva del nombre de la clase (`Task`
 * → `tasks`). `$table` se escribe sólo cuando la tabla se aparta de esa
 * convención; el tutorial lo muestra con la suya en español.
 *
 * Para tu entidad, copia el archivo y ajusta `$fillable`, `$casts` y las
 * anotaciones: PHPStan las lee para tipar cada fila. Si el nombre de la tabla no
 * es el plural de la clase, declara `$table`.
 *
 * @property int $id
 * @property string $title
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @method static Task|null find(int|string $id)
 * @method static Task create(array<string, mixed> $attributes = [])
 * @method static \Illuminate\Database\Eloquent\Builder<Task> orderByDesc(string $column)
 */
class Task extends Model
{
    // Asignación en masa: `create()` y `update()` sólo aceptan estas columnas.
    protected $fillable = ['title', 'status', 'completed_at'];

    protected $casts = [
        // Carbon y no string: la vista la formatea con `|localdate('numeric_time')`
        // y el toggle le asigna `Carbon::now()`.
        'completed_at' => 'datetime',
    ];
}
```

`app/Models/User.php` (`password_hash` oculto en serializaciones por las dudas):

```php
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $email
 * @property string $password_hash
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @method static User|null find(int|string $id)
 */
class User extends Model
{
    protected $fillable = ['email', 'password_hash'];

    protected $hidden = ['password_hash'];
}
```

`framework/Auth/RememberToken.php` (infraestructura del remember-me, no modelo de dominio: sin id autoincrement, el selector ES la clave; sin timestamps de Eloquent, la tabla lleva solo `created_at`):

```php
<?php

declare(strict_types=1);

namespace Framework\Auth;

use Illuminate\Database\Eloquent\Model;

/**
 * Fila de `remember_tokens`: un par selector/validator vigente, o el tombstone de
 * uno ya rotado.
 *
 * Es la única tabla que el framework posee y no el dominio. El selector es la
 * clave primaria (string, sin autoincremento) porque es el índice con el que se
 * busca la fila; `rotated_at` marca la que se usó y espera poda. La escribe y la
 * lee solo RememberMe.
 *
 * @property string $selector
 * @property int $user_id
 * @property string $hashed_validator
 * @property int $expires_at
 * @property int|null $rotated_at
 * @method static RememberToken create(array<string, mixed> $attributes = [])
 */
class RememberToken extends Model
{
    protected $table = 'remember_tokens';

    /**
     * Sin `created_at`/`updated_at` de Eloquent: el vencimiento lo llevan
     * `expires_at` y `rotated_at`.
     */
    public $timestamps = false;

    protected $primaryKey = 'selector';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * `create()` de RememberMe asigna en bloque: `fillable` es lo que autoriza esos
     * cinco campos.
     */
    protected $fillable = ['selector', 'user_id', 'hashed_validator', 'expires_at', 'rotated_at'];
}
```

`RememberToken` es la única pieza de persistencia que pertenece al framework y no al dominio: solo la usa `RememberMe`. Por eso vive en `framework/Auth/`. `app/Models/` queda para los modelos de la app (`User` y los de dominio, vengan de un scaffold o no: el `Task` del demo se instala en `app/Models/Task.php`, con el mismo namespace `App\Models`).

## 11. Migraciones con Phinx

`phinx.php` (en la raíz del proyecto). Ojo al `safeLoad()`: con `load()` un clon fresco sin `.env` revienta con "Unable to read any of the environment file(s)" antes de migrar:

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(__DIR__)->safeLoad();

// La app lee DB_DATABASE (config/container.php); las migraciones tienen que
// apuntar al mismo archivo o el esquema y la app terminan en bases distintas.
// Sin la variable se conserva el default historico database/database.sqlite.
$databaseFile = $_ENV['DB_DATABASE'] ?? (getenv('DB_DATABASE') ?: null);
$databaseFile = $databaseFile === '' ? null : $databaseFile;

$migrations = ['%%PHINX_CONFIG_DIR%%/database/migrations'];
$seeds = ['%%PHINX_CONFIG_DIR%%/database/seeds'];

// Los demos son opcionales y se descubren por convención: cada uno aporta su
// subdirectorio en database/migrations/<demo>/ y database/seeds/<demo>/ al
// instalarse. Agregar un demo es crear esos directorios, sin editar este
// archivo. Phinx ordena las migraciones por versión, así que el orden de
// descubrimiento no importa.
foreach (glob(__DIR__ . '/database/migrations/*', GLOB_ONLYDIR) ?: [] as $demoMigrations) {
    $migrations[] = '%%PHINX_CONFIG_DIR%%/database/migrations/' . basename($demoMigrations);
}

foreach (glob(__DIR__ . '/database/seeds/*', GLOB_ONLYDIR) ?: [] as $demoSeeds) {
    $seeds[] = '%%PHINX_CONFIG_DIR%%/database/seeds/' . basename($demoSeeds);
}

return [
    'paths' => [
        'migrations' => $migrations,
        'seeds'      => $seeds,
    ],
    'environments' => [
        'default_environment' => 'development',
        'development' => [
            'adapter' => 'sqlite',
            'name'    => $databaseFile ?? __DIR__ . '/database/database',
            'suffix'  => $databaseFile === null ? '.sqlite' : '',
        ],
    ],
];
```

Crear y correr una migración (SOLO si construyes desde cero: si clonaste el repo, las 5 ya vienen (`001` a `005`) — saltea directo al `migrate`. Crear de más aquí es la causa N.º 1 del error "Duplicate migration" del cap. 21.23):

```bash
composer make:migration CreateTasksTable
```

Completa el archivo que genera `composer make:migration CreateTasksTable` en `database/migrations/`: el número ya viene asignado por el script, no lo elijas a mano (en 32 bits los timestamps de Phinx saturan el entero — regla en 11.1, vale desde la primera migración):

```php
<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateTasksTable extends AbstractMigration
{
    public function change(): void
    {
        $this->table('tasks')
            ->addColumn('title', 'string', ['limit' => 120])
            ->addColumn('done', 'boolean', ['default' => false])
            ->addTimestamps()
            ->create();
    }
}
```

```bash
vendor/bin/phinx migrate
# o: composer migrate
```

El equivalente a `migrate:fresh` de Laravel (con una sola migración, verificado ida y vuelta, y funciona igual en Phinx 0.13):

```bash
vendor/bin/phinx rollback -t 0   # baja todo a down
vendor/bin/phinx status          # verifica: down
vendor/bin/phinx migrate         # vuelve a up
```

**Si tu clon instaló un demo antes de la renumeración**, te quedó su copia con los números viejos en
`database/migrations/<demo>/` (`tasks`, por ejemplo, con `001_`, `004_` y `005_`). Esa copia declara
versiones que hoy usa la app: `phinx migrate` y `composer migrate:fresh` abortan con `Duplicate
migration`, y `composer demo:tasks:remove` tampoco la reconoce, porque compara contra el scaffold
actual. Se sale borrando la copia a mano; reintentar el migrate no cambia nada. El manifiesto sí se
conserva: es lo que después deja reinstalar el demo sin `--force`.

```bash
rm -rf database/migrations/tasks
```

Con la copia afuera, recrea la base (si tiene datos que te importan, respaldala antes con `composer
db:backup`) y siembra el admin. Las credenciales del seed salen de `.env` (`ADMIN_EMAIL` y
`ADMIN_PASSWORD`, como en 11.1):

```bash
rm -f database/database.sqlite database/database.sqlite-wal database/database.sqlite-shm
composer migrate
vendor/bin/phinx seed:run -s DatabaseSeeder
```

`composer migrate:fresh` corre todas las migraciones sobre una SQLite temporal y la borra: sirve para
comprobar que el esquema renumerado aplica limpio, pero **no reemplaza** el paso anterior — mientras la
copia vieja siga en `database/migrations/<demo>/` aborta igual con `Duplicate migration`, y no toca tu
`database/database.sqlite`. Si quieres el demo de vuelta, reinstálalo ya en la banda nueva:
`composer demo:tasks:install` actualiza los archivos instalados. Si te responde que ya hay archivos
instalados —porque perdiste `storage/demo-state/tasks.json`— agregale `-- --force`.

### 11.1 Migraciones de auth y seed del admin

```bash
vendor/bin/phinx create CreateUsersTable
vendor/bin/phinx create CreateRememberTokensTable
```

> **Regla de 32 bits: renombra SIEMPRE lo que genera `create`.** Phinx nombra `YYYYMMDDHHMMSS_algo.php` (14 dígitos, ~2×10¹³) y extrae la versión con `(int)` del prefijo (`Util.php:93`). En 64 bits entra; en 32 bits **satura a `PHP_INT_MAX` (2147483647)** con el warning `The float-string "2026..." is not representable as an int` — y TODAS tus migraciones colapsan a la misma versión: `Duplicate migration` garantizado aunque haya un solo archivo por timestamp. El patrón acepta cualquier dígito inicial (`/^\d+_.../`, sin validar fechas), así que usamos secuenciales de 3 dígitos (ordenan bien hasta 999):
>
> ```bash
> mv database/migrations/20260928185619_create_users_table.php \
>    database/migrations/001_create_users_table.php
> ```
>
> La app numera sin huecos desde `001`: hoy `001_create_users_table.php` hasta `005_add_rotated_at_to_remember_tokens.php`. Los demos viven en bandas reservadas desde `900` (`tasks` 900-909, `notes` 910-919, `contacts` 920-929, `invoices` 930-939), así que el crecimiento de la app nunca abre un hueco en `ls database/migrations/`. En este proyecto el renombrado no es manual: `composer make:migration <Nombre>` genera el archivo ya numerado con el siguiente libre, así que no elijas el número a mano.

`database/migrations/001_create_users_table.php`:

```php
<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateUsersTable extends AbstractMigration
{
    public function change(): void
    {
        $this->table('users')
            ->addColumn('email', 'string', ['limit' => 160])
            ->addColumn('password_hash', 'string', ['limit' => 255])
            ->addIndex(['email'], ['unique' => true])
            ->addTimestamps()
            ->create();
    }
}
```

`database/migrations/002_create_remember_tokens_table.php` (posterior al de users):

```php
<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateRememberTokensTable extends AbstractMigration
{
    public function change(): void
    {
        // Sin id autoincrement: el selector ES la clave (lookup directo).
        // expires_at como entero unix: sin dramas de timezone al comparar.
        $this->table('remember_tokens', ['id' => false, 'primary_key' => ['selector']])
            ->addColumn('selector', 'string', ['limit' => 48])
            ->addColumn('user_id', 'integer')
            ->addColumn('hashed_validator', 'string', ['limit' => 255])
            ->addColumn('expires_at', 'integer')
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
```

Sin registro público, el primer usuario nace por **seed**: en Phinx, migraciones para SCHEMA y seeds para DATOS. Los seeds corren con `seed:run`, quedan registrados y se pueden repetir sin duplicar.

Primero declara el path en `phinx.php`, junto a `migrations` (fragmento):

```php excerpt
return [
    'paths' => [
        'migrations' => '%%PHINX_CONFIG_DIR%%/database/migrations',
        'seeds'      => '%%PHINX_CONFIG_DIR%%/database/seeds',
    ],
```

```bash
vendor/bin/phinx seed:create AdminSeeder
```

Completa `database/seeds/AdminSeeder.php` (el secret sale de entorno real o de `.env` —ojo: Dotenv immutable NO usa `putenv`, así que `.env` llega a `$_ENV` pero nunca a `getenv()`: se miran ambos—; valida con el `Validator` del cap. 12 y nunca imprime la clave; Eloquent sale del bootstrap de la app, igual que en runtime):

```php
<?php

declare(strict_types=1);

use Framework\Validation\Validator;
use App\Models\User;
use Phinx\Seed\AbstractSeed;

/**
 * Admin inicial. Los seeds son para DATOS (las migraciones son para SCHEMA):
 * corren con `seed:run`, quedan registrados y se pueden repetir sin duplicar.
 *
 * El secret sale de entorno real o de `.env` (ojo: Dotenv immutable NO usa
 * putenv, así que `.env` llega a $_ENV pero nunca a getenv: se miran ambos).
 * Nunca de argumentos (visibles en `ps`) ni hardcodeado (viaja en git).
 * Por eso el bootstrap se carga ANTES de leer (Dotenv puebla $_ENV ahí).
 */
final class AdminSeeder extends AbstractSeed
{
    public function run(): void
    {
        require_once __DIR__ . '/../../bootstrap/app.php';

        // $_ENV primero (ahí cae `.env` vía Dotenv), getenv después (entorno
        // real). Con Dotenv immutable el real gana en ambos si está en los dos.
        $email = $_ENV['ADMIN_EMAIL'] ?? getenv('ADMIN_EMAIL') ?: null;
        $password = $_ENV['ADMIN_PASSWORD'] ?? getenv('ADMIN_PASSWORD') ?: null;

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => 'required|email|max:160', 'password' => 'required|min:8|max:72']
        );

        if ($email === null || $validator->fails() || strlen((string) $password) > 72) {
            throw new \RuntimeException(
                'ADMIN_EMAIL y ADMIN_PASSWORD (8+ caracteres, maximo 72 bytes) son obligatorios: ' .
                'ADMIN_EMAIL=x ADMIN_PASSWORD=... vendor/bin/phinx seed:run -s AdminSeeder'
            );
        }

        $reset = filter_var(
            $_ENV['ADMIN_RESET_PASSWORD'] ?? getenv('ADMIN_RESET_PASSWORD') ?: false,
            FILTER_VALIDATE_BOOLEAN
        );

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = User::create([
                'email' => $email,
                'password_hash' => password_hash((string) $password, PASSWORD_DEFAULT),
            ]);
            echo "OK admin {$user->email} (id {$user->id}) creado" . PHP_EOL;
            return;
        }

        if (!$reset) {
            echo "Admin {$user->email} ya existe; no se modifico. " .
                'Usa ADMIN_RESET_PASSWORD=true para forzar el cambio.' . PHP_EOL;
            return;
        }

        $user->password_hash = password_hash((string) $password, PASSWORD_DEFAULT);
        $user->save();
        echo "OK admin {$user->email} (id {$user->id}) password reseteada" . PHP_EOL;
    }
}
```

Uso — vía `.env` (recomendado: descomenta `ADMIN_EMAIL`/`ADMIN_PASSWORD` en tu `.env`; no pasan por history ni `ps`):

```bash
vendor/bin/phinx seed:run -s AdminSeeder
# OK admin dev@ejemplo.com (id 1)
```

Orden obligatorio: **primero `composer migrate` (tablas), después el seed**. Sin tablas verás `no such table: users` — no es un bug del seed, es orden de ejecución. Y si el seed aborta con el mensaje de uso, te falta alguna de las dos variables (o la clave tiene menos de 8).

O inline (el entorno real gana si están ambos; ojo que en bash SÍ queda en el history):

```bash
ADMIN_EMAIL=dev@ejemplo.com ADMIN_PASSWORD=una-clave-larga vendor/bin/phinx seed:run -s AdminSeeder
```

### 11.2 DatabaseSeeder: sembrar otros datos

Phinx no trae el `$this->call()` de Laravel: `seed:run` pelado ejecuta todo el directorio en orden de `glob` (~alfabético, sin garantía contractual) y `-s` corre uno solo. El orden explícito vive entonces en un orquestador propio, y cada seeder DEBE ser idempotente (porque nada impide correrlos sueltos).

`database/seeds/DatabaseSeeder.php`:

```php
<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * Orquestador estilo DatabaseSeeder de Laravel. Phinx no trae $this->call():
 * `seed:run` pelado ejecuta todo el directorio en orden de glob, así que el
 * orden explícito vive aquí. Cada seeder DEBE ser idempotente (updateOrCreate
 * o guardas), porque nada impide correrlos sueltos con -s.
 *
 * Uso: vendor/bin/phinx seed:run -s DatabaseSeeder
 */
final class DatabaseSeeder extends AbstractSeed
{
    public function run(): void
    {
        require_once __DIR__ . '/AdminSeeder.php';

        // El demo es opcional: solo se siembra si su scaffold está instalado.
        $seeds = [AdminSeeder::class];
        $taskSeeder = __DIR__ . '/tasks/TaskSeeder.php';
        if (is_file($taskSeeder)) {
            require_once $taskSeeder;
            $seeds[] = TaskSeeder::class;
        }

        $contactSeeder = __DIR__ . '/contacts/ContactSeeder.php';
        if (is_file($contactSeeder)) {
            require_once $contactSeeder;
            $seeds[] = ContactSeeder::class;
        }

        $noteSeeder = __DIR__ . '/notes/NoteSeeder.php';
        if (is_file($noteSeeder)) {
            require_once $noteSeeder;
            $seeds[] = NoteSeeder::class;
        }

        foreach ($seeds as $class) {
            (new $class())->setAdapter($this->getAdapter())->run();
        }
    }
}
```

`framework/scaffolds/tasks/database/seeds/tasks/TaskSeeder.php` (100 tareas demo; el guard la hace idempotente):

```php
<?php

declare(strict_types=1);

use App\Models\Task;
use Phinx\Seed\AbstractSeed;

/**
 * Siembra 100 tareas demo para desarrollo.
 *
 * Capa seeder (Phinx): datos, no esquema. La tabla la crea la migración y el demo
 * lo ejecuta al instalarse. Es idempotente: si ya hay filas no toca nada, así que
 * re-ejecutarlo no duplica.
 *
 * Para tu entidad, copia el archivo, cambia el modelo y el texto de las filas.
 */
final class TaskSeeder extends AbstractSeed
{
    public function run(): void
    {
        // Phinx ejecuta el seeder fuera de la app: sin este require no hay
        // Eloquent ni configuración cargada.
        require_once __DIR__ . '/../../../bootstrap/app.php';

        if (Task::query()->exists()) {
            echo "TaskSeeder: ya hay tareas, no se toca nada." . PHP_EOL;
            return;
        }

        // 100 filas: con 10 por página el listado ya muestra paginación.
        for ($index = 1; $index <= 100; $index++) {
            Task::create(['title' => "Tarea demo {$index}"]);
        }

        echo "TaskSeeder: 100 tareas demo." . PHP_EOL;
    }
}
```

```bash
ADMIN_EMAIL=... ADMIN_PASSWORD=... vendor/bin/phinx seed:run -s DatabaseSeeder
# OK admin ... (id 1)
# TaskSeeder: 100 tareas demo.
# All Done.
```

¿Otros datos mañana? Nuevo seeder con guard, una línea en `SEEDS`, listo. Regla: ningún seeder duplica en re-ejecución, nunca.

`framework/scaffolds/tasks/database/seeds/tasks/DemoTasksSeeder.php` (compatibilidad y ejecución puntual: `TaskSeeder` ya crea las 100 al instalar el demo; este seeder sigue siendo idempotente por título y sirve para bases existentes):

```php
<?php

declare(strict_types=1);

use App\Models\Task;
use Phinx\Seed\AbstractSeed;

/**
 * Siembra las mismas 100 tareas demo, para bases que ya existen.
 *
 * Capa seeder. `TaskSeeder` corre al instalar el demo; este archivo sirve para
 * ejecutarlo a mano sobre una base que ya tenía las tareas. No corta cuando hay
 * filas: `firstOrCreate` hace que cada corrida agregue sólo lo que falta.
 *
 * Para tu entidad, la lección es la clave de idempotencia: re-ejecutar no duplica.
 */
final class DemoTasksSeeder extends AbstractSeed
{
    public function run(): void
    {
        require_once __DIR__ . '/../../../bootstrap/app.php';

        $created = 0;
        for ($i = 1; $i <= 100; $i++) {
            // `wasRecentlyCreated` sólo es true en la fila que se acaba de crear:
            // así el total impreso ignora las que ya estaban.
            if (Task::firstOrCreate(['title' => "Tarea demo {$i}"])->wasRecentlyCreated) {
                $created++;
            }
        }

        echo "DemoTasksSeeder: {$created} nuevas (100 esperadas en base vacía)." . PHP_EOL;
    }
}
```

```bash
vendor/bin/phinx seed:run -s DemoTasksSeeder
# DemoTasksSeeder: 100 nuevas (100 esperadas en base vacía).
```

> **Por qué el seed NO trae credenciales hardcodeadas** (ni `admin@admin.dev/123456` ni ninguna otra): una migración o un script con clave viaja en git, y una clave en git es una clave publicada — `123456` es literalmente la primera que prueban los bots contra cualquier login expuesto. Además nuestro propio `Validator` exige 8+ caracteres y la regla vale en todos lados, incluido aquí. El flujo es: secret por entorno, validado, hasheado con bcrypt, nunca impreso. Para tu primer acceso en Termux usa el comando de arriba con una clave larga que solo tú sepas.

## 12. Validación estilo Laravel sobre respect/validation

`framework/Validation/Validator.php` — te da la sintaxis `'campo' => 'required|max:120'` de Laravel, corriendo por debajo sobre `respect/validation`:

```php
<?php

declare(strict_types=1);

namespace Framework\Validation;

use Framework\I18n\Trans;
use InvalidArgumentException;
use Respect\Validation\ChainedValidator;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as V;

/**
 * Valida un array de datos contra reglas escritas como texto
 * (`'campo' => 'required|max:120'`).
 *
 * Traduce cada regla a un validador de respect/validation y a su mensaje, y
 * corta en el primer fallo de cada campo: un campo inválido produce un solo
 * mensaje, el de la primera regla que falló. Los mensajes salen de
 * `lang/<locale>.php` por `Trans::t()`, así que el idioma es el de la petición
 * (lo fija `LocaleMiddleware` antes de que el controlador valide), no uno fijo.
 * `max`/`min` usan parámetros con nombre (`%max%`, `%min%`) para que cada
 * idioma arme la frase como le corresponde. Los controladores la usan antes de
 * tocar la base y las vistas reciben el mapa `campo => mensaje`.
 */
class Validator
{
    /** @var array<string, string> campo => mensaje, uno solo por campo. */
    private array $errors = [];

    /**
     * Construye el validador y corre todas las reglas de una vez.
     *
     * Es el único camino de construcción y no hay setters: un validador ya
     * ejecutado solo se consulta.
     *
     * @param array<string, mixed>  $data
     * @param array<string, string> $rules
     */
    public static function make(array $data, array $rules): self
    {
        $instance = new self();
        $instance->run($data, $rules);
        return $instance;
    }

    /**
     * Recorre los campos en el orden declarado y deja un mensaje por cada uno que
     * falle; el orden del mapa resultante es el del template.
     *
     * @param array<string, mixed>  $data
     * @param array<string, string> $rules
     */
    private function run(array $data, array $rules): void
    {
        foreach ($rules as $key => $ruleString) {
            $field = (string) $key;
            $value = $data[$field] ?? null;

            // Todas las reglas del campo se resuelven antes de evaluar la
            // primera: una regla mal escrita tiene que explotar siempre, aunque
            // otra del mismo campo ya haya fallado y nunca se llegue a ella.
            $resolved = [];
            foreach (explode('|', (string) $ruleString) as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);

                $resolved[] = $this->rule($name, $param, $field, (string) $ruleString);
            }

            foreach ($resolved as [$chain, $message]) {
                try {
                    $chain->assert($value);
                    continue;
                } catch (ValidationException) {
                    // Primera regla que falla, y único mensaje del campo. Seguir
                    // evaluando solo cambiaría el texto del aviso y dejaría que el
                    // orden interno de Respect elija el mensaje en vez del orden de
                    // las reglas escritas en el template.
                    $this->errors[$field] = $message;
                    break;
                }
            }
        }
    }

    /**
     * Traduce una regla del texto a su validador y su mensaje.
     *
     * Validador y mensaje salen del mismo `match` para que no puedan describir
     * cosas distintas. `required` es `notEmpty()` (los espacios cuentan como
     * vacío), `max` y `min` son `length()` (caracteres, no bytes) y `numeric` va
     * por `numericVal()`, que es el nombre que existe en Respect.
     *
     * El mensaje se traduce en el momento de validar y no al construir el
     * validador: el traductor es del request, y una regla resuelta con el idioma
     * de la petición anterior es exactamente el error que este archivo cometía
     * con el castellano fijo.
     *
     * @return array{0: ChainedValidator, 1: string}
     */
    private function rule(string $name, ?string $param, string $field, string $ruleString): array
    {
        // `max`/`min` son las únicas con parámetro: se lee una vez y lo usan el
        // validador y el mensaje, así no pueden discrepar.
        $limit = in_array($name, ['max', 'min'], true)
            ? $this->lengthParam($name, $param, $field, $ruleString)
            : null;

        return match ($name) {
            'required' => [V::notEmpty(), Trans::t('validation.required')],
            'string'   => [V::stringType(), Trans::t('validation.string')],
            'email'    => [V::email(), Trans::t('validation.email')],
            'numeric'  => [V::numericVal(), Trans::t('validation.numeric')],
            'max'      => [V::length(null, (int) $limit), Trans::t('validation.max', ['%max%' => (int) $limit])],
            'min'      => [V::length((int) $limit, null), Trans::t('validation.min', ['%min%' => (int) $limit])],
            // El string completo viaja en el mensaje: es el dato que hace
            // falta para encontrar el template roto.
            default    => throw new InvalidArgumentException(sprintf(
                'Unknown validation rule "%s" for field "%s" in "%s".',
                $name,
                $field,
                $ruleString
            )),
        };
    }

    /**
     * Lee el número de `max`/`min` una sola vez, para que el validador y el
     * mensaje no puedan discrepar, y rechaza el template roto con una excepción.
     *
     * Un parámetro que no es un entero positivo no es un dato del usuario: sin
     * este chequeo, `(int) null` daría `length(0)` y el campo no pasaría nunca sin
     * decir por qué.
     */
    private function lengthParam(string $name, ?string $param, string $field, string $ruleString): int
    {
        if ($param === null || !ctype_digit($param)) {
            throw new InvalidArgumentException(sprintf(
                'Validation rule "%s" for field "%s" needs a numeric parameter in "%s".',
                $name,
                $field,
                $ruleString
            ));
        }

        return (int) $param;
    }

    /**
     * ¿Quedó algún campo inválido? Es lo que consulta el controlador antes de tocar
     * la base.
     */
    public function fails(): bool
    {
        return count($this->errors) > 0;
    }

    /**
     * Mapa `campo => mensaje` con un solo mensaje por campo; vacío si todo pasó.
     *
     * @return array<string, string> campo => mensaje.
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Primer mensaje del mapa, en el orden en que se declararon los campos.
     *
     * Lo usa el flash de un formulario que no tiene lugar para errores por campo.
     */
    public function firstError(): ?string
    {
        foreach ($this->errors as $message) {
            return $message;
        }
        return null;
    }
}
```

Suma reglas al `match` a medida que las necesites (`alpha`, `date`, `in:`, etc.) — cada una es una línea nueva mapeando a un método de `respect/validation`.

> **Por qué `required` mapea a `notEmpty()` y no a `notOptional()`.** Los dos suenan
> igual y se comportan distinto en un solo caso, pero ese caso es justamente el que
> importa en un formulario.
>
> - `NotEmpty::validate()` **trimea primero** y después chequea `!empty()`. O sea
>   que rechaza `null`, rechaza `''` y también rechaza `"   "` (solo espacios).
> - `NotOptional::validate()` chequea `isUndefined()`, que es `in_array($v, [null, ''], true)`.
>   Rechaza `null` y `''`, pero **deja pasar `"   "`**.
>
> Lo que quieres es el comportamiento de `required` de Laravel, y Laravel trimea
> antes de decidir: un campo con solo espacios **no pasa**. Por eso `notEmpty()`.
> Con `notOptional()` mandarías `"   "` a la base de datos como si fuera contenido.

## 13. CSRF en formularios Twig

`resources/views/components/form/csrf.twig` (parcial reusable):

```twig
<input type="hidden" name="{{ csrf_name_key }}" value="{{ csrf_name }}">
<input type="hidden" name="{{ csrf_value_key }}" value="{{ csrf_value }}">
```

Se incluye en cualquier formulario con `{% include 'components/form/csrf.twig' %}`, siempre que el controlador le haya pasado esas cuatro variables a la vista (como hace `Controller::csrf()` arriba). Dos piezas primitivas viven en `components/ui/`, documentadas en el cap. 15: `logo.twig` (marca) e `icon.twig` (iconos compartidos sidebar/header).

`public/index.php`:

```php
<?php

declare(strict_types=1);

// Los warnings/notices no se imprimen en HTML: filtran rutas absolutas y pueden
// romper la sesión o el stream de una respuesta. Van al log, no al navegador.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// El SAPI agrega X-Powered-By aunque la respuesta sea PSR-7. Quitarlo no cambia
// el comportamiento y reduce la huella del stack.
header_remove('X-Powered-By');

$app = require __DIR__ . '/../bootstrap/app.php';
$app->run();
```

## 14. Frontend: assets vendorizados + SRI (nada de CDN en runtime)

Cambio grande respecto a la primera versión de esta guía: **la app no carga nada de ningún CDN**. Los 4 assets viven en `public/assets/` (que SÍ va a git) y el layout los sirve locales con `integrity`. Sin internet la app funciona igual; con internet, ningún publish de un mantenedor te cambia el runtime sin deploy.

> Por qué versiones pineadas con SRI, igual que antes: una URL flotante (`@4`, `@2`, `@3`) significa que el día que el mantenedor publique algo nuevo, tu app ejecuta código distinto sin que toques nada. `integrity` SHA-384 le dice al navegador: si un solo byte no coincide, **no lo ejecuta**.

### 14.1 Descargar y verificar (solo al bumpear versiones)

En un clon fresco NO hace falta: los assets ya vienen commiteados. Estos comandos son para cuando quieras actualizar una versión:

```bash
mkdir -p public/assets
curl -sL "https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4.3.3/dist/index.global.js" -o public/assets/tailwind-browser-4.3.3.js
curl -sL "https://unpkg.com/htmx.org@2.0.11/dist/htmx.min.js" -o public/assets/htmx-2.0.11.min.js
curl -sL "https://cdn.jsdelivr.net/npm/alpinejs@3.17.4/dist/cdn.min.js" -o public/assets/alpine-3.17.4.min.js
curl -sL "https://cdn.jsdelivr.net/npm/daisyui@5.7.46/daisyui.css" -o public/assets/daisyui-5.7.46.css
ls -la public/assets/
```

Verifica los hashes con PHP (a propósito sin `openssl`: en Termux PHP siempre está, el CLI de openssl no necesariamente):

```bash
php -r '$f=$argv[1]; echo "sha384-".base64_encode(hash_file("sha384",$f,true)),PHP_EOL;' public/assets/htmx-2.0.11.min.js
```

Tabla de versiones pineadas con sus SRI verificados (los bytes sirven idénticos desde el origen de cada asset):

| Asset | Versión | SRI |
|---|---|---|
| Tailwind browser | 4.3.3 | `sha384-2ql948lIdLcGEE0/qxNiudyTjgauA3RDJERu5xW75kFCvSl5a9odyQYCb6tEjnmB` |
| htmx | 2.0.11 | `sha384-2OatzQy1H+Zd/IIrjr1TcuDGqLXeHhbooAyJY1KdQMKnr4LZ22k31GBLdYKHmVjg` |
| Alpine.js | 3.17.4 | `sha384-5/joNqFnRyVWzXp99bHot6RHG+EksGp+USSgZwPar7T9SD9PKKER37n/8bXBAZGd` |
| daisyUI | 5.7.46 | `sha384-bbGkD3MAh/9AO9eBt/6ReKyGTu78VjNCrlo1uLqxHFOrFr8lRuS4H0sC04ucGill` |

El costo es que bumpear versiones es manual. Es intencional: actualizar el runtime es tu decisión, no la de un CDN. Y acuérdate del `.gitattributes`: sin `public/assets/* binary`, un checkout en Windows reescribe los `.js` a CRLF y el SRI falla en silencio (cap. 5).

### 14.2 daisyUI 5 as-is: reglas del juego

daisyUI entra como **CSS precompilado**, igual que cualquier asset: clases listas (`btn`, `card`, `menu`, `alert`, `drawer`...) + 35 temas. Tres reglas que no se negocian en este stack:

1. **Nada de utilities `dark:`**: el tema lo gobierna el atributo `data-theme` en `<html>` (`light`/`dark` por defecto, sin personalizar). Los colores semánticos (`bg-base-100`, `text-error`, `btn-primary`...) se adaptan solos.
2. **Nada de JS de terceros**: el comportamiento es Alpine o nada. El JS de otras librerías bindea en `DOMContentLoaded` y no ve el contenido que HTMX trae por swap — es el mismo motivo por el que el toast CSRF es Alpine (cap. 15).
3. **Nada de variantes `is-drawer-*`**: el ejemplo plegable de la doc de daisyUI usa `is-drawer-open:`/`is-drawer-close:`, y esas variantes **no existen en el CSS linkeado** (verificado: cero ocurrencias en `daisyui-5.7.46.css` — necesitan el compilador con daisyUI registrado como plugin). Con CSS linkeado serían clases muertas que *parecen* funcionar. El collapse de esta guía va con Alpine + utilities estándar, que el browser build sí compila al vuelo.

Como referencia, la CDN browser de Tailwind sigue siendo "solo desarrollo" según su propia doc — para tu app personal en tu teléfono ese trade-off es razonable. Si algún día quieres CSS estático compilado sin Node, existe el CLI standalone de Tailwind, aunque probablemente necesite la capa glibc de Termux (`pkg install glibc-repo glibc`).

## 15. Shell de la app: sidebar, header, temas y footer

Ahora es una composición: el sidebar, la barra superior, los avisos y el footer viven en `resources/views/layouts/parts/`, con sus nombres `head`, `sidebar`, `topbar`, `toasts`, `footer` e `ink-tokens`. Están todos en el repo, en esa carpeta: esta guía no los transcribe, los referencia por ruta.

El layout que los integra, completo, es `resources/views/layouts/app.twig`:

```twig
<!DOCTYPE html>
<html lang="{{ app_locale }}" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{% block title %}{{ t('app.name') }}{% endblock %}</title>

    {# Favicon, pre-pintado de tema y assets vendorizados: ver el partial. #}
    {% include 'layouts/parts/head.twig' with { with_sidebar: true, with_htmx: true, with_alpine: true } %}

    <style>
        [x-cloak] { display: none !important; }

        /* Placeholder al 70 % de base-content. daisyUI y el preflight de
           Tailwind lo dejan al 50 %, que sobre base-100 claro mide 3.38:1 y
           queda bajo el piso de 4.5:1 del sistema; al 70 % mide 6.54:1 (la
           misma cuenta de "Atenuar" en DESIGN.md) y sigue leyéndose como
           texto de ejemplo. Se califica con el elemento (input/textarea)
           porque un `::placeholder` suelto pierde contra ese preflight, que
           el browser build inyecta DESPUÉS de este <style>. */
        input::placeholder,
        textarea::placeholder {
            color: color-mix(in oklab, var(--color-base-content) 70%, transparent);
            opacity: 1;
        }
        {# Pre-pintado del sidebar plegado (ver script de arriba): sin esto el
           primer paint sale expandido y Alpine lo colapsa animado.
           Solo desktop (min-width lg): en móvil el sidebar es overlay y este
           estado no aplica. Los valores espejan las clases de Alpine (w-16,
           labels ocultos) para que al iniciar no haya ningún cambio que animar. #}
        @media (min-width: 1024px) {
            html[data-sidebar-mini] #sidebar { width: 4rem; }
            html[data-sidebar-mini] #sidebar .sidebar-head { justify-content: center; padding-left: .5rem; padding-right: .5rem; }
            html[data-sidebar-mini] #sidebar .sidebar-label { display: none; }
            html[data-sidebar-mini] #collapse-btn svg { transform: rotate(180deg); }
        }

        {% include 'layouts/parts/ink-tokens.twig' %}
        :root {
            --ink-pending: oklch(48% .006 285.885); /* 6.55:1 */
        }
        [data-theme="dark"] {
            --ink-pending: color-mix(in oklab, var(--color-base-content) 60%, transparent);
            /* Telón del modal: más denso que el 40 % de daisyUI, que sobre una
               página ya oscura casi no se distingue. */
            --modal-scrim: oklch(0% 0 0/.6);
        }
        .icon-pending { color: var(--ink-pending); }

        /* Paginación: mismo contrato visual que el footer de Tabulator. */
        .pagination-footer {
            margin-top: 1rem;
            background: var(--color-base-200);
            padding: .5rem .75rem;
        }
        .pagination-counter {
            font-size: .8125rem;
            line-height: 1.5;
            opacity: .75;
        }
        .pagination-label {
            color: color-mix(in oklab, var(--color-base-content) 75%, transparent);
            font-size: .875rem;
            font-weight: 700;
            line-height: 1.5;
        }
        .pagination-select {
            height: 2rem;
            padding: 0 .5rem;
            border: .8px solid var(--color-base-300);
            border-radius: var(--radius-field);
            background: var(--color-base-100);
            color: var(--color-base-content);
            font-size: .875rem;
            font-weight: 700;
            line-height: 1.5;
        }
        .pagination-control {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2rem;
            height: 2rem;
            margin: 0 2px;
            padding: 0 .5rem;
            border: .8px solid var(--color-base-300);
            border-radius: var(--radius-field);
            background: var(--color-base-100);
            color: var(--color-base-content);
            font-size: .875rem;
            font-weight: 700;
            line-height: 1.5;
            text-decoration: none;
            cursor: pointer;
            transition: background-color .15s ease, border-color .15s ease, color .15s ease;
        }
        .pagination-control:not(:disabled):not(.pagination-control--disabled):not(.pagination-control--active):hover {
            background: var(--color-base-300);
        }
        .pagination-control:focus-visible {
            outline: 2px solid var(--color-primary);
            outline-offset: 2px;
        }
        .pagination-control--square {
            min-width: 2rem;
            padding: 0;
        }
        .pagination-control--active {
            border-color: var(--color-primary);
            background: var(--color-primary);
            color: var(--color-primary-content);
            cursor: default;
        }
        .pagination-control--disabled,
        .pagination-control:disabled {
            cursor: not-allowed;
            opacity: .4;
        }

        /* `menu-active` de daisyUI usa `neutral`: en claro eso pinta la página
           activa como un bloque casi negro, más pesado que cualquier otro
           elemento de la pantalla. Se cambia por un tinte suave del propio
           texto, que funciona igual en los dos temas y conserva el contraste
           (el color del texto sigue siendo base-content). */
        .menu .menu-active {
            background-color: color-mix(in oklab, var(--color-base-content) 12%, transparent);
            color: var(--color-base-content);
        }

        /* Capa del modal de borrado en tema oscuro. El telón de daisyUI (40 %
           negro) apenas se distingue sobre una página que ya es oscura, y la
           sombra de `.modal-box` desaparece sobre base-200: el diálogo se
           leía como parte del fondo. Se sube solo la densidad del telón
           (`--modal-scrim`) y el box gana un hairline de tinta: la separación
           pasa a venir del contraste y no de la sombra. En claro no se toca,
           donde la sombra sí funciona. */
        [data-theme="dark"] .modal[open] {
            background-color: var(--modal-scrim);
        }
        [data-theme="dark"] .modal-box {
            border: 1px solid color-mix(in oklab, var(--color-base-content) 20%, transparent);
        }

        /* Salto al contenido (WCAG 2.4.1). Fuera de pantalla por posición y no
           con `display`/`visibility`: un elemento con display:none no recibe el
           foco de la primera tabulación, que es justo lo que este enlace tiene
           que hacer. `sr-only` de Tailwind haría lo mismo, pero depende de que
           el JIT lo compile; esto es determinista y no agrega una clase al
           guard. */
        .skip-link {
            position: absolute;
            left: -9999px;
            top: 0;
            z-index: 60;          /* sobre header (z-20), sidebar (z-40) y avisos (z-50) */
        }
        .skip-link:focus {
            left: .5rem;
            top: .5rem;
            padding: .5rem 1rem;
            border-radius: .5rem;
            background: var(--color-primary);
            color: var(--color-primary-content);
        }

        /* ── Avisos flotantes ────────────────────────────────────────────
           Posición: abajo a la derecha del área de contenido. El host sigue
           replicando la geometría de la columna (en desktop el sidebar es
           `static`, así que un `fixed` contra el viewport no cae donde uno
           espera) y el stack adentro repite el padding de <main>: el borde
           derecho de cada toast queda sobre el del contenido.
           Anclado ABAJO y no arriba: pegado al título tapaba el formulario de
           alta y su botón, que es justo lo que el usuario está por usar cuando
           llega el aviso.
           La pila crece hacia ARRIBA (`column-reverse`): el aviso nuevo entra
           encima del anterior y el bloque se expande hacia el título, nunca
           hacia el borde inferior de la pantalla. En móvil el mismo criterio,
           con 1rem de margen. */
        /* En móvil también tiene que librar el footer (h-12). */
        .toast-host {
            position: fixed;
            z-index: 50;          /* sobre header sticky (z-20) y sidebar (z-40) */
            inset-inline: 0;
            bottom: 3.5rem;       /* = footer h-12 + 8px */
            padding-inline: 1rem;
            pointer-events: none; /* el hueco alrededor no bloquea clicks */
        }
        .toast-stack {
            display: flex;
            /* El último del DOM es el más nuevo y queda arriba: la pila crece
               hacia el título y el aviso recién llegado es el primero que se
               lee. El ancla inferior la da `bottom` en el host. */
            flex-direction: column-reverse;
            align-items: flex-end;
            gap: .5rem;
            width: 100%;
        }
        @media (min-width: 1024px) {
            .toast-host {
                inset-inline-start: 16rem;                 /* sidebar expandido (w-64) */
                top: auto;
                bottom: 4rem;                              /* = footer h-12 + 16px */
                padding-inline: 0;
                transition: inset-inline-start 200ms;      /* sigue el plegado del sidebar */
            }
            html[data-sidebar-mini] .toast-host { inset-inline-start: 4rem; } /* plegado (w-16) */
            .toast-stack { padding-inline: 1.5rem; }       /* = lg:p-6 de <main> */
        }

        /* Tarjeta propia en vez de `.alert` de daisyUI: el alert fija radio,
           padding y sombra, y aquí lo que se busca es acento lateral + barra de
           vida. El color sale de los tokens del tema activo, así que el
           claro/oscuro sigue sin una sola utility `dark:`. */
        .toast-card {
            /* El acento del aviso usa las mismas tintas que los iconos de fila.
               Con los semánticos crudos el icono del toast daba 1.75:1
               (success), 2.45:1 (error) y 2.10:1 (info) contra su propio
               fondo: bajo el 3:1 de un objeto gráfico. Eran dos sistemas de
               tinta en el mismo archivo, y este era el que se había quedado
               atrás. Con las tintas: 3.89 / 4.26 / ~4.9:1. */
            --toast-accent: var(--ink-info);
            position: relative;
            overflow: hidden;                        /* recorta acento y barra */
            /* Borde completo aquí y no con `border border-base-300` en el HTML:
               el CSS del browser build de Tailwind se inyecta después de este
               <style>, y su shorthand `border-width: 1px` pisaría el acento de
               3px (misma especificidad, más tarde en la cascada). */
            border: 1px solid var(--color-base-300);
            border-inline-start: 3px solid var(--toast-accent);
            pointer-events: auto;                    /* sí se puede usar el botón cerrar */
        }
        .toast-card[data-type="success"] { --toast-accent: var(--ink-success); }
        .toast-card[data-type="error"]   { --toast-accent: var(--ink-error); }
        .toast-icon {
            color: var(--toast-accent);
            background: color-mix(in oklab, var(--toast-accent) 15%, transparent);
        }

        /* La barra ES el temporizador: al terminar la animación se retira el
           toast (`@animationend`), sin setTimeout que pueda desincronizarse o
           congelarse con la pestaña en segundo plano. Si quieres otra duración,
           se cambia este `5s` y nada más. `paused` al pasar el mouse: no lo
           borres mientras lo estás leyendo. */
        .toast-progress {
            position: absolute;
            bottom: 0;
            left: 0;
            height: 2px;
            width: 100%;
            background: var(--toast-accent);
            transform-origin: left center;
            animation: toast-countdown 5s linear forwards;
        }
        .toast-card:hover .toast-progress { animation-play-state: paused; }
        @keyframes toast-countdown {
            from { transform: scaleX(1); }
            to   { transform: scaleX(0); }
        }
        @keyframes toast-fade {
            from { opacity: 1; }
            to   { opacity: 0; }
        }
        /* Con "reducir movimiento" la barra no se mueve, pero la animación
           sigue existiendo como fade: animationend es lo que retira el nodo,
           y apagarla del todo dejaría el toast pegado para siempre. */
        @media (prefers-reduced-motion: reduce) {
            .toast-progress { animation-name: toast-fade; }

            /* S10: el resto de las transiciones también se apaga. Es una regla
               por ELEMENTO y con `!important` porque los `x-transition` de
               Alpine se aplican como clases e inline SOBRE el nodo que se
               mueve: un selector normal perdería contra el inline, y apuntar
               a Alpine ("anula las transiciones") no es algo que su API
               exponga. `transition` no toca `animation`, así que la barra del
               toast sigue corriendo como fade (regla de arriba). */
            #sidebar,        /* plegado (w-64/w-16) y entrada del overlay móvil */
            .toast-host,     /* acompaña el plegado del sidebar */
            .toast-card {    /* x-transition enter/leave del toast */
                transition: none !important;
            }
        }
    </style>

    {# CSS de un módulo opcional. El layout no define reglas de ningún demo:
       cuando el demo se desinstala, aquí no queda nada huérfano. El módulo trae
       las suyas en este bloque, que sólo se renderiza en sus páginas. #}
    {% block styles %}{% endblock %}

    {% block head %}{% endblock %}
</head>
<body class="bg-base-200 text-base-content">
{# Primer elemento tabulable de la pagina. Sin esto, con teclado hay que atravesar
   hamburguesa, plegado, breadcrumb y toggle de tema en cada pagina antes de
   llegar al contenido. #}
<a href="#contenido" class="skip-link">{{ t('layout.skip_to_content') }}</a>
{# Shell de la app: sidebar plegable + header + contenido + footer.
   El collapse lo gobierna Alpine con utilities estándar (w-16/w-64,
   translate-x, hidden): el browser build las compila al vuelo, incluso
   cuando Alpine las alterna. Deliberadamente NO se usa el drawer de
   daisyUI: su ejemplo plegable depende de las variantes is-drawer-open: /
   is-drawer-close:, que no existen en el CSS linkeado (verificado: cero
   ocurrencias en daisyui-5.7.46.css) y quedarían como clases muertas.
   El tema claro/oscuro lo gobierna data-theme: cero utilities dark:.
   `Escape` cierra el drawer SOLO por debajo de lg: en desktop el sidebar no
   es un overlay (`sidebarOpen` arranca en true) y apagarlo ahi lo dejaria con
   `inert` —enlaces y «Salir» muertos— por una tecla apretada para cerrar un
   tooltip o un modal. La guarda es la misma condicion con la que shell()
   inicializa el estado. #}
<div x-data="shell()" @keydown.escape.window="window.innerWidth < 1024 && (sidebarOpen = false)" class="flex min-h-screen">
    {# Backdrop solo móvil: en desktop el sidebar empuja el contenido. #}
    <div x-cloak x-show="sidebarOpen" @click="sidebarOpen = false"
         class="fixed inset-0 z-30 bg-black/50 lg:hidden"></div>

    {% block sidebar %}
        {% include 'layouts/parts/sidebar.twig' %}
    {% endblock %}

    <div class="flex min-w-0 flex-1 flex-col">
        {% block header %}
            {% include 'layouts/parts/topbar.twig' %}
        {% endblock %}

        {% block toasts %}
            {% include 'layouts/parts/toasts.twig' %}
        {% endblock %}

        <main id="contenido" class="w-full flex-1 p-4 lg:p-6">
            {# El flash no se pinta acá: cada pantalla lo renderiza en su región
               o viaja en HX-Trigger-After-Swap. #}
            {% block content %}{% endblock %}
        </main>

        {% block footer %}
            {% include 'layouts/parts/footer.twig' %}
        {% endblock %}
    </div>
</div>

<script>
// R1 del sidebar: Alpine entra con `defer`, así que entre el parseo y su
// arranque el sidebar fuera de pantalla de móvil todavía se alcanza con Tab.
// `x-bind:inert` no puede tapar esa ventana: corre exactamente cuando Alpine
// inicializa, que es lo que llega tarde. Se aplica aquí, durante el parseo
// (antes del script diferido), el mismo valor inicial que calcula shell():
// sidebarOpen = window.innerWidth >= 1024. Alpine lo mantiene después.
// Sólo móvil: en desktop el sidebar es una columna visible y `inert` la
// dejaría muerta (sin foco ni clicks) hasta que Alpine la corrigiera.
if (window.innerWidth < 1024) {
    const el = document.getElementById('sidebar');
    if (el) {
        el.setAttribute('inert', '');
    }
}

function shell() {
    return {
        theme: document.documentElement.dataset.theme || 'light',
        sidebarOpen: window.innerWidth >= 1024,
        sidebarMini: document.documentElement.hasAttribute('data-sidebar-mini'),
        init() {
            this.$watch('theme', v => {
                document.documentElement.dataset.theme = v;
                localStorage.setItem('theme', v);
            });
            this.$watch('sidebarMini', v => {
                localStorage.setItem('sidebarMini', v ? '1' : '0');
                v ? document.documentElement.setAttribute('data-sidebar-mini', '')
                  : document.documentElement.removeAttribute('data-sidebar-mini');
            });

            // R2 del sidebar: `sidebarOpen` nace leyendo el ancho UNA vez. Sin
            // este observador, achicar o estirar la ventana dejaba el estado
            // pegado al ancho de la carga: al pasar a escritorio el `<aside>`
            // se ve (lg:translate-x-0 le gana el cascade) pero conserva
            // `inert` de móvil, así que enlaces y «Salir» quedaban sin foco y
            // sin click, y no había control que los recuperara porque el
            // hamburguesa es lg:hidden. Al revés, en móvil el drawer quedaba
            // abierto tapando el contenido. El breakpoint es el mismo del
            // pre-pintado de arriba y el de la guarda de Escape: uno solo.
            const lg = matchMedia('(min-width: 1024px)');
            lg.addEventListener('change', e => { this.sidebarOpen = e.matches; });
        },
        toggleMini() { this.sidebarMini = !this.sidebarMini; }
    };
}

/**
 * Pila de avisos flotantes. Vive fuera de #tareas-panel (en el layout), así
 * que sobrevive a los swaps de htmx; el estado es un array de Alpine, no DOM.
 * La vida de cada toast la lleva la barra de progreso (CSS + animationend),
 * no un setTimeout: ver `.toast-progress` en el <style> del layout.
 */
function toastStack() {
    return {
        items: [],
        seq: 0,
        // Tope de 3: en un teléfono, cinco acciones seguidas no pueden tapar
        // media pantalla. Los más viejos salen primero.
        max: 3,
        add(item) {
            if (!item || !item.message) return;
            this.items.push({ id: ++this.seq, message: item.message, type: item.type || 'info' });
            if (this.items.length > this.max) {
                this.items.splice(0, this.items.length - this.max);
            }
        },
        addAll(list) {
            (Array.isArray(list) ? list : []).forEach(i => this.add(i));
        },
        remove(id) {
            this.items = this.items.filter(i => i.id !== id);
        }
    };
}


        </script>

        <script src="{{ url('/assets/app.js') }}"
                integrity="sha384-4ff5pjEZpTtCd6OfXQtqAfVhGh6XZjAsGRGakSnMsCGSkiS+g1kJU9i9ZTCAjzQ/"
                crossorigin="anonymous" defer></script>

{% block scripts %}{% endblock %}
</body>
</html>
```

> **Por qué `.value` y por qué `.items`.** `handleTriggerHeader()` de htmx 2.0.11 no entrega el payload tal cual salvo que sea un **objeto**: si el valor del header no es un objeto, lo envuelve en `{ value: ... }` y `triggerEvent()` agrega además `detail.elt`. Medido en `public/assets/htmx-2.0.11.min.js` (`function M(e){return t(e,"Object")}`). De ahí las dos formas del layout:
>
> | Payload del header | Lo que llega a `$event.detail` | Se lee |
> |---|---|---|
> | `{"csrf":"Token inválido"}` (string) | `{ value: "Token inválido" }` | `$event.detail.value` |
> | `{"toasts":{"items":[…]}}` (objeto) | `{ items: […] }` | `$event.detail.items` |
>
> Convertir el detail completo a string imprime `[object Object]` en el aviso. Y un array suelto (`"toasts":[…]`) también se envolvería en `{value: …}`: por eso el payload es un objeto con `items` adentro.
>
> **Por qué `After-Swap` y no `HX-Trigger` a secas.** En un ARM de 32 bits el swap del panel puede tardar; con el evento temprano el toast de "Tarea creada" aparece mientras la lista vieja sigue en pantalla. `HX-Trigger-After-Swap` lo dispara cuando el DOM ya quedó actualizado.
>
> **Un aviso, un canal.** `Controller::render()` decide: si el request trae `HX-Request`, el flash viaja en el header y el HTML sale sin banner; si no, queda inline en `pages/tasks/_panel.twig` (o en `pages/auth/login.twig`), que es el caso de una navegación o de un formulario sin htmx. Si viajara por los dos lados, el mensaje se vería dos veces.
>
> **Alineación: el toast se cuelga de la columna de contenido, no del viewport.** Un `toast toast-end toast-top` de daisyUI es `position: fixed` contra la ventana, y en desktop lo que se ve es la columna que arranca **después** del sidebar: el toast quedaba pegado al borde de la pantalla, no al del `<h1>`. El host de arriba se corre `16rem` (o `4rem` si el sidebar está plegado — de ahí el selector `html[data-sidebar-mini]`, la misma marca que usa el pre-pintado) y el stack repite `max-w-6xl` + `p-4 lg:p-6` de `<main>`. Resultado: el borde derecho del toast cae exacto sobre el del título, y usa el hueco que la fila de título deja libre a la derecha. En móvil no hay hueco: el host va abajo, como cualquier toast de teléfono, para no tapar el `<h1>`.
>
> **La barra de vida es el timer.** `animationend` retira el toast, así que la barra que se ve es exactamente el tiempo que le queda. Con un `setTimeout` paralelo hay dos fuentes de verdad: la pestaña en segundo plano congela el timer (o no) y la barra sigue animando, y el mensaje se va con la barra a medio llenar. Un solo lugar (`5s` en `.toast-progress`) para cambiarlo.

### 15.1 Parciales de marca: logo e iconos

Para no duplicar SVGs entre sidebar y header (el mismo icono tiene que ser el mismo archivo, no dos copias que divergen):

`resources/views/components/ui/logo.twig` (marca genérica sobre `primary`: se adapta a claro/oscuro por tokens, no por colores fijos):

```twig
{# Logo genérico de la app: marca abstracta (capas) sobre fondo primary.
   Usa tokens daisyUI, no colores fijos: se adapta solo a claro/oscuro.
   `size` opcional para la caja exterior (el glifo escala adentro). #}
<span class="inline-flex {{ size|default('h-8 w-8') }} shrink-0 items-center justify-center rounded-lg bg-primary text-primary-content" aria-hidden="true">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
</span>
```

`resources/views/components/ui/icon.twig` (una sola fuente para sidebar y header):

```twig
{# Iconos compartidos del sistema: navegación, formularios y avisos. Una sola
   fuente para que el mismo nombre renderice EL MISMO svg en toda la app.
   `name`: home|tasks|contacts|mail|lock|arrow-right|arrow-left|alert-circle|info|plus|pencil|trash|check-circle|check|x|rotate|list|layers|server|monitor|database|wrench|package|menu|chevrons-left|power|clock. `class` opcional.

   Un solo wrapper `<svg>` y un mapa nombre → contenido interno: una única
   definición por icono y un wrapper único; el contenido va con `|raw`
   porque es markup propio del registro, no dato de usuario.

   El path del lápiz es el mismo que pinta el formatter de
   `contacts-tabulator.js` (que va con SRI y no se puede editar): si divergen,
   el mismo icono se ve distinto según quién lo dibuje. #}
{% set icons = {
    'home': '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
    'tasks': '<polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
    'contacts': '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    'mail': '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
    'lock': '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
    'arrow-right': '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
    'arrow-left': '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
    'check': '<path d="m20 6-11 11-5-5"/>',
    'menu': '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
    'chevrons-left': '<polyline points="11 17 6 12 11 7"/><polyline points="18 17 13 12 18 7"/>',
    'power': '<path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.8 0"/>',
    'clock': '<circle cx="12" cy="12" r="9"/><polyline points="12 12 12 17 16 15"/>',
    'x': '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    'rotate': '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
    'list': '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
    'alert-circle': '<circle cx="12" cy="12" r="9"/><path d="M12 8v5"/><path d="M12 17h.01"/>',
    'info': '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8h.01"/>',
    'plus': '<path d="M12 5v14"/><path d="M5 12h14"/>',
    'pencil': '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/>',
    'trash': '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
    'check-circle': '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
    'layers': '<path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="m22 12.5-8.58 3.91a2 2 0 0 1-1.66 0L3 12.5"/><path d="m22 17.5-8.58 3.91a2 2 0 0 1-1.66 0L3 17.5"/>',
    'server': '<rect x="2" y="3" width="20" height="8" rx="2"/><rect x="2" y="13" width="20" height="8" rx="2"/><line x1="6" y1="7" x2="6.01" y2="7"/><line x1="6" y1="17" x2="6.01" y2="17"/>',
    'monitor': '<rect width="20" height="14" x="2" y="3" rx="2"/><line x1="8" x2="16" y1="21" y2="21"/><line x1="12" x2="12" y1="17" y2="21"/>',
    'database': '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.7 4 3 9 3s9-1.3 9-3V5"/><path d="M3 12c0 1.7 4 3 9 3s9-1.3 9-3"/>',
    'wrench': '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
    'package': '<path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>'
} %}
{% if name is defined and icons[name] is defined %}
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="{{ class|default('h-5 w-5 shrink-0') }}" aria-hidden="true">{{ icons[name]|raw }}</svg>
{% else %}
{# Nombre desconocido: NO se renderiza nada. Antes esta rama caía a la casa, y
   un icono equivocado que parece válido es peor que un hueco: el typo se lee
   como un icono correcto y nadie lo revisa. Sin fallback, el nombre mal
   escrito se ve visiblemente mal y se arregla. #}
{% endif %}
```

### 15.2 Página de login y bloque usuario/salir

`resources/views/pages/auth/login.twig` (form normal, sin HTMX: el login navega de verdad con 303):

```twig
{% extends 'layouts/auth.twig' %}

{% block title %}{{ t('login.title') }}{% endblock %}

{% block content %}
    {# Errores por campo que devuelve Validator (campo => mensaje). Van
       pegados al input que los causó: el flash es un solo aviso y no dice cuál
       de los dos campos corregir. `default('')` cubre el render inicial, donde
       `errors` no existe. #}
    {% set email_error = errors.email|default('') %}
    {% set password_error = errors.password|default('') %}
    {# `w-full` y no `mx-auto`: el layout de auth ya centra en columna, asi el
       card aprovecha el ancho en movil en vez de quedar flotando. #}
    <div class="w-full max-w-sm">
        <div class="card border border-base-300 bg-base-100">
            <div class="card-body gap-5 p-6 sm:p-7">
                <header class="space-y-1">
                    <h1 class="text-2xl font-bold">{{ t('login.title') }}</h1>
                    <p class="text-sm opacity-70">{{ t('login.subtitle') }}</p>
                </header>

                {% if flash_error %}
                    {# Aviso dentro del card: comparte superficie con el formulario
                       y el icono da el estado sin teñir todo el fondo de rojo. #}
                    <div class="flex items-start gap-3 rounded-box border border-error/30 bg-error/10 p-3 text-sm" role="alert">
                        <span class="icon-error mt-0.5 shrink-0" aria-hidden="true">
                            {% include 'components/ui/icon.twig' with {name: 'alert-circle', class: 'h-5 w-5'} %}
                        </span>
                        <p class="leading-snug">{{ flash_error }}</p>
                    </div>
                {% endif %}
                {% if flash_info is defined and flash_info %}
                    {# `status` y no `alert`: la convencion del proyecto es error ->
                       alert, exito/info -> status (ver tasks/_panel.twig), y este
                       aviso no interrumpe nada. #}
                    <div class="flex items-start gap-3 rounded-box border border-info/30 bg-info/10 p-3 text-sm" role="status">
                        <span class="icon-info mt-0.5 shrink-0" aria-hidden="true">
                            {% include 'components/ui/icon.twig' with {name: 'info', class: 'h-5 w-5'} %}
                        </span>
                        <p class="leading-snug">{{ flash_info }}</p>
                    </div>
                {% endif %}

                {# Form normal, sin HTMX: el login navega de verdad (303 a /). #}
                <form method="post" action="{{ url('/login') }}" class="space-y-4">
                    {% include 'components/form/csrf.twig' %}
                    {# Receta de daisyUI 5: `fieldset` + `fieldset-legend` en vez de
                       los wrappers de la v4 (`form-control` y `label-text`), que la
                       5 eliminó. El fieldset ya trae el grid vertical con su gap
                       entre la etiqueta y el input, que era lo único que aportaba
                       `form-control`.
                       La etiqueta es un <label for> y NO un <legend>: el legend
                       nombra al grupo, no al control, así que los inputs se
                       quedaban sin nombre accesible. `.fieldset-legend` es un
                       selector de clase (no `legend.fieldset-legend`), así que el
                       formato es el mismo. #}
                    {% include 'components/form/field.twig' with {
                        name: 'email',
                        id: 'login-email',
                        label: t('login.email'),
                        type: 'email',
                        value: email|default(''),
                        required: true,
                        autocomplete: 'username',
                        placeholder: t('login.email_hint'),
                        icon: 'mail',
                        wrap_class: 'login-field',
                        icon_class: 'login-field-icon pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3',
                        input_class: 'input login-input h-11 w-full pl-10',
                        error: email_error|default(null)
                    } only %}
                    {% include 'components/form/field.twig' with {
                        name: 'password',
                        id: 'login-password',
                        label: t('login.password'),
                        type: 'password',
                        required: true,
                        autocomplete: 'current-password',
                        placeholder: '••••••••',
                        icon: 'lock',
                        wrap_class: 'login-field',
                        icon_class: 'login-field-icon pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3',
                        input_class: 'input login-input h-11 w-full pl-10',
                        error: password_error|default(null)
                    } only %}
                    <label class="label login-remember cursor-pointer justify-start gap-2.5 text-sm">
                        <input type="checkbox" name="remember" value="1" class="checkbox checkbox-primary checkbox-sm">
                        {# Sin `label-text`: era el texto de la v4 y la 5 la eliminó;
                           el formato de la fila lo da el `label` de afuera. #}
                        <span>{{ t('login.remember') }}</span>
                    </label>
                    {% include 'components/ui/button.twig' with {
                        label: t('login.submit'),
                        type: 'submit',
                        icon: 'arrow-right',
                        icon_position: 'end',
                        extra_class: 'w-full'
                    } only %}
                </form>
            </div>
        </div>
    </div>
{% endblock %}
```

El bloque usuario/salir vive en la sidebar del layout (arriba del pie), porque tiene que estar en todas las páginas. Necesita `user_id`/`user_email` + CSRF en TODO render completo — por eso el `render()` base los pasa siempre (una PK indexada cuando hay sesión, nada cuando no) y el cierre de `/` los pasa explícito (cap. 9):

```twig
{% if user_id is defined and user_id %}
<div class="border-t border-base-300 p-2">
    <div class="sidebar-label truncate px-2 pb-1 text-xs opacity-60" :class="sidebarMini && 'lg:hidden'">{{ user_email }}</div>
    <form method="post" action="{{ url('/logout') }}">
        {% include 'components/form/csrf.twig' %}
        <button type="submit" class="btn btn-ghost btn-sm w-full justify-start" :class="sidebarMini && 'lg:justify-center'" title="Salir">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5 shrink-0"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            <span class="sidebar-label" :class="sidebarMini && 'lg:hidden'">Salir</span>
        </button>
    </form>
</div>
{% endif %}
```

Y el header (`layouts/parts/topbar.twig`) no mira `active`: todo sale de `breadcrumbs`, que es opcional. Sin él cae a `[{label: 'Inicio', icon: 'home', current: true}]`; con una sola miga pinta sólo su etiqueta (con `icon` si la trae) y con varias, la `<nav class="breadcrumbs">` completa, donde cada miga sin `current: true` es un `<a href>` y la marcada `current` es un `<span aria-current="page">`. Si agregas páginas, cada una arma sus propias migas (el helper `breadcrumbs()` del controlador base hace las dos típicas); `active`, en cambio, es lo que resalta el item del sidebar (cap. 9).

### 15.3 Traducción del cromo: catálogos, `t()`, `Trans::t()` y locale por request

Los textos del cromo —paginador, modal, la pista de «opcional» del campo, los nombres accesibles del header y la sidebar, el pie del shell— y los de las páginas propias —portada, login, páginas de error, flashes de auth y mensajes del validador— no se escriben a mano en los templates ni en el PHP: salen de catálogos en `lang/`. El español renderizado es exactamente el mismo que antes de la migración, carácter por carácter; lo único que cambió es de dónde sale. El inventario de qué está externalizado y qué falta está en §15.3.2.

Esto es lo que hay; después, cómo se usa cuando agregás algo tuyo.

**Qué hay.**

| Pieza | Archivo | Qué hace |
|---|---|---|
| Fábrica | `framework/I18n/TranslatorFactory.php` | Arma el traductor, resuelve default/fallback y carga el catálogo base de cada locale más los catálogos de demo que haya |
| Resolutor | `framework/I18n/LocaleResolver.php` | Función pura que elige el locale de una petición |
| Middleware | `framework/Http/Middleware/LocaleMiddleware.php` | Adaptador HTTP: resuelve, fija el locale, recuerda y agrega `Vary` |
| Extensión Twig | `framework/I18n/TranslationExtension.php` | Expone `t()`, el filtro `trans` y los filtros de formato `num` y `localdate` |
| Accesor PHP | `framework/I18n/Trans.php` | `Trans::t()` para controladores, comandos y scripts; `Trans::locale()` para el idioma activo |
| Formato | `framework/I18n/Format.php` | `Format::number()` y `Format::date()` con los kinds `numeric`, `numeric_time` y `time` |
| Datos por locale | `framework/I18n/LocaleData.php` | Separadores y patrón de fecha por idioma; ciclo horario global (12 h por defecto) con `useHourCycle()` |
| Catálogos base | `lang/es.php`, `lang/en.php` | Arrays planos `clave => texto` del cromo y de la app; `locale.name` es el nombre nativo |
| Catálogos de demo | `lang/<locale>/<demo>.php` | Los copia el scaffold al instalar el demo; existen sólo mientras está puesto |
| Selector | `routes/web.php` + `layouts/parts/footer.twig` | `POST /locale` con CSRF y el `<select>` del pie |
| Registro | `config/container.php` y `config/middleware.php` | `TranslatorInterface` y `Trans`; extensión y globals de Twig; orden del pipeline |

El contenedor expone `Symfony\Contracts\Translation\TranslatorInterface` (la interfaz de contratos, no la clase concreta), así que cualquier código propio pide el traductor por tipo y no por implementación. La extensión se registra **una sola vez**, en el `Twig::class` del contenedor: `t()` está disponible en layouts, componentes y scaffolds sin tocar cada vista. Además publica los globals `app_locale` (el `lang="..."` del `<html>`) y `locale_names` (el selector del pie).

**Un catálogo base y un catálogo por demo.** `lang/<locale>.php` es el catálogo base: el del cromo y la app, el que existe siempre. Cada demo suma el suyo en `framework/scaffolds/<demo>/lang/<locale>/<demo>.php` y el instalador lo copia a `lang/<locale>/<demo>.php` con el resto de sus archivos; como el `remove` borra lo que instaló, las claves del demo existen **sólo** mientras el demo está puesto. `TranslatorFactory::create()` escanea en cada petición el catálogo base y, después, todos los `lang/<locale>/*.php` de ese locale en orden alfabético, sin caché: instalar o quitar el demo se ve en la petición siguiente. `availableLocales()` y `localeNames()` miran sólo `lang/<locale>.php`: un directorio de demo no crea un idioma y el selector del pie no cambia. El efecto es directo: `composer demo:<demo>:install` enciende las claves del demo y `composer demo:<demo>:remove` las apaga. Por eso una clave de demo nunca se escribe en el catálogo base: sería texto que la app arrastra aunque el demo no esté.

**El idioma es por petición, no por despliegue.** `LocaleMiddleware` resuelve el locale en cada request y lo fija en el traductor antes de que se renderice ninguna vista, así que el `t()` de Twig y el `Trans::t()` de un controlador de la MISMA petición no pueden quedar en idiomas distintos. El locale no se resuelve una vez al construir el contenedor: el traductor es un singleton y `php -S` o un worker de FPM atienden varias peticiones con el mismo proceso, así que el valor anterior contaminaría la siguiente.

**Las dos variables.** `APP_LOCALE` es el **default** de la resolución: sólo gana cuando no hay pedido explícito, ni sesión, ni `Accept-Language` (default `es`). `APP_FALLBACK_LOCALE` es el catálogo de respaldo para una clave que el idioma activo no tiene (default `en`). Los dos defaults viven en código y no en `.env.example` porque `.env` no se versiona (cap. 5): un clon arranca en español sin configurar nada.

```bash
# en tu .env (local, no se commitea)
APP_LOCALE=en
APP_FALLBACK_LOCALE=es
```

### 15.3.1 Resolución por request: `?lang=`, sesión y `Accept-Language`

**Precedencia.** El locale de cada petición sale del primer origen que tenga un código con catálogo:

| Origen | Cuándo gana | Ejemplo |
|---|---|---|
| Explícito | `?lang=<código>` disponible; además queda guardado en la sesión | `/?lang=en` |
| Sesión | el visitante ya eligió con el selector del pie | `$_SESSION['locale']` |
| `Accept-Language` | no hay nada explícito ni guardado; una API sin sesión negocia acá | `Accept-Language: en` |
| `APP_LOCALE` | último recurso; si ese código no tiene catálogo, el primero disponible | `es` |

El orden vive en `LocaleResolver::resolve()`, una función **pura** (sin sesión, cabeceras ni traductor) que se prueba con una tabla de casos: precedencia, q-values, variantes regionales (`es-VE` → `es`), `*`, `q=0` («no acepto») y basura. Nunca lanza y nunca devuelve un código fuera de la lista de catálogos: un locale sin archivo se vería como claves crudas. `LocaleMiddleware` es el adaptador HTTP —lee las fuentes, llama al resolutor, aplica el resultado— y no decide nada por su cuenta:

```php excerpt
$locale = LocaleResolver::resolve(
    $request->getQueryParams()['lang'] ?? null,   // explícito
    $sessionLocale,                               // sesión (null si no está abierta)
    $request->getHeaderLine('Accept-Language'),   // cabecera
    TranslatorFactory::defaultLocale(),           // APP_LOCALE
    TranslatorFactory::availableLocales(),        // lang/*.php
);

$translator->setLocale($locale);
```

**Se fija siempre, no sólo cuando cambia.** El traductor es un singleton del contenedor y el proceso atiende varias peticiones: si el middleware confiara en el valor anterior, una visita en inglés dejaría en inglés la siguiente, que no pidió nada. Por eso `setLocale()` corre en cada request y el default sale de `TranslatorFactory::defaultLocale()` (que lee `APP_LOCALE`), nunca de `$translator->getLocale()` —ese ya es el valor de la petición anterior—. Un test de dos requests seguidas en el mismo proceso lo fija: la primera con `Accept-Language: en`, la segunda sin nada; la segunda tiene que volver al español.

**Orden del pipeline.** En `config/middleware.php` el middleware se registra **antes** de `SessionMiddleware`, porque `add()` es LIFO y lo agregado antes se ejecuta después. El orden real es `Session → Locale → RememberMe → routing → Twig → Guard → ruta`: la sesión ya está abierta cuando se resuelve, y el idioma ya está fijado antes del render. Que el orden sea el real y no el que sugiere la lectura del archivo lo prueba un test en un proceso nuevo (la suite tiene la sesión abierta desde el arranque): con `?lang=en` y sin sesión previa, la elección tiene que estar en `$_SESSION` al terminar la request. Si el middleware corriera antes de `SessionMiddleware`, no podría escribir en una sesión que todavía no existe.

**Caso API (sin sesión).** El middleware mira `session_status()`: si no hay sesión activa no la abre ni intenta guardar nada, sólo negocia con `Accept-Language`. Una request con `Accept-Language: en` sobre un pipeline sin `SessionMiddleware` sale en inglés; con `?lang=en` también, pero sin persistencia (no hay dónde recordarla). Eso es lo que permite montar una API JSON sin arrastrar la cookie de sesión.

**`Vary: Accept-Language`.** Toda respuesta que pasa por el middleware lleva esa cabecera, para que ningún caché intermedio guarde la versión en un idioma y la sirva a todos. Las páginas de error también la llevan, pero no vienen de ahí: las arma el error middleware, que envuelve al de locale, y esa respuesta no hereda la del middleware. El handler resuelve el locale otra vez con la misma función (`LocaleMiddleware::apply()`, misma precedencia) para el `lang` y el mensaje, y agrega el `Vary` a mano. Si la excepción es tan temprana que no hay sesión ni `Accept-Language` utilizable, el resolutor cae en `APP_LOCALE`: la página de error sale en el idioma por defecto, nunca en el que dejó la petición anterior.

**Globals de Twig.** `app_locale` y `locale_names` se registran al construir Twig; `app_locale` y `current_path` los **actualiza** el middleware en cada request. La distinción no es cosmética: Twig permite agregar un global nuevo sólo antes del primer render; después, agregar uno inexistente lanza `LogicException` («the extensions have already been initialized») y actualizar uno existente es lo soportado. Por eso `current_path` (la página actual, para que el selector vuelva a ella) también se registra en el contenedor.

**El selector del pie.** El footer tiene un `<form method="post" action="{{ url('/locale') }}">` con un `<select name="lang">`, el botón y el par CSRF de `components/form/csrf.twig`. **Sólo se pinta cuando hay más de un catálogo**: con un solo idioma no hay nada que elegir y un select de una opción con su botón es un control muerto. Es un POST porque cambia la elección guardada en la sesión y el Guard la protege como a cualquier mutación. El nombre de cada idioma se muestra **en su propio idioma** (`locale_names` sale del `locale.name` de cada catálogo, no del activo), así que quien no lee el idioma actual reconoce el suyo. La ruta valida el código contra los catálogos (un valor inexistente se ignora) y redirige a `redirect_to` sólo si es una ruta local: empieza con una barra, no con dos, sin barras invertidas ni caracteres de control. `//evil.example` y `https://…` caen en `/`, que es lo que cierra el redirect abierto.

**Traducir en Twig.** `t()` y el filtro `|trans` son lo mismo; los parámetros se pasan como un objeto `%nombre% => valor` y los reemplaza el traductor:

```twig
{{ t('note.created') }}
{{ 'note.created'|trans }}
{{ t('pagination.showing', {
    '%from%': pagination.from,
    '%to%': pagination.to,
    '%total%': pagination.total,
    '%label%': label|default(t('pagination.label'))
}) }}
```

**Traducir desde PHP.** `Trans::t()` es ese mismo `t()` para el código que no renderiza una plantilla, con la misma firma: clave y parámetros. El caso concreto es el aviso de un controlador, que hasta ahora se escribía en español y no había forma de regionalizar:

```php
use Framework\I18n\Trans;

// Antes: el mensaje quedaba en español aunque APP_LOCALE=en.
Flash::set('success', 'Nota creada.');

// Ahora: el aviso sale en el idioma activo.
Flash::set('success', Trans::t('note.created'));

// Con parámetros, igual que en Twig.
Flash::set('success', Trans::t('note.created_named', ['%name%' => $note->title]));
```

`Trans::t()` devuelve la clave si no la encuentra, igual que `|trans` (S5): un mensaje mal escrito se ve raro, no rompe el request.

**Por qué un accesor y no un servicio inyectado.** Los controladores de este proyecto no tienen constructor (Slim los resuelve por nombre de clase desde el archivo de rutas) y `Flash::set()`/`Url::path()` ya son estáticos: `Trans::t()` sigue ese patrón en vez de forzar un cambio de arquitectura para traducir un flash. El traductor no es una copia: `config/container.php` lo registra en `Trans` en el único lugar donde se construye, así que el controlador y la plantilla del mismo request no pueden quedar en idiomas distintos. Si nadie lo registró todavía —un script, un comando de consola—, la primera llamada arma el traductor por defecto con `APP_LOCALE` y lo cachea: no hay fatal por falta de registro.

**Dónde va una clave nueva.** En los dos catálogos, con la misma clave y el mismo nombre de parámetro. Las claves van en inglés y nombran el concepto por superficie (`note.created`, `pagination.showing`, `modal.close`); el valor es lo que se traduce. Si la clave es de un demo, va en el catálogo del scaffold (`framework/scaffolds/<demo>/lang/es/<demo>.php` y su pareja `en`), no en el base: así existe sólo con el demo instalado. `lang/es.php`:

```php excerpt
'note.created'       => 'Nota creada.',
'note.created_named' => 'Nota creada: %name%.',
```

`lang/en.php`:

```php excerpt
'note.created'       => 'Note created.',
'note.created_named' => 'Note created: %name%.',
```

**Agregar un idioma.**

1. Copiá `lang/en.php` a `lang/<locale>.php`. El nombre del archivo es el locale en minúsculas: `pt.php`, o `pt_br.php` para `pt_BR`. El archivo es el registro: `TranslatorFactory::availableLocales()` lo encuentra, el resolutor puede elegirlo y el `<select>` del footer lo muestra sin tocar una línea de código.
2. Traducí los valores y el nombre nativo en `locale.name` (`'Português'`). Las claves no se tocan: son el contrato entre catálogos.
3. Opcional: `APP_LOCALE=pt` en tu `.env` (no se versiona, por eso la variable no está en `.env.example`) para que sea el idioma por defecto de quien no elige; sin eso, el visitante igual puede cambiar con el selector.
4. Corré `composer test`. La paridad de claves que exige la suite es entre `es` y `en`; un catálogo nuevo no entra en ese control, así que sus claves las mantenés sincronizadas vos.

Si el archivo no existe, nada se rompe: el locale activo cae al fallback `en` para las claves que no tenga, y un idioma a medio traducir es un estado válido.

**Trampas.**

- **Claves en inglés, textos en el catálogo.** `note.created`, no `nota.creada`: la clave es un identificador, no una traducción, y renombrarla rompe los dos catálogos a la vez.
- **Apóstrofos dentro de literales JS.** Si la traducción se interpola en una expresión de Alpine entre comillas simples, escapala con `|e('js')`: deja el apóstrofo como `\u0027` y el autoescape HTML vuelve a escapar el resultado, así que «Ouvrir l'app» no cierra la cadena y el botón no se queda sin nombre accesible (`layouts/parts/topbar.twig`, fijado por `tests/Support/I18nTest.php`). En un atributo estático NO va el filtro: ahí alcanza el escape HTML y `\uXXXX` se vería literal.
- **No se traducen identificadores ni rutas.** Tablas, columnas, nombres de campo, claves de configuración y URLs quedan como están: cambiar el idioma cambia textos, no contratos.
- **`es` y `en` tienen que declarar las mismas claves**, y hay un test que falla si se desincronizan: una clave que existe en un solo archivo se ve como texto en el idioma equivocado.
- **El traductor y el global de Twig son estado del proceso.** Un test que hace requests en otro idioma no puede dejar el inglés pegado: el middleware lo fija en cada petición y `tests/Support/HttpTestCase::tearDown()` limpia `$_SESSION['locale']`. Si escribís un test nuevo que cambie de idioma, no confíes en el valor anterior de `Trans`, `$translator->getLocale()` ni `app_locale`.

**Límites honestos.**

- **El header pinta las migas tal cual: el TEXTO se arma al construir la miga.** `Controller::breadcrumbs()`/`breadcrumbsFor()` traducen la raíz con `Trans::t('nav.home')` y cada controlador pasa su miga ya traducida (`Trans::t('nav.tasks')`); `layouts/parts/topbar.twig` sólo imprime `crumb.label`. Poner una CLAVE en `breadcrumbs` imprimiría `nav.home` en el header: eso se hace sólo donde el menú se arma una vez por proceso (sidebar y portada), no acá.
- **El texto de un JS de demo no vive en el JS.** Un asset estático no puede traducir: si un JS de scaffold arma texto visible, el servidor le manda el diccionario ya resuelto (el demo de contacts usa `data-strings` con JSON). Incrustar cadenas en el archivo lo deja en un solo idioma.
- **El formato de fechas y cantidades es por locale (orden y separadores), y no depende de `ext-intl`.**
  Lo resuelve `Framework\I18n\Format` con los datos de locale en código, no el `php.ini` del despliegue;
  el ciclo horario es aparte, una política global de la app. El detalle y la tabla están justo abajo, y
  lo que sigue afuera está en «Qué queda pendiente» (15.3.2).

**Fechas y cantidades por locale (`Format`).** El framework posee el primitivo y la app elige qué
mostrar y con cuántos decimales: `Format::number(1234.5, 2)` devuelve `1.234,50` en español y
`1,234.50` en inglés, y `Format::date($task->completed_at, 'numeric_time')` devuelve `07/03/2024 3:04 PM`
en español y `03/07/2024 3:04 PM` en inglés. En Twig son `|num`, con decimales opcionales
(`{{ pagination.total|num }}`, `{{ importe|num(2) }}`), y `|localdate`, con kind opcional
(`{{ task.completed_at|localdate('numeric_time') }}`). Ninguna vista, controlador ni scaffold escribe
un patrón ni un separador: si una fecha o una cantidad visible no sale del primitivo, es un bug.

Los kinds son tres: `numeric` (sólo fecha, el default), `numeric_time` (fecha y hora) y `time` (sólo
hora). Un kind desconocido lanza `InvalidArgumentException` con la lista de los válidos: es un error de
programación, no una entrada del usuario.

Los datos viven en `framework/I18n/LocaleData.php`, en código y no en `lang/`: un separador no es texto
traducible y una edición del catálogo no puede romper el formato. La tabla guarda sólo los separadores y
la fecha; la hora no es una propiedad del idioma:

| Locale | `decimal` | `group` | `numeric` |
|---|---|---|---|
| `es` | `,` | `.` | `d/m/Y` |
| `en` | `.` | `,` | `m/d/Y` |

`en` usa el mes antes que el día; `es`, día antes que mes. Las horas se derivan del ciclo horario
efectivo —`'12'` → `g:i A`, `'24'` → `H:i`—, así que no hay una clave de patrón por kind: `time` es la
hora y `numeric_time` es la fecha (`numeric`) más un espacio más la hora. En 12 horas los marcadores son
`AM`/`PM` tal como los emite PHP (`g:i A`), sin localizar.

El ciclo horario es una **política de la app**, no del locale: el default es de 12 horas para todos los
idiomas y la app lo cambia una vez en el bootstrap con `LocaleData::useHourCycle('24')` (o `'12'`),
que aplica a todas las peticiones por igual; `useHourCycle(null)` deshace el override y vuelve al
default de 12. Un valor distinto lanza `InvalidArgumentException` con los válidos en el mensaje. No es
una preferencia por visitante ni se guarda en la sesión.

Con el default de 12 horas, `Format::date($momento, 'numeric_time')` devuelve `07/03/2024 3:04 PM` en
español y `03/07/2024 3:04 PM` en inglés; con `useHourCycle('24')`, los dos pasan a `07/03/2024 15:04` y
`03/07/2024 15:04`. El ciclo cambia la hora visible, no la fecha.

El locale activo sale de `Trans::locale()`, el mismo que `LocaleMiddleware` fija en cada
petición. Un locale sin entrada no rompe el render: cae al locale base (`APP_LOCALE`) y, si el base
tampoco tiene tabla, a `es`. Agregar un idioma con formato propio es agregar una entrada a esa tabla
—separadores y fecha—; su catálogo en `lang/` es otra cosa; `Format` y las vistas no se tocan.

Si el valor tiene que viajar a un formulario o a una API, va crudo: ISO para la fecha y `.` para el
decimal. El primitivo es para lo que se renderiza y se lee, no para el valor que el servidor espera de
vuelta.

### 15.3.2 Qué superficies están externalizadas (y cuáles no)

Esta es la foto exacta después de externalizar el texto de los demos, el JS de contacts y las etiquetas de navegación. No es un plan: es lo que hay hoy en los catálogos base (`lang/es.php` y `lang/en.php`, 117 claves cada uno, con las mismas claves en el mismo orden) y en los catálogos que cada demo trae en su scaffold (170 claves por idioma: `tasks` 38, `contacts` 50, `notes` 32, `invoices` 50).

| Superficie | Dónde | Claves |
|---|---|---|
| Cromo del shell: header, sidebar, migas, pie, toasts | `resources/views/layouts/**` | `layout.*`, `footer.*`, `toast.close`, `app.name` |
| Paginador, modal y pista de campo | `components/pagination`, `components/ui/modal.twig`, `components/form/field.twig` | `pagination.*`, `modal.close`, `field.optional` |
| Portada | `resources/views/pages/home.twig` | `home.*` (58 claves) |
| Login | `resources/views/pages/auth/login.twig` | `login.*` |
| Páginas de error y partial de HTMX | `resources/views/pages/errors/**` | `error.*` |
| Flashes del controlador de auth | `app/Http/Controllers/Auth/AuthController.php` | `auth.invalid_credentials`, `auth.logged_out` |
| Aviso del Guard cuando falla el CSRF | `config/container.php` | `auth.csrf_reload` (HTMX), `auth.csrf_login` (flash) |
| Mensajes del validador | `framework/Validation/Validator.php` | `validation.*` |
| Página de error con locale | `config/middleware.php` + `pages/errors/**` | `error.title`, `error.badge`, `error.*` |
| Etiquetas de navegación y migas | `config/container.php`, `config/navigation/*.php`, `routes/web.php`, `layouts/parts/sidebar.twig` | `nav.home` en el base; `nav.<demo>` viaja con cada demo |
| Metadatos de los módulos | `framework/scaffolds/*/config/navigation/*.php` + `pages/home.twig` | `tasks.summary`/`why`, `contacts.summary`/`why`, `notes.summary`/`why`, `invoices.summary`/`why`, en el catálogo de cada demo |
| Demo Tareas: vistas y flashes | `framework/scaffolds/tasks/**` | `tasks.*` + `nav.tasks` (38 claves, en `lang/<locale>/tasks.php`) |
| Demo Contactos: vistas, flashes y textos del JS | `framework/scaffolds/contacts/**` | `contacts.*` + `nav.contacts` (50 claves, en `lang/<locale>/contacts.php`) |
| Demo Notes: vistas y flashes | `framework/scaffolds/notes/**` | `notes.*` + `nav.notes` (32 claves, en `lang/<locale>/notes.php`) |
| Demo Facturas: vistas y flashes | `framework/scaffolds/invoices/**` | `invoices.*` + `nav.invoices` (50 claves, en `lang/<locale>/invoices.php`) |
| Puerta de login | `framework/Http/Middleware/RequireAuthMiddleware.php` | `auth.login_required` |

**Cómo recibe sus textos un JS de demo.** `contacts-tabulator.js` no tiene una sola cadena de interfaz: `ContactController::tableStrings()` arma el diccionario del locale activo con `Trans::t()`, `pages/contacts/index.twig` lo publica en `data-strings` de un nodo oculto (`#contacts-table-i18n`) y el script hace `JSON.parse(...dataset.strings)`. El `data-*` no es casual: el parser decodifica las entidades del atributo, así que el JSON llega intacto y la vista no necesita `|raw` (un `<script type="application/json">` no decodifica nada y obligaría a abrirlo). Si falta el nodo, la tabla no se inicializa —misma regla que la URL del endpoint—: mejor ninguna tabla que una con nombres accesibles vacíos.

**Los cuatro demos se traducen.** `notes` es la excepción que se corrigió: nació en inglés completo (L16 de `odd/tasks/demo-conventions.md`) y sus dos catálogos decían lo mismo, así que era el único demo que no cambiaba de idioma al cambiar el locale. L10 de `odd/tasks/i18n.md` revirtió esa decisión —la tomó el humano, no un efecto colateral del mecanismo— porque era la única pantalla que no respondía al selector y porque el tutorial, cuya entidad es `notes`, no podía reusar sus claves. Traducirlo fue una línea por clave en `framework/scaffolds/notes/lang/es/notes.php`: el vocabulario español sigue al tutorial («Agregar nota», «Borrar nota», «Nota creada.»), que es quien va a reusarlas, y el catálogo inglés del demo no cambió ni un carácter. Con el nombre del módulo pasa lo mismo: `nav.notes` dice «Notas» en español y «Notes» en inglés, así que el sidebar queda «Inicio · Tareas · Contactos · Notas · Facturas» / «Home · Tasks · Contacts · Notes · Invoices». No queda ningún texto de demo en un solo idioma, salvo las palabras que se escriben igual en los dos («Email», «#»).

**La miga raíz también sale del catálogo.** `Controller::breadcrumbs()`/`breadcrumbsFor()` (`framework/Http/Controller.php`) arman el primer crumb con `Trans::t('nav.home')` y `layouts/parts/topbar.twig` repite esa clave en su fallback de una sola miga. Acá va el TEXTO y no la clave: el header imprime `crumb.label` tal cual, y el controlador corre en cada petición con el locale ya resuelto. Es la contracara del menú: ver la nota siguiente.

**La navegación se traduce al render, no al armar el menú.** `navigation_items` y `demo_modules` los arma el contenedor una vez por proceso y guardan CLAVES (`nav.tasks`, `tasks.summary`); el sidebar y la portada las resuelven con `t()` en cada render. Resolverlas en el array dejaría el menú en el idioma del primer visitante. En `routes/web.php` es al revés y por eso está bien: el closure corre en cada petición, así que ahí la miga se arma con `Trans::t('nav.home')` — el header pinta el texto recibido.

Las dos superficies de error no se quedan en `t()`: la página de error es autónoma (no usa el layout), así que su `lang` sale del global `app_locale` que el handler **actualiza** antes de renderizar, y la respuesta lleva `Vary: Accept-Language`. El mensaje sale del código de estado (`match`), nunca del texto de la excepción: el del vendor viene en inglés y puede arrastrar detalles internos.

**Qué queda pendiente (y por qué).**

- **Nombres de mes y día, plurales, moneda y zonas horarias.** No los cubre el primitivo: los nombres
  de mes y día y el formato de moneda son datos de locale que todavía no están en la tabla (y
  `ext-intl`, que los traería, no está garantizada en el PHP de Termux); los plurales son gramática,
  no formato; y las zonas horarias no tienen caso de uso. Cuando alguno haga falta, se agrega al
  primitivo o a un helper propio, nunca como un patrón escrito en una vista.

**El código.** La extensión de Twig, que es lo único que se suma a Twig para traducir (sin `symfony/twig-bridge`: el paquete canónico del filtro `trans`, pero con una superficie mucho más grande que la necesaria):

`framework/I18n/TranslationExtension.php`:

```php
<?php

declare(strict_types=1);

namespace Framework\I18n;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Traducción en Twig sin `symfony/twig-bridge` (L4).
 *
 * El bridge existe para esto, pero arrastra una superficie mucho más grande que
 * la necesaria: acá alcanza con dos alias del mismo método para cubrir las dos
 * formas que se leen cómodas en una plantilla.
 *
 *     {{ t('modal.close') }}
 *     {{ 'modal.close'|trans }}
 *     {{ t('pagination.showing', {'%from%': pagination.from}) }}
 *
 * `|num` y `|localdate` son la cara Twig de `Format`: el framework pone los
 * separadores y patrones del locale activo y la app elige la forma y los
 * decimales. Devuelven strings sin marcar como seguros: Twig los escapa como
 * cualquier otro texto.
 *
 *     {{ pagination.total|num }}
 *     {{ amount|num(2) }}
 *     {{ task.completed_at|localdate('numeric_time') }}
 *
 * La firma usa `Symfony\Contracts\Translation\TranslatorInterface` y no la
 * clase concreta: el contenedor expone la interfaz (S2) y las extensiones no
 * necesitan un `Translator` para traducir.
 */
final class TranslationExtension extends AbstractExtension
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [new TwigFunction('t', $this->translate(...))];
    }

    /**
     * @return list<TwigFilter>
     */
    public function getFilters(): array
    {
        return [
            new TwigFilter('trans', $this->translate(...)),
            new TwigFilter('num', Format::number(...)),
            new TwigFilter('localdate', Format::date(...)),
        ];
    }

    /**
     * @param array<string, string|int|float> $params
     */
    public function translate(string $key, array $params = []): string
    {
        return $this->translator->trans($key, $params);
    }
}
```

El accesor de PHP, con el docblock que explica por qué no es un servicio inyectado:

`framework/I18n/Trans.php`:

```php
<?php

declare(strict_types=1);

namespace Framework\I18n;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Traducción desde PHP: el mismo `t()` que Twig, pero para el código que no
 * renderiza una plantilla.
 *
 *     Trans::t('note.created');
 *     Trans::t('pagination.showing', ['%from%' => 1, '%to%' => 10]);
 *     Flash::set('success', Trans::t('note.created'));
 *
 * Existe porque `t()` y `|trans` son extensiones de Twig: un controlador que
 * arma el mensaje de un flash antes de redirigir no tiene plantilla donde
 * pedirlo, así que el texto quedaba escrito en español adentro del PHP y el
 * cambio de idioma se detenía en el borde del cromo. Sigue el patrón de `Flash`
 * y `Url`: un helper estático, sin estado propio más que el traductor.
 *
 * No es un servicio inyectado, y es deliberado. Los controladores de este
 * proyecto no tienen constructor (Slim los resuelve por nombre de clase desde
 * las rutas), así que inyectar el traductor obligaría a darles constructor y a
 * resolverlos por el contenedor: una decisión de arquitectura bastante más
 * grande que este accesor y sin probar acá. El costo del helper estático es que
 * no se puede sustituir sin tocar el registro (ver `register()`), y por eso el
 * último registro gana.
 *
 * El traductor lo registra `config/container.php` al construir
 * `TranslatorInterface` —el mismo objeto que consume Twig, no una segunda
 * copia—. Si nadie lo registró todavía (un script, un comando de consola, un
 * test que no arranca el contenedor), la primera llamada arma el traductor por
 * defecto con `TranslatorFactory::create()`, que ya lee `APP_LOCALE` y
 * `APP_FALLBACK_LOCALE`, y lo deja cacheado: `t()` no explota por falta de
 * registro. El precio de cachearlo es que un cambio de esas variables después
 * de la primera llamada no se nota hasta que el contenedor registre el suyo.
 */
final class Trans
{
    /** Traductor en uso; null hasta que alguien lo registre o se use el fallback. */
    private static ?TranslatorInterface $translator = null;

    /** Clase de accesor: se usa estáticamente. */
    private function __construct()
    {
    }

    /**
     * Registra el traductor de la app. Lo llama `config/container.php`.
     *
     * El último registro gana, y eso es lo que hace útil el accesor en tests y
     * en un eventual «previsualizar otro idioma» sin reiniciar el proceso.
     */
    public static function register(TranslatorInterface $translator): void
    {
        self::$translator = $translator;
    }

    /**
     * Traduce una clave del catálogo al locale activo.
     *
     * Mismos parámetros que en Twig: `%nombre%` en el texto del catálogo y
     * `['%nombre%' => $valor]` acá. Una clave ausente devuelve la clave, como en
     * `t()` de Twig (S5): traducir no puede romper el request.
     *
     * @param array<string, string|int|float> $params
     */
    public static function t(string $key, array $params = []): string
    {
        return self::translator()->trans($key, $params);
    }

    /**
     * Locale activo del traductor.
     *
     * `LocaleMiddleware` fija el locale en cada petición sobre el mismo
     * traductor que registra el contenedor, así que este valor es el de la
     * petición en curso y no el de `APP_LOCALE`. Lo usa `Format` para elegir
     * separadores y patrones; sin registro previo vale el fallback de `t()`.
     */
    public static function locale(): string
    {
        return self::translator()->getLocale();
    }

    /**
     * Traductor registrado, o el de por defecto la primera vez.
     *
     * El fallback se construye una sola vez: hacerlo en cada `t()` sería
     * rearmar el traductor por cada mensaje de un listado.
     */
    private static function translator(): TranslatorInterface
    {
        return self::$translator ??= TranslatorFactory::create();
    }
}
```

## 16. Ejemplo funcional de punta a punta (lista de tareas con HTMX)

> El demo es opcional. `composer demo:tasks:install` copia el scaffold de `framework/scaffolds/tasks/` a `app/Models/Task.php`, `app/Http/Controllers/TaskController.php`, `resources/views/pages/tasks/`, `database/{migrations,seeds}/tasks/`, `tests/Tasks/`, `routes/tasks.php`, `config/navigation/tasks.php` y `lang/{es,en}/tasks.php`, y además corre las migraciones y el `TaskSeeder`. `composer demo:tasks:remove` borra esos archivos y limpia la tabla `tasks` más sus filas de `phinxlog`. Flags (por Composer van **después de `--`**): `composer demo:tasks:install -- --force` reinstala sobre archivos existentes —antes los respalda en `storage/backups/`—, `--no-db` opera solo sobre archivos y `--no-files` solo sobre la DB. Lo instalado queda registrado en `storage/demo-state/<demo>.json` con el sha256 de cada archivo: comparar contra ese manifiesto distingue un archivo **desactualizado** (lo movió el scaffold y nadie lo editó: se pisa o se borra sin backup) de uno **editado** (el `remove` aborta y pide `composer demo:tasks:remove -- --force` o `--no-files`). El mismo instalador atiende `contacts`, `notes` e `invoices`: cambia el nombre que va después de `install`/`remove`.

La raíz (`GET /`) renderiza `resources/views/pages/home.twig`, la página de presentación del stack. El formulario de altas vive en `framework/scaffolds/tasks/resources/views/pages/tasks/index.twig`.

`resources/views/pages/home.twig`:

```twig
{% extends 'layouts/app.twig' %}

{% block title %}{{ t('app.name') }}{% endblock %}

{% block content %}
    <section class="card overflow-hidden border border-base-300 bg-base-100" aria-labelledby="home-title">
        {# Header principal / Hero. Todo el texto visible sale del catálogo: la
           portada es la primera pantalla que se ve al cambiar de idioma, así que
           un literal acá deja media página en el idioma anterior. #}
        <div class="flex flex-col gap-5 p-6 sm:p-8 lg:p-10">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    {% include 'components/ui/logo.twig' with {size: 'h-12 w-12'} %}
                    <div>
                        <h1 id="home-title" class="text-3xl font-bold tracking-tight">{{ t('app.name') }}</h1>
                        <p class="text-sm font-medium opacity-70">{{ t('home.tagline') }}</p>
                    </div>
                </div>
                {% if not user_id %}
                    <div>
                        {% include 'components/ui/button.twig' with {
                            label: t('home.sign_in'),
                            href: url('/login'),
                            icon: 'arrow-right',
                            icon_position: 'end'
                        } only %}
                    </div>
                {% else %}
                    {% set instalados = demo_modules|filter(m => m.installed) %}
                    {% if instalados is not empty %}
                        <div class="flex flex-wrap gap-2">
                            {% for module in instalados %}
                                {% include 'components/ui/button.twig' with {
                                    label: t('home.open_demo', {'%name%': t(module.label)|lower}),
                                    href: url(module.href),
                                    icon: 'arrow-right',
                                    icon_position: 'end'
                                } only %}
                            {% endfor %}
                        </div>
                    {% endif %}
                {% endif %}
            </div>

            <p class="text-base sm:text-lg leading-relaxed opacity-80 w-full">
                {{ t('home.intro') }}
            </p>
        </div>

        <div class="border-t border-base-300 bg-base-300 p-6 sm:p-8 lg:px-10 lg:py-7">
            <h2 class="text-xs font-semibold uppercase tracking-wider opacity-60 mb-4">{{ t('home.features.title') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div class="rounded-box border border-base-300 bg-base-100 p-3.5 space-y-1">
                    <div class="flex items-center gap-2">
                        {% include 'components/ui/icon.twig' with {name: 'check-circle', class: 'h-4 w-4 shrink-0 icon-success'} %}
                        <h3 class="text-sm font-semibold">{{ t('home.feature.ssr.title') }}</h3>
                    </div>
                    <p class="text-xs opacity-70 pl-6">{{ t('home.feature.ssr.body') }}</p>
                </div>

                <div class="rounded-box border border-base-300 bg-base-100 p-3.5 space-y-1">
                    <div class="flex items-center gap-2">
                        {% include 'components/ui/icon.twig' with {name: 'check-circle', class: 'h-4 w-4 shrink-0 icon-success'} %}
                        <h3 class="text-sm font-semibold">{{ t('home.feature.node.title') }}</h3>
                    </div>
                    <p class="text-xs opacity-70 pl-6">{{ t('home.feature.node.body') }}</p>
                </div>

                <div class="rounded-box border border-base-300 bg-base-100 p-3.5 space-y-1">
                    <div class="flex items-center gap-2">
                        {% include 'components/ui/icon.twig' with {name: 'check-circle', class: 'h-4 w-4 shrink-0 icon-success'} %}
                        <h3 class="text-sm font-semibold">{{ t('home.feature.assets.title') }}</h3>
                    </div>
                    <p class="text-xs opacity-70 pl-6">{{ t('home.feature.assets.body') }}</p>
                </div>

                <div class="rounded-box border border-base-300 bg-base-100 p-3.5 space-y-1">
                    <div class="flex items-center gap-2">
                        {% include 'components/ui/icon.twig' with {name: 'check-circle', class: 'h-4 w-4 shrink-0 icon-success'} %}
                        <h3 class="text-sm font-semibold">{{ t('home.feature.offline.title') }}</h3>
                    </div>
                    <p class="text-xs opacity-70 pl-6">{{ t('home.feature.offline.body') }}</p>
                </div>

                <div class="rounded-box border border-base-300 bg-base-100 p-3.5 space-y-1">
                    <div class="flex items-center gap-2">
                        {% include 'components/ui/icon.twig' with {name: 'check-circle', class: 'h-4 w-4 shrink-0 icon-success'} %}
                        <h3 class="text-sm font-semibold">{{ t('home.feature.nobuild.title') }}</h3>
                    </div>
                    <p class="text-xs opacity-70 pl-6">{{ t('home.feature.nobuild.body') }}</p>
                </div>

                <div class="rounded-box border border-base-300 bg-base-100 p-3.5 space-y-1">
                    <div class="flex items-center gap-2">
                        {% include 'components/ui/icon.twig' with {name: 'check-circle', class: 'h-4 w-4 shrink-0 icon-success'} %}
                        <h3 class="text-sm font-semibold">{{ t('home.feature.scaffolds.title') }}</h3>
                    </div>
                    <p class="text-xs opacity-70 pl-6">{{ t('home.feature.scaffolds.body') }}</p>
                </div>
            </div>
        </div>

        {# Grilla principal: Stack a la izquierda, Módulos/Demos a la derecha #}
        <div class="grid border-t border-base-300 lg:grid-cols-5">
            {# Columna izquierda: Stack técnico. Los nombres de las tecnologías
               son nombres propios y quedan en el template; se traduce la línea
               que explica para qué está cada una. #}
            <div class="p-6 sm:p-8 lg:col-span-3 lg:p-10">
                <div class="mb-6">
                    <h2 class="flex items-center gap-2 text-xl font-bold tracking-tight">
                        <span class="opacity-60" aria-hidden="true">
                            {% include 'components/ui/icon.twig' with {name: 'layers', class: 'h-4 w-4'} %}
                        </span>
                        {{ t('home.stack.title') }}
                    </h2>
                    <p class="mt-1 text-xs opacity-60">{{ t('home.stack.subtitle') }}</p>
                </div>

                <div class="grid gap-6 sm:grid-cols-2 lg:gap-8">
                    <div class="rounded-box border border-base-300/80 bg-base-200/30 p-4 space-y-4">
                        <h3 id="stack-backend" class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider opacity-60">
                            <span class="inline-flex shrink-0" aria-hidden="true">
                                {% include 'components/ui/icon.twig' with {name: 'server', class: 'h-3.5 w-3.5'} %}
                            </span>
                            {{ t('home.stack.backend') }}
                        </h3>
                        <dl class="space-y-3" aria-labelledby="stack-backend">
                            <div>
                                <dt class="text-sm font-semibold">PHP 8.4+</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.php') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">Slim 4</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.slim') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">PHP-DI</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.phpdi') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">slim/csrf</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.csrf') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">phpdotenv</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.dotenv') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">respect/validation</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.respect') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">Monolog</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.monolog') }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="rounded-box border border-base-300/80 bg-base-200/30 p-4 space-y-4">
                        <h3 id="stack-frontend" class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider opacity-60">
                            <span class="inline-flex shrink-0" aria-hidden="true">
                                {% include 'components/ui/icon.twig' with {name: 'monitor', class: 'h-3.5 w-3.5'} %}
                            </span>
                            {{ t('home.stack.frontend') }}
                        </h3>
                        <dl class="space-y-3" aria-labelledby="stack-frontend">
                            <div>
                                <dt class="text-sm font-semibold">Twig</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.twig') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">Tailwind CSS</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.tailwind') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">daisyUI 5</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.daisyui') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">HTMX</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.htmx') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">Alpine.js</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.alpine') }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="rounded-box border border-base-300/80 bg-base-200/30 p-4 space-y-4">
                        <h3 id="stack-datos" class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider opacity-60">
                            <span class="inline-flex shrink-0" aria-hidden="true">
                                {% include 'components/ui/icon.twig' with {name: 'database', class: 'h-3.5 w-3.5'} %}
                            </span>
                            {{ t('home.stack.data') }}
                        </h3>
                        <dl class="space-y-3" aria-labelledby="stack-datos">
                            <div>
                                <dt class="text-sm font-semibold">Eloquent ORM</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.eloquent') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">SQLite</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.sqlite') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">Phinx</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.phinx') }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="rounded-box border border-base-300/80 bg-base-200/30 p-4 space-y-4">
                        <h3 id="stack-desarrollo" class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider opacity-60">
                            <span class="inline-flex shrink-0" aria-hidden="true">
                                {% include 'components/ui/icon.twig' with {name: 'wrench', class: 'h-3.5 w-3.5'} %}
                            </span>
                            {{ t('home.stack.quality') }}
                        </h3>
                        <dl class="space-y-3" aria-labelledby="stack-desarrollo">
                            <div>
                                <dt class="text-sm font-semibold">PHPUnit</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.phpunit') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">PHPStan</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.phpstan') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">Whoops</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.whoops') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-semibold">Composer</dt>
                                <dd class="text-xs opacity-70">{{ t('home.tech.composer') }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>

            {# Columna derecha: Demos, Scaffolds y Requisitos. La ficha tiene dos
               estados y NINGUNO resuelve claves de demo sin instalar: con el demo
               puesto se traducen sus metadatos (`label`, `summary`, `why`, CLAVES
               de su catálogo, `lang/<locale>/<demo>.php`); sin instalar se usa
               `home.demo_available` del catálogo base y no se piden `summary` ni
               `why`, porque esas claves todavía no existen en el proyecto (S1).
               Se traduce acá, en el render, porque el array de módulos se arma una
               vez por proceso y el locale es por request. #}
            <div id="demos" class="flex flex-col gap-6 border-t-2 border-base-200 bg-base-300 p-6 sm:p-8 lg:col-span-2 lg:border-l lg:p-10">
                <div>
                    <h2 class="flex items-center gap-2 text-xl font-bold tracking-tight">
                        <span class="opacity-60" aria-hidden="true">
                            {% include 'components/ui/icon.twig' with {name: 'package', class: 'h-4 w-4'} %}
                        </span>
                        {{ t('home.modules.title') }}
                    </h2>
                    <p class="mt-1 text-xs opacity-60">{{ t('home.modules.subtitle') }}</p>
                </div>

                {% for module in demo_modules %}
                    <div class="rounded-box border border-base-300 bg-base-100 p-5 space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="flex items-center gap-2 text-base font-semibold">
                                    <span class="opacity-70" aria-hidden="true">
                                        {% include 'components/ui/icon.twig' with {name: module.icon, class: 'h-4 w-4'} %}
                                    </span>
                                    {% if module.installed %}
                                        {{ t('home.demo.title', {'%name%': t(module.label)|lower}) }}
                                    {% else %}
                                        {{ t('home.demo_available', {'%name%': module.demo}) }}
                                    {% endif %}
                                </h3>
                                {% if module.installed %}
                                    <p class="mt-1 text-xs opacity-70">{{ t(module.summary) }}</p>
                                    {% if module.why is defined and module.why %}
                                        <p class="mt-1 text-xs opacity-50">{{ t(module.why) }}</p>
                                    {% endif %}
                                {% endif %}
                            </div>
                            {% if module.installed %}
                                <span class="badge badge-success badge-sm shrink-0">{{ t('home.demo.installed') }}</span>
                            {% else %}
                                <span class="badge badge-ghost badge-sm shrink-0">{{ t('home.demo.optional') }}</span>
                            {% endif %}
                        </div>

                        {% if module.installed %}
                            <div class="pt-1">
                                {% include 'components/ui/button.twig' with {
                                    label: t('home.open_demo', {'%name%': t(module.label)|lower}),
                                    href: url(module.href),
                                    icon: 'arrow-right',
                                    icon_position: 'end',
                                    size: 'sm',
                                    extra_class: 'w-full'
                                } only %}
                            </div>
                            <div class="border-t border-base-300 pt-3">
                                <p class="mb-1 text-xs opacity-60">{{ t('home.demo.uninstall') }}</p>
                                <code class="block overflow-x-auto rounded border border-base-300 bg-base-200 px-2.5 py-1.5 font-mono text-xs">composer demo:{{ module.demo }}:remove</code>
                            </div>
                        {% else %}
                            <div>
                                <p class="mb-1 text-xs opacity-60">{{ t('home.demo.install') }}</p>
                                <code class="block overflow-x-auto rounded border border-base-300 bg-base-200 px-2.5 py-1.5 font-mono text-xs">composer demo:{{ module.demo }}:install</code>
                            </div>
                        {% endif %}
                    </div>
                {% endfor %}

                <div class="rounded-box border border-base-300 bg-base-100 p-5 space-y-3 mt-auto">
                    <h3 id="requirements-title" class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider opacity-60">
                        <span class="inline-flex shrink-0" aria-hidden="true">
                            {% include 'components/ui/icon.twig' with {name: 'check-circle', class: 'h-3.5 w-3.5'} %}
                        </span>
                        {{ t('home.requirements.title') }}
                    </h3>
                    <dl class="space-y-2 text-xs" aria-labelledby="requirements-title">
                        <div class="flex justify-between gap-2 border-b border-base-300/50 pb-1.5">
                            <dt class="font-medium">{{ t('home.requirements.envs') }}</dt>
                            <dd class="text-right opacity-70">{{ t('home.requirements.envs_value') }}</dd>
                        </div>
                        <div class="flex justify-between gap-2 border-b border-base-300/50 pb-1.5">
                            <dt class="font-medium">{{ t('home.requirements.php') }}</dt>
                            <dd class="opacity-70">8.4.1+</dd>
                        </div>
                        <div class="flex justify-between gap-2 border-b border-base-300/50 pb-1.5">
                            <dt class="font-medium">{{ t('home.requirements.extensions') }}</dt>
                            <dd class="opacity-70">pdo_sqlite, sqlite3, mbstring</dd>
                        </div>
                        <div class="flex justify-between gap-2 border-b border-base-300/50 pb-1.5">
                            <dt class="font-medium">{{ t('home.requirements.composer') }}</dt>
                            <dd class="opacity-70">2.x</dd>
                        </div>
                        <div class="flex justify-between gap-2 pb-0.5">
                            <dt class="font-medium">{{ t('home.requirements.browsers') }}</dt>
                            <dd class="text-right opacity-70">
                                <span>Chrome 111+</span>, <span>Safari 16.4+</span>, <span>Firefox 128+</span>
                            </dd>
                        </div>
                    </dl>
                    <p class="pt-2 border-t border-base-300 text-xs opacity-60">{{ t('home.requirements.note') }}</p>
                </div>
            </div>
        </div>
    </section>
{% endblock %}
```

`framework/scaffolds/tasks/resources/views/pages/tasks/_styles.twig`:

```twig
{# CSS propio del demo Tareas.

   Vive en el scaffold a propósito: `composer demo:tasks:remove` borra este archivo
   con el resto del demo, así que el shell no queda con CSS huérfano. El panel se
   intercambia por HTMX y no trae estilos: estas reglas ya están cargadas desde el
   <head> de la página.

   Para tu entidad, copia el bloque y cambia las clases propias. #}
<style>
    /* Filas alternadas para separar una tarea de la siguiente; el tono sale de los
       tokens del tema, así que sirve en claro y en oscuro. */
    .task-list > li:nth-child(odd) {
        background: color-mix(in oklab, var(--color-base-200) 45%, var(--color-base-100));
    }
    .task-list > li:hover {
        background: var(--color-base-300);
    }

    /* En reposo el borde usa `base-300` y el foco el color primario del sistema.
       El `!important` gana sobre las reglas de daisyUI para el mismo input. */
    #alta-tarea input {
        border-color: var(--color-base-300);
    }
    #alta-tarea input:focus,
    #alta-tarea input:focus-visible {
        outline: 2px solid var(--color-primary) !important;
        outline-offset: 2px;
        border-color: var(--color-primary) !important;
        box-shadow: none !important;
    }

    /* Con "reducir movimiento" el tooltip pierde la transición. `!important`
       porque Alpine aplica las x-transition como estilo inline del nodo. */
    @media (prefers-reduced-motion: reduce) {
        .tooltip-estado {
            transition: none !important;
        }
    }
</style>
```

`framework/scaffolds/tasks/resources/views/pages/tasks/index.twig`:

```twig
{# Página del demo Tareas: el formulario de alta y el panel que se intercambia.

   Capa vista. La renderiza `TaskController::respond()` como página completa; el
   swap de HTMX recibe `_panel.twig`, que esta página incluye. `_styles.twig` viaja
   con la página y se borra al desinstalar el demo.

   Para tu entidad, copia este archivo y cambia el formulario y el panel. #}
{% extends 'layouts/app.twig' %}

{% block title %}{{ t('tasks.title') }}{% endblock %}

{# `_styles.twig` viaja con el demo: si se desinstala, el archivo se borra con el
   resto del scaffold y el shell no queda con reglas huérfanas. #}
{% block styles %}{% include 'pages/tasks/_styles.twig' %}{% endblock %}

{% block content %}
    <section class="card border border-base-300 bg-base-100">
        <div class="card-body gap-4">
            <div>
                <h1 class="flex items-center gap-2 text-2xl font-bold">
                    <span class="opacity-60" aria-hidden="true">
                        {% include 'components/ui/icon.twig' with {name: 'tasks', class: 'h-5 w-5'} %}
                    </span>
                    {{ t('tasks.heading') }}
                </h1>
                <p class="mt-1 text-sm opacity-70">
                    {{ t('tasks.subtitle') }}
                </p>
            </div>

    {# El alta vive fuera de `#tareas-panel`, así que el swap no la toca: el input
       se limpia desde acá, y sólo cuando el alta salió bien. #}
    {# La condición es el status y no `event.detail.successful`: un fallo de
       validación responde 422 y ese 422 sí swapea, así que la bandera sería
       verdadera justo cuando lo tipeado es lo único que el usuario tiene. #}
    {# `maxlength` alinea el navegador con el `max:120` del controlador. #}
    {# `hx-disabled-elt` apaga sólo el submit mientras hay un request en vuelo: sin
       eso un doble click crea dos tareas, y el input conserva el foco. El selector
       lleva el id porque htmx resuelve un selector pelado contra el documento. #}
    {# La posición viaja en la URL del form: el alta no manda `per_page` en el
       cuerpo, así que sin esto crear desde "25 por página" devuelve la lista en 10.
       La página es 1 a propósito: la tarea nueva queda arriba. #}
    {# `method` y `action` no son redundantes con `hx-post`: htmx intercepta el
       submit, pero sin JS el formulario tiene que poder enviarse solo. #}
    <form id="alta-tarea" hx-post="{{ url('/tasks') }}?page=1&per_page={{ pagination.per_page }}"
          method="post" action="{{ url('/tasks') }}?page=1&per_page={{ pagination.per_page }}"
          hx-target="#tareas-panel" hx-swap="outerHTML"
          hx-on::after-request="if (event.detail.xhr.status === 200) this.reset()"
          hx-disabled-elt="#alta-tarea button"
          class="join mb-6 w-full">
        {% include 'components/form/csrf.twig' %}
        {% include 'components/form/field.twig' with {
            id: 'task-title-new',
            name: 'title',
            label: t('tasks.new'),
            placeholder: t('tasks.new'),
            required: true,
            maxlength: 120,
            field_class: 'contents',
            label_class: 'sr-only',
            input_class: 'input join-item w-full'
        } only %}
        {% include 'components/ui/button.twig' with {
            label: t('tasks.add'),
            type: 'submit',
            icon: 'plus',
            extra_class: 'join-item gap-2'
        } only %}
    </form>

    {% include 'pages/tasks/_panel.twig' %}
        </div>
    </section>
{% endblock %}
```

`framework/scaffolds/tasks/resources/views/pages/tasks/_panel.twig` — **la unidad de intercambio de HTMX**:

```twig
{# Región de la pantalla del demo: todo lo que se intercambia en cada acción.

   Capa vista. `TaskController::respond()` la devuelve como respuesta de HTMX e
   `index.twig` la incluye en la carga completa. Es el destino de todos los
   `hx-target` de la demo, así que su contenido tiene que poder vivir solo.

   Para tu entidad, copia este archivo y cambia la lista y la paginación. #}
{# `tabindex="-1"` hace del panel un destino de foco programático sin entrar en el
   orden de tabulación: es donde `restoreFocusAfterSwap()` deja el foco cuando el
   control que disparó la acción ya no existe. #}
{# La utilidad de foco apagado va sólo acá: el panel no es un control y el anillo
   alrededor de la región no informa nada. Los controles conservan el suyo. #}
<div id="tareas-panel" tabindex="-1" class="focus:outline-none" hx-disabled-elt="#tareas-panel button">
    {# Estado del listado, ya validado por `ListQuery`: el mismo mapa que serializa
       `url()`. `estado_sin_orden` deja afuera `sort`/`dir` para que los encabezados
       ordenables los reemplacen sin duplicarlos; `estado_lista` los incluye y viaja
       como hidden cuando se cambia el tamaño de página. #}
    {% set estado_sin_orden = {} %}
    {% if list_query.search() is not null %}{% set estado_sin_orden = estado_sin_orden|merge({'q': list_query.search()}) %}{% endif %}
    {% for nombre, valor in list_query.filters() %}{% set estado_sin_orden = estado_sin_orden|merge({(nombre): valor}) %}{% endfor %}
    {% set estado_lista = estado_sin_orden|merge({'sort': list_query.sort(), 'dir': list_query.direction()}) %}

    {# GET puro, sin JS: un formulario GET reemplaza la query del action, así que
       el orden efectivo viaja en dos hidden y la búsqueda y el filtro como campos.
       El botón manda el formulario; no agrega ninguno de más.

       Encima, htmx lo dispara en vivo: `input changed delay:400ms` es el
       debounce nativo (no un timer casero), `change` cubre el select y `search`
       la × del `type="search"`. `hx-push-url` mantiene la URL como estado
       compartible y `hx-target` reemplaza sólo el panel.

       `id` + `hx-preserve` son la mitad del patrón: el formulario vive DENTRO de
       la región que se cambia, así que sin `hx-preserve` cada respuesta lo
       reemplazaría y el input perdería el foco y el caret mientras se escribe.
       Con él, htmx deja el nodo que ya está en el DOM. El id tiene que ser único
       en la página: `hx-preserve` se resuelve por id. #}
    <div class="mb-4 flex flex-wrap items-end gap-2">
        <form method="get" action="{{ url('/tasks') }}" id="tasks-search-form" role="search"
              class="flex flex-wrap items-end gap-2"
              hx-get="{{ url('/tasks') }}"
              hx-trigger="input changed delay:400ms, change from:select, search"
              hx-target="#tareas-panel"
              hx-swap="outerHTML"
              hx-push-url="true"
              hx-preserve="true">
            {% if list_query.sort() is not null %}
                <input type="hidden" name="sort" value="{{ list_query.sort() }}">
                <input type="hidden" name="dir" value="{{ list_query.direction() }}">
            {% endif %}
            {% include 'components/form/field.twig' with {
                id: 'task-search',
                name: 'q',
                type: 'search',
                label: t('tasks.search_placeholder'),
                value: list_query.search()|default(''),
                placeholder: t('tasks.search_placeholder'),
                label_class: 'sr-only',
                field_class: 'contents',
                input_class: 'input w-full sm:w-64'
            } only %}
            <label class="flex items-center gap-2">
                <span class="text-sm font-semibold">{{ t('tasks.filter_status') }}</span>
                <select name="status" class="select">
                    <option value="">{{ t('tasks.filter_all') }}</option>
                    {% for valor, etiqueta in {'pendiente': t('tasks.status_pending'), 'completado': t('tasks.status_done')} %}
                        <option value="{{ valor }}"{% if list_query.filters().status|default('') == valor %} selected{% endif %}>{{ etiqueta }}</option>
                    {% endfor %}
                </select>
            </label>
            {% include 'components/ui/button.twig' with {
                label: t('tasks.search'),
                type: 'submit'
            } only %}
        </form>

        {# Limpiar es un enlace normal a la ruta sin estado: navega de verdad, no
           hace un swap, así el input vuelve vacío sin JS extra. Va FUERA del
           formulario a propósito: el formulario se conserva con `hx-preserve`,
           y este control depende de `active()`, que cambia en cada respuesta. #}
        {% if list_query.active() %}
            {% include 'components/ui/button.twig' with {
                label: t('tasks.clear'),
                variant: 'ghost',
                href: url('/tasks'),
                aria_label: t('tasks.clear_aria')
            } only %}
        {% endif %}
    </div>

    {# Encabezados ordenables: la lista es un `<ul>` (components/list/simple.twig),
       así que una fila con `role="table"`/`columnheader` es lo que hace válido
       `aria-sort`. El enlace conserva búsqueda y filtro y cambia sólo sort/dir. #}
    <div role="table" aria-label="{{ t('tasks.sort_label') }}" class="mb-2">
        <div role="row" class="flex items-center gap-4 text-sm font-semibold">
            {% for columna, datos in {
                'title': {'etiqueta': t('tasks.sort_title'), 'defecto': 'asc'},
                'created_at': {'etiqueta': t('tasks.sort_created'), 'defecto': 'desc'}
            } %}
                {% set activa = list_query.sort() == columna %}
                {% set siguiente = activa
                    ? (list_query.direction() == 'asc' ? 'desc' : 'asc')
                    : datos.defecto %}
                {% set aria = activa
                    ? (list_query.direction() == 'asc' ? 'ascending' : 'descending')
                    : 'none' %}
                <div role="columnheader" aria-sort="{{ aria }}" class="flex items-center gap-1">
                    <a class="link link-hover" href="{{ (url('/tasks') ~ '?' ~ (estado_sin_orden|merge({'sort': columna, 'dir': siguiente})|url_encode))|raw }}">{{ datos.etiqueta }}</a>
                    {% if activa %}
                        {% include 'components/ui/icon.twig' with {
                            name: 'arrow-right',
                            class: 'h-3 w-3 ' ~ (list_query.direction() == 'asc' ? '-rotate-90' : 'rotate-90')
                        } only %}
                    {% endif %}
                </div>
            {% endfor %}
        </div>
    </div>

    {# `hx-disabled-elt` se declara una vez en la región y las filas lo heredan: htmx
       resuelve el atributo subiendo por los ancestros. Sin esto, un doble click en
       cualquier botón de fila dispara dos veces la misma mutación. #}
    {# Por qué el selector lleva el id: `find` se resuelve contra el botón que
       dispara, que no tiene botones adentro, y un selector pelado se resuelve
       contra el documento entero. Con el prefijo, el alcance es este panel. #}
    {# Sólo se apagan los botones: un enlace no entiende `disabled` y quedaría
       pintado como muerto pero clickeable, y cambiar de página o de tamaño es
       navegación, no una mutación que se pueda duplicar. #}
    {# Fallback de página completa: sin `HX-Request` no hay evento de htmx que
       escuchar, así que el aviso va inline. Con htmx los dos banners llegan en
       null y el mensaje viaja en `HX-Trigger-After-Swap`: un aviso, un canal. #}
    {% if flash_error %}
        {% include 'components/feedback/alert.twig' with {
            variant: 'error',
            message: flash_error,
            extra_class: 'mb-4'
        } only %}
    {% endif %}
    {% if flash_success %}
        {% include 'components/feedback/alert.twig' with {
            variant: 'success',
            message: flash_success,
            extra_class: 'mb-4'
        } only %}
    {% endif %}

    <div id="lista-tareas">
        {% include 'pages/tasks/_list.twig' %}
    </div>

    {# Paginación dentro del swap: viaja actualizada con cada acción. El action es
       la ruta pelada y `estado_lista` son los hidden que conservan búsqueda, orden
       y filtro cuando se cambia el tamaño de página. #}
    {% include 'components/pagination/simple.twig' with {
        pagination: pagination,
        target: '#tareas-panel',
        label: t('tasks.pagination_label'),
        action: url('/tasks'),
        params: estado_lista
    } %}
</div>
```

> **Por qué el panel y no la lista pelada.** El flash se escribe en la sesión durante el POST, pero `flash_error` se renderiza aquí, no en el layout. Si el POST devolviera `_list.twig` y HTMX lo inyectara dentro de `#lista-tareas`, el mensaje se escribiría en la sesión y nunca se vería — y peor, `Flash::get('error')` en `index()` lo consumiría igual en el siguiente full page load, así que tampoco aparecería después. Devolviendo el panel completo con `hx-swap="outerHTML"`, el flash y la lista viajan en el mismo swap.
>
> **Un solo mecanismo de notificación por ámbito.** Las validaciones de negocio viajan por el servidor en el mismo swap. El fallo CSRF **no puede** usar ese camino (el POST se corta antes del controlador y HTMX no hace swap con un 400): usa el header `HX-Trigger` que escucha el layout. Si borras el listener quedas con el fallo silencioso original.

`framework/scaffolds/tasks/resources/views/pages/tasks/_list.twig`:

```twig
{# Filas del listado del demo: el embed que pinta cada tarea y su modo edición.

   Capa vista. `_panel.twig` lo incluye dentro de `#tareas-panel`, así que viaja en
   cada swap. Cada fila decide su forma con `editing_id`: lista normal o formulario
   en línea.

   Para tu entidad, copia el archivo y cambia los campos de la fila. #}
{# Posición de la lista (página y tamaño) que arrastra toda acción de fila: sin esto,
   tocar una fila desde la página 2 re-renderiza la 1 y el usuario pierde la fila que
   tocó. Se arma una sola vez y todas las URLs de fila la usan tal cual, pasada por
   `list_query.url()`: así la búsqueda, el orden y el filtro también sobreviven a la
   acción, y con una URL sin estado el resultado es la misma cadena de siempre. #}
{% set posicion = 'page=' ~ pagination.current_page ~ '&per_page=' ~ pagination.per_page %}
{# El query va con `|raw` para que el `&` salga literal; la cadena sale de dos enteros
   de `Pagination`, nunca de texto del usuario. La ruta pasa por `url()`, que le
   aplica el prefijo de despliegue. #}
{# `data-focus-key` en cada control de acción: el swap de la región se lleva el nodo
   que tenía el foco, y el script del shell busca esta clave en el markup nuevo para
   devolverlo. Sale del id de la tarea, lo único estable entre un render y otro. #}
{% embed 'components/list/simple.twig' with {
    items: tasks,
    empty: t('tasks.empty'),
    list_class: 'space-y-2 task-list'
} %}
    {% block row %}
        {% set task = item %}
        {% if editing_id is defined and editing_id == task.id %}
            <li class="rounded-box border border-base-300 bg-base-100 p-3">
                {# `flex-wrap`: el mensaje de error viaja en su propia línea en vez
                   de robarle ancho al input y a los botones en móvil. #}
                <form hx-put="{{ list_query.url(url('/tasks/' ~ task.id) ~ '?' ~ posicion)|raw }}"
                      hx-target="#tareas-panel"
                      hx-swap="outerHTML"
                      class="flex flex-wrap items-center gap-2">
                    {% include 'components/form/csrf.twig' %}
                    {# En un fallo de validación se repinta lo tipeado
                       (`editing_title`), no el valor guardado; Twig autoescapea, así
                       que comillas o etiquetas tipeadas salen neutrales. #}
                    {# El label va oculto pero existe: el título ya está en `value` y
                       usarlo como nombre lo anunciaría dos veces. La clave
                       `edit-<id>` repite la del botón: el foco aterriza en el campo. #}
                    {# `error` se pasa explícito porque el include usa `only`, y
                       `error_class` manda el mensaje a su propia línea. `errors.title`
                       sólo existe tras un fallo de validación; si no, queda en null. #}
                    {% include 'components/form/field.twig' with {
                        id: 'task-title-' ~ task.id,
                        name: 'title',
                        label: t('tasks.field_title'),
                        value: editing_title is defined and editing_title is not null ? editing_title : task.title,
                        required: true,
                        maxlength: 120,
                        field_class: 'contents',
                        label_class: 'sr-only',
                        input_class: 'input input-sm w-full',
                        data_focus_key: 'edit-' ~ task.id,
                        error: errors.title|default(null),
                        error_class: 'text-error text-sm w-full'
                    } only %}
                    {% include 'components/ui/button.twig' with {
                        label: t('tasks.save'),
                        type: 'submit',
                        icon: 'check',
                        icon_class: 'h-3.5 w-3.5',
                        size: 'sm',
                        extra_class: 'gap-1.5',
                        data_focus_key: 'save-' ~ task.id
                    } only %}
                    {# Cancelar vuelve a la página desde la que se entró a editar. #}
                    {% include 'components/ui/button.twig' with {
                        label: t('tasks.cancel'),
                        variant: 'ghost',
                        size: 'sm',
                        icon: 'x',
                        icon_class: 'h-3.5 w-3.5',
                        extra_class: 'gap-1.5',
                        hx_get: list_query.url(url('/tasks') ~ '?' ~ posicion),
                        hx_target: '#tareas-panel',
                        hx_swap: 'outerHTML',
                        data_focus_key: 'cancel-' ~ task.id
                    } only %}
                </form>
            </li>
        {% else %}
            <li class="flex items-center justify-between gap-2 rounded-box border border-base-300 bg-base-100 p-3">
                {# `items-start` alinea el disparador de estado con la primera línea
                   del título; centrado contra el bloque caería sobre el renglón del
                   medio en un título largo. `-mt-0.5` compensa el renglón corto. #}
                <span class="flex min-w-0 items-start gap-2 {{ task.status == 'completado' ? 'opacity-80' : '' }}">
                    {# Icono de estado: `icon-success` e `icon-pending` salen de los
                       tokens `--ink-*` del layout, que contrastan en los dos temas.
                       El estado no se escribe al lado del título. #}
                    {# Es un tooltip por click y no `title=` nativo: en táctil no hay
                       hover. `aria-label` lleva el texto completo para el lector y el
                       recuadro es puramente visual (`aria-hidden`). #}
                    {% set estado_texto = task.status == 'completado'
                        ? (task.completed_at
                            ? t('tasks.status_done_at', {'%date%': task.completed_at|localdate('numeric_time')})
                            : t('tasks.status_done'))
                        : t('tasks.status_pending') %}
                    {# `-mt-0.5` centra el icono de 20px sobre el primer renglón
                       (24px). Sin esto quedaría 2px por debajo del centro óptico. #}
                    {# Cierre al perder el foco: `focusout` burbujea, así que un handler
                       aquí cubre al botón, y el guard `$el.contains(...)` evita cerrar
                       cuando el foco se mueve entre dos nodos de adentro. #}
                    <span class="relative -mt-0.5 inline-flex shrink-0"
                          x-data="{ open: false }"
                          @click.outside="open = false"
                          @keydown.escape="open = false"
                          @focusout="if (!$el.contains($event.relatedTarget)) open = false">
                        {# Es un `<button>` de verdad: focus y Enter/Space lo abren
                           igual que un click, sin listeners de teclado a mano. #}
                        {# El anillo de foco va sin color: daisyUI no trae
                           `outline-<color>`, así que el color cae en `currentColor`,
                           que contrasta en los dos temas. #}
                        {# Área de toque: el svg solo daba 20px, bajo el mínimo de
                           24×24 (WCAG 2.5.8). El `p-1` lleva el control a 28×28. #}
                        <button type="button"
                                class="flex cursor-help items-center justify-center rounded-full p-1 focus-visible:outline-2 focus-visible:outline-offset-2"
                                @click="open = !open"
                                :aria-expanded="open ? 'true' : 'false'"
                                aria-label="{{ estado_texto }}">
                            {% if task.status == 'completado' %}
                                {% include 'components/ui/icon.twig' with {name: 'tasks', class: 'h-5 w-5 icon-success'} %}
                            {% else %}
                                {% include 'components/ui/icon.twig' with {name: 'clock', class: 'h-5 w-5 icon-pending'} %}
                            {% endif %}
                        </button>
                        {# `tooltip-estado` es el gancho para apagar la transición con
                           "reducir movimiento"; su override vive en `_styles.twig`.
                           `aria-hidden` se queda porque el texto ya va en `aria-label`. #}
                        <span x-cloak
                              x-show="open"
                              x-transition.opacity.duration.150ms
                              role="tooltip"
                              aria-hidden="true"
                              class="tooltip-estado pointer-events-none absolute left-0 top-full z-20 mt-1 whitespace-nowrap rounded-box border border-base-300 bg-base-100 px-2 py-1 text-xs shadow-md">
                            {{ estado_texto }}
                        </span>
                    </span>
                    {# `min-w-0` y `break-words`: un título de 120 caracteres sin
                       espacios es un solo token; sin esto el flex no puede achicar
                       la fila y a 320px aparece scroll horizontal. #}
                    <span class="min-w-0 break-words">{{ task.title }}</span>
                </span>
                {# Acciones como iconos con `components/ui/button.twig`: ancho fijo,
                   sin texto visible pero con `aria-label` y `title`, y `shrink-0`
                   para conservar el ancho en móvil. #}
                <div class="flex shrink-0 gap-1">
                    {# Toggle: HTMX intercambia el panel completo, y `?posicion` hace
                       que la respuesta se repinte en la misma página. #}
                    {% include 'components/ui/button.twig' with {
                        label: '',
                        variant: 'ghost',
                        size: 'sm',
                        icon: task.status == 'completado' ? 'rotate' : 'check',
                        extra_class: 'btn-square size-9 ' ~ (task.status == 'completado' ? 'icon-success' : ''),
                        aria_label: task.status == 'completado' ? t('tasks.mark_pending') : t('tasks.mark_done'),
                        title: task.status == 'completado' ? t('tasks.mark_pending') : t('tasks.mark_done'),
                        hx_post: list_query.url(url('/tasks/' ~ task.id ~ '/toggle') ~ '?' ~ posicion),
                        hx_target: '#tareas-panel',
                        hx_swap: 'outerHTML',
                        hx_headers: {'csrf_name': csrf_name, 'csrf_value': csrf_value}|json_encode,
                        data_focus_key: 'toggle-' ~ task.id
                    } only %}
                    {% include 'components/ui/button.twig' with {
                        label: '',
                        variant: 'ghost',
                        size: 'sm',
                        icon: 'pencil',
                        extra_class: 'btn-square size-9',
                        aria_label: t('tasks.edit'),
                        title: t('tasks.edit'),
                        hx_get: list_query.url(url('/tasks/' ~ task.id ~ '/edit') ~ '?' ~ posicion),
                        hx_target: '#tareas-panel',
                        hx_swap: 'outerHTML',
                        data_focus_key: 'edit-' ~ task.id
                    } only %}
                    {% include 'components/ui/button.twig' with {
                        label: '',
                        variant: 'ghost',
                        size: 'sm',
                        icon: 'trash',
                        extra_class: 'btn-square size-9 icon-error',
                        aria_label: t('tasks.delete'),
                        title: t('tasks.delete'),
                        data_focus_key: 'delete-' ~ task.id,
                        data_modal_open: 'task-delete-' ~ task.id
                    } only %}
                </div>

            {# Confirmación con el modal compartido: se abre por DOM porque el botón y
               el dialog viven en la misma fila. En éxito el swap reemplaza la región y
               el dialog sale del DOM; en un 400 (CSRF) no hay swap y avisa el toast. #}
            {% embed 'components/ui/modal.twig' with {
                id: 'task-delete-' ~ task.id,
                title: t('tasks.delete_title')
            } %}
                {% block body %}
                    <p class="py-3 opacity-70">{{ task.title }}</p>
                    <div class="modal-action">
                        {% include 'components/ui/button.twig' with {
                            label: t('tasks.cancel'),
                            variant: 'ghost',
                            icon: 'x',
                            type: 'button',
                            extra_class: 'gap-1.5',
                            data_modal_close: true
                        } only %}
                        {% include 'components/ui/button.twig' with {
                            label: t('tasks.delete_confirm'),
                            variant: 'error',
                            icon: 'trash',
                            extra_class: 'gap-1.5',
                            hx_delete: list_query.url(url('/tasks/' ~ task.id) ~ '?' ~ posicion),
                            hx_headers: {'csrf_name': csrf_name, 'csrf_value': csrf_value}|json_encode,
                            hx_target: '#tareas-panel',
                            hx_swap: 'outerHTML',
                            data_focus_key: 'delete-' ~ task.id
                        } only %}
                    </div>
                {% endblock %}
            {% endembed %}
            </li>
        {% endif %}
    {% endblock %}
{% endembed %}
```

> **`editing_id` gobierna la fila, `editing_title` conserva lo tipeado.** Sin `editing_id` la lista no sabe cuál fila va en formulario; sin `editing_title`, en fallo de validación el input se repintaría con el valor guardado y el usuario perdería lo escrito junto con el error.
>
> **El form de edición lleva sus propios tokens.** Aparece y desaparece con cada swap dentro del panel: no puede depender de los hidden de `#alta-tarea`, que queda fuera. Por eso incluye `components/form/csrf.twig` con los tokens de cada render.
>
> **`hx-put` manda el body como `application/x-www-form-urlencoded`** (default de htmx para no-GET) y `addBodyParsingMiddleware()` lo parsea igual que un POST. No hace falta `_METHOD` oculto: la ruta ya es `PUT`.
>
> **Acciones como iconos, con el texto en `aria-label` + `title`.** Tres botones con texto ("Completar" + "Editar" + "Eliminar") se comían media fila y en móvil empujaban el título a un renglón. Ahora son `btn btn-square`: el ancho es fijo y el texto no desaparece — sigue en `aria-label` (lector de pantalla) y en `title` (tooltip nativo). `shrink-0` en el contenedor: en pantallas angostas se comprimen los iconos, no el título. No se usa el `tooltip` de daisyUI porque tres tooltips CSS vecinos se superponen al pasar el mouse entre botones. Los `svg` son inline: cero requests y heredan `currentColor`, así que el claro/oscuro sale gratis.
>
> **El borrado se confirma con un `<dialog class="modal">` de daisyUI, no con `hx-confirm`.** `hx-confirm` es `window.confirm()`: bloquea el hilo, no se estiliza y no se puede probar sin navegador. El `<dialog>` es nativo (sin JS de terceros ni estado Alpine), se abre por DOM desde el botón de la misma fila, y como vive dentro del panel, en éxito el swap se lo lleva puesto: no hay nada que cerrar a mano. En 400 (CSRF) no hay swap: queda abierto y suena el toast. Cancelar es `<form method="dialog">`; el click afuera, `modal-backdrop`.
>
> **`hx-headers` en el botón Borrar del modal: sin él, eliminar no borra nada.** `Guard` valida el token también en `DELETE`, y el botón no está dentro de un `<form>` con los hidden. Un `hx-delete` a secas cae en el failure handler: **400**, tarea intacta, cero error visible. `Guard` solo mira `getParsedBody()` y headers (nunca query string), y htmx manda los params del DELETE al query string (`methodsThatUseUrlParams`) — por eso los tokens van en headers y **no** con `hx-include`. Medido:
>
> | Dónde van los tokens del DELETE | Resultado medido |
> |---|---|
> | query string (`?csrf_name=…&csrf_value=…`) | **400** + `HX-Trigger: {"csrf":"…"}` |
> | headers `csrf_name` / `csrf_value` | **200**, la tarea desaparece |
>
> **El toggle es un `POST` que devuelve el panel entero.** `hx-post="/tasks/{id}/toggle"` con `hx-swap="outerHTML"` sobre `#tareas-panel` y tokens por `hx-headers` (el botón no está en un form: mismo motivo que el DELETE). No alcanza con swapear el botón solo: cambiar el estado mueve también la fila entera y los contadores de la paginación.
>
> **El estado vive en un tooltip, no escrito al lado del título.** "Pendiente" / "Completada el 14/08/2026 22:31" en la fila le robaba ancho al título en móvil, y es un dato que sólo se busca cuando interesa. Ahora el icono es un `<button>` que abre un globito **por click** (Alpine `x-data="{ open: false }"`; se cierra con `@click.outside` o `@keydown.escape`): en táctil no existe el hover, así que `title=` nativo no serviría, y el `tooltip` de daisyUI es CSS-hover. El texto completo va en `aria-label` del botón (`:aria-expanded` refleja si está abierto) y el globo es puramente visual: `aria-hidden` + `pointer-events-none`, para que no se quede con el click que debería cerrarlo. El icono es entonces la única señal de estado, así que el pendiente usa `icon-pending` (una tinta propia definida en el layout) y el completado `icon-success`: `text-base-content/40` quedaba bajo el piso de 4.5:1 y `text-base-400` no existe en daisyUI 5 (salía a full contraste, más pesado que el verde).
>
> **`index()` también responde distinto para htmx** (cap. 9): los botones "Editar" y "Cancelar" piden `GET /tasks/...`/`GET /tasks` esperando la región. Sin el branch, htmx metería un `<html>` completo dentro del panel.

`public/index.php` (ya mostrado en el cap. 13):

```php
<?php

declare(strict_types=1);

// Los warnings/notices no se imprimen en HTML: filtran rutas absolutas y pueden
// romper la sesión o el stream de una respuesta. Van al log, no al navegador.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// El SAPI agrega X-Powered-By aunque la respuesta sea PSR-7. Quitarlo no cambia
// el comportamiento y reduce la huella del stack.
header_remove('X-Powered-By');

$app = require __DIR__ . '/../bootstrap/app.php';
$app->run();
```

### 16.1 Paginación reutilizable estilo Laravel

Nada de `get()` pelado en listados (cap. 18.3): cada render trae su slice + metadata. Y sin `illuminate/pagination` a propósito — ese paquete exige `php ^8.3` y subiría el piso de todo el proyecto solo por un objeto cuyos links igual renderizamos nosotros. Son las mismas 2 queries que hace `paginate()` por dentro (count + slice), a mano:

`framework/Http/Pagination.php`:

```php
<?php

declare(strict_types=1);

namespace Framework\Http;

use Illuminate\Database\Eloquent\Builder;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Paginación server-side sobre un query Eloquent, sin `illuminate/pagination`.
 *
 * Hace solo lo que la interfaz necesita: cuenta el total, recorta la página pedida
 * y arma la metadata que consume `components/pagination/simple.twig`. No conoce el
 * request; `fromRequest()` es la única puerta que lee el query string, y existe
 * para que los controladores de listado no repitan el cálculo de defaults.
 */
final class Pagination
{
    public const DEFAULT_PER_PAGE = 10;

    /** @var int[] */
    public const ALLOWED_PER_PAGE = [5, 10, 25, 50, 100];

    public const WINDOW_SIZE = 5;

    /**
     * Pagina un query ya construido y devuelve `items` más la metadata del paginador.
     *
     * Clona el query dos veces para que `count()` y `get()` no compartan estado: el
     * `LIMIT` que agrega `forPage()` no debe contaminar el conteo. La página pedida
     * se recorta al rango real, de modo que una URL con `page=999` muestra la última
     * página en lugar de una lista vacía. `$baseUrl` viaja en el resultado porque el
     * paginador lo necesita para armar sus enlaces.
     *
     * @param string $baseUrl destino de los enlaces, ya resuelto con Url::path()
     *
     * @return array{items: \Illuminate\Support\Collection, total: int, per_page: int, current_page: int, last_page: int, from: int, to: int, base_url: string, page_url_base: string, pages: array, allowed_per_page: int[]}
     */
    public static function paginate(Builder $query, int $page, int $perPage, string $baseUrl): array
    {
        $perPage = self::clampPerPage($perPage);

        $total = (int) (clone $query)->count();
        $lastPage = (int) max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);

        $items = (clone $query)->forPage($page, $perPage)->get();

        return [
            'items'        => $items,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => $lastPage,
            'from'         => $total === 0 ? 0 : ($page - 1) * $perPage + 1,
            'to'           => $total === 0 ? 0 : min($page * $perPage, $total),
            'base_url'     => $baseUrl,
            // La base ya trae elegido el separador (`?` o `&`): la plantilla
            // agrega `page=…&per_page=…` sin adivinar la forma de la URL.
            'page_url_base'   => self::pageUrlBase($baseUrl),
            'pages'        => self::window($page, $lastPage),
            // Los tamaños viajan con la paginación para que la plantilla no
            // mantenga su propia copia de la lista blanca.
            'allowed_per_page' => self::ALLOWED_PER_PAGE,
        ];
    }

    /**
     * URL de una página concreta, conservando la query string de la base.
     *
     * `$baseUrl` puede venir de `ListQuery::url()` y traer búsqueda, orden o
     * filtros; el enlace no puede perderlos. Para una base sin query string el
     * resultado es idéntico al que la plantilla concatenaba a mano.
     */
    public static function pageUrl(string $baseUrl, int $page, int $perPage): string
    {
        return self::pageUrlBase($baseUrl) . 'page=' . $page . '&per_page=' . $perPage;
    }

    /**
     * Base de los enlaces de página: la URL recibida con el separador de query
     * ya elegido (`?` si no trae query string, `&` si ya trae).
     */
    private static function pageUrlBase(string $baseUrl): string
    {
        if (str_ends_with($baseUrl, '?') || str_ends_with($baseUrl, '&')) {
            return $baseUrl;
        }

        return $baseUrl . (str_contains($baseUrl, '?') ? '&' : '?');
    }

    /**
     * Pagina leyendo `page` y `per_page` del query string.
     *
     * Es el atajo de los controladores de listado: `page` ausente vale 1, `per_page`
     * ausente vale `DEFAULT_PER_PAGE` y el recorte final lo decide `paginate()`. Al
     * centralizar esa lectura, los defaults y los límites no pueden desincronizarse
     * entre pantallas.
     *
     * @param string $baseUrl destino de los enlaces, ya resuelto con Url::path()
     *
     * @return array{items: \Illuminate\Support\Collection, total: int, per_page: int, current_page: int, last_page: int, from: int, to: int, base_url: string, page_url_base: string, pages: array, allowed_per_page: int[]}
     */
    public static function fromRequest(Builder $query, ServerRequestInterface $request, string $baseUrl): array
    {
        $params = $request->getQueryParams();

        return self::paginate(
            $query,
            (int) ($params['page'] ?? 1),
            (int) ($params['per_page'] ?? self::DEFAULT_PER_PAGE),
            $baseUrl
        );
    }

    /**
     * Reduce un tamaño de página pedido por el usuario a uno de la lista blanca.
     *
     * `per_page` llega del query string y puede ser cualquier valor; uno no previsto
     * cae en `DEFAULT_PER_PAGE` en vez de producir un listado enorme o una división
     * por cero en el cálculo de páginas.
     */
    public static function clampPerPage(mixed $value): int
    {
        $value = (int) $value;

        return in_array($value, self::ALLOWED_PER_PAGE, true)
            ? $value
            : self::DEFAULT_PER_PAGE;
    }

    /**
     * Ventana de `WINDOW_SIZE` páginas consecutivas, centrada en la actual.
     *
     * La ventana se corre para no salirse de los extremos: cerca de la primera o de
     * la última página se muestran igual cinco números. Los saltos largos quedan
     * cubiertos por los enlaces de primera/última del paginador, así que la vista no
     * necesita puntos suspensivos.
     *
     * @return list<int>
     */
    public static function window(int $current, int $last): array
    {
        if ($last <= self::WINDOW_SIZE) {
            return range(1, $last);
        }

        $start = max(1, min($current - 2, $last - self::WINDOW_SIZE + 1));

        return range($start, $start + self::WINDOW_SIZE - 1);
    }
}
```

En el controlador, un método privado por ruta listada (la página y el tamaño salen del query string, que mandan tanto el navegador como los links HTMX):

```php
    private function pageData(Request $request): array
    {
        $listing = Pagination::fromRequest(
            Task::orderByDesc('id'),
            $request,
            // Con el prefijo de APP_BASE_PATH ya aplicado: base_url es la
            // fuente de la paginación y del HX-Push-Url.
            Url::path('/tasks')
        );

        return [
            'tasks'      => $listing['items'],
            'pagination' => $listing,
        ];
    }
```

Cada acción lo mezcla (`$this->pageData($request) + ['editing_id' => ...]`): full y swap llevan su slice al día. El controlador no lee el query string: `Pagination::fromRequest()` toma `page`/`per_page`, los castea a `(int)` y delega en `paginate()`, que clampea — pasar el string crudo a un `int` bajo `strict_types` es `TypeError`, y ese casteo vive en el helper, no repetido en cada pantalla.

`resources/views/components/pagination/simple.twig` (portable: sin ids ni rutas propias, todo por params — `pagination`, `target` obligatorio, `swap`/`show_size` opcionales; así sirve en cualquier ruta sin cambios):

```twig
{# Paginación reutilizable (daisyUI + HTMX).
   Obligatorios: pagination (ver Pagination::paginate) y target (selector hx-target).
   Opcionales: swap (default outerHTML), show_size (default true), label (default «registros»),
   action (destino del selector de tamaño; default `pagination.base_url`) y params (mapa de
   campos ocultos que viajan con ese selector).

   Cada <a> lleva `href` y `hx-get` con la MISMA URL: sin href no tiene rol de enlace ni entra en el
   orden de tabulación, así que con teclado o lector de pantalla las páginas 2+ serían inalcanzables.
   Con JS cargado, htmx intercepta el click: el href es el fallback, no un segundo camino. El control
   de tamaño vive en un `<form method="get">` con `per_page` y los `params` como campos ocultos, y el
   submit sin JS está en un `<noscript>`: con JS manda htmx y no aparece ningún botón de más.

   `params` conserva el estado de `ListQuery` al cambiar de tamaño: un GET de formulario reemplaza la
   query del `action`, así que `q`, `sort`, `dir` y los filtros tienen que viajar como hidden. `action`
   es la ruta pelada (`url('/tasks')`): la base no se usa porque ya trae su propia query string.

   La página actual es un `<span>` con `aria-current="page"`, no un `<button>`: no hace nada, y un
   control enfocable que se anuncia como botón y no responde a Enter es peor que texto. Conserva
   `tabindex="-1"` y `data-focus-key` para que el foco programático vuelva tras el swap.

   Sin `join`: Tabulator separa sus fichas con un gap de 8px y cada una conserva su borde y radio.
   El contenedor es un `<nav>` y no un `<div role="navigation">`: el rol era la forma de pedir
   prestado lo que el elemento ya significa.

   Los textos salen de `lang/<locale>.php` con `t()`: las claves son las de `pagination.*` y el
   español no cambió. `label` sigue siendo el override por pantalla («tareas», «contactos»);
   sin él, el sustantivo del contador y del selector sale del catálogo.

   Los enlaces de página salen de `pagination.page_url_base`, que ya trae el separador elegido
   (`?` o `&`) según la base: cuando `base_url` viene de `ListQuery::url()` y lleva `q`, `sort`
   o filtros, el enlace los conserva. La plantilla no adivina la forma de la URL.

   Los tres contadores del texto (`from`, `to`, `total`) salen con `|num`: el separador de
   miles lo pone el locale activo (`Format`), no la vista. Las opciones de `per_page` no se
   formatean: son el `value` que el server espera. #}
{% if pagination.total > 0 %}
{% set unit = label|default(t('pagination.label')) %}
{% set form_action = action|default(pagination.base_url) %}
<div class="pagination-footer flex flex-col items-center gap-3 sm:flex-row sm:items-center sm:justify-between">
    <p class="pagination-counter text-center sm:text-left">
        {{ t('pagination.showing', {'%from%': pagination.from|num, '%to%': pagination.to|num, '%total%': pagination.total|num, '%label%': unit}) }}
    </p>

    <div class="flex flex-col items-center gap-3 sm:flex-row sm:items-center sm:gap-2">
        {# Contorno en los enlaces y relleno pleno en la página actual
           (`pagination-control` y `--active`): se distinguen entre sí y de las
           flechas deshabilitadas, en claro y en oscuro. #}
        {% if show_size|default(true) %}
        {# Etiqueta visible y no sólo `aria-label`: el texto dice qué controla el
           select sin depender de que el lector de pantalla lo anuncie, y el
           nombre accesible queda idéntico para no anunciar dos cosas distintas.
           No se usa el `.label` de daisyUI: atenúa al 60 % de la tinta y ese
           color lo heredaría el select; `.pagination-label` usa el 75 %, el
           mismo tono del contador, y deja el select a tinta plena. #}
        <form method="get" action="{{ form_action }}" class="flex items-center gap-2">
            {# El GET del formulario reemplaza la query del action: el estado de
               la lista viaja como hidden y llega intacto al servidor. #}
            {% for nombre, valor in params|default({}) %}
                <input type="hidden" name="{{ nombre }}" value="{{ valor }}">
            {% endfor %}
            <label class="flex items-center gap-2">
                <span class="pagination-label">{{ t('pagination.per_page', {'%label%': unit|capitalize}) }}</span>
                <select class="pagination-select" name="per_page"
                        aria-label="{{ t('pagination.per_page', {'%label%': unit|capitalize}) }}"
                        data-focus-key="pagination-size"
                        hx-get="{{ form_action }}"
                        hx-target="{{ target }}"
                        hx-swap="{{ swap|default('outerHTML') }}"
                        hx-trigger="change"
                        hx-include="closest form">
                    {% for size in pagination.allowed_per_page %}
                        <option value="{{ size }}"{% if size == pagination.per_page %} selected{% endif %}>{{ size }}</option>
                    {% endfor %}
                </select>
            </label>
            <noscript>
                <button type="submit" class="pagination-control">{{ t('pagination.apply') }}</button>
            </noscript>
        </form>
        {% endif %}

        <nav class="flex flex-wrap items-center justify-center gap-2" aria-label="{{ t('pagination.nav') }}">
            {# Un `destino` por enlace y se imprime dos veces (href y hx-get):
               una sola fuente, así los dos no pueden apuntar a páginas
               distintas. Se imprime con `|raw` para que el `&` salga literal,
               como ya estaba (PaginationFlowTest lo fija así). No es una
               puerta de escape: la cadena es la base fija del controller más
               enteros de Framework\Http\Pagination. Dentro del atributo es
               válido, porque `&per_page` no termina en `;` y por lo tanto no
               es una referencia de carácter. #}
            {% if pagination.current_page > 1 %}
                {% set destino_primera = pagination.page_url_base ~ 'page=1&per_page=' ~ pagination.per_page %}
                <a class="pagination-control"
                   href="{{ destino_primera|raw }}"
                   hx-get="{{ destino_primera|raw }}"
                   hx-target="{{ target }}" hx-swap="{{ swap|default('outerHTML') }}"
                   data-focus-key="pagination-first"
                   aria-label="{{ t('pagination.go_first') }}">{{ t('pagination.first') }}</a>
                {% set destino = pagination.page_url_base ~ 'page=' ~ (pagination.current_page - 1) ~ '&per_page=' ~ pagination.per_page %}
                <a class="pagination-control"
                   href="{{ destino|raw }}"
                   hx-get="{{ destino|raw }}"
                   hx-target="{{ target }}" hx-swap="{{ swap|default('outerHTML') }}"
                   data-focus-key="pagination-prev"
                   aria-label="{{ t('pagination.go_previous') }}">{{ t('pagination.previous') }}</a>
            {% else %}
                <button class="pagination-control pagination-control--disabled" disabled aria-label="{{ t('pagination.go_first') }}">{{ t('pagination.first') }}</button>
                <button class="pagination-control pagination-control--disabled" disabled aria-label="{{ t('pagination.go_previous') }}">{{ t('pagination.previous') }}</button>
            {% endif %}

            {% for p in pagination.pages %}
                {% if p == pagination.current_page %}
                    {# No entra en el tab order, pero el foco programático vuelve aquí
                       después del swap para conservar la posición. #}
                    <span class="pagination-control pagination-control--square pagination-control--active"
                          tabindex="-1"
                          data-focus-key="pagination-page-{{ p }}"
                          aria-current="page">{{ p }}</span>
                {% else %}
                    {% set destino = pagination.page_url_base ~ 'page=' ~ p ~ '&per_page=' ~ pagination.per_page %}
                    <a class="pagination-control pagination-control--square"
                       href="{{ destino|raw }}"
                       hx-get="{{ destino|raw }}"
                       hx-target="{{ target }}" hx-swap="{{ swap|default('outerHTML') }}"
                       data-focus-key="pagination-page-{{ p }}"
                       aria-label="{{ t('pagination.go_page', {'%page%': p}) }}">{{ p }}</a>
                {% endif %}
            {% endfor %}

            {% if pagination.current_page < pagination.last_page %}
                {% set destino = pagination.page_url_base ~ 'page=' ~ (pagination.current_page + 1) ~ '&per_page=' ~ pagination.per_page %}
                <a class="pagination-control"
                   href="{{ destino|raw }}"
                   hx-get="{{ destino|raw }}"
                   hx-target="{{ target }}" hx-swap="{{ swap|default('outerHTML') }}"
                   data-focus-key="pagination-next"
                   aria-label="{{ t('pagination.go_next') }}">{{ t('pagination.next') }}</a>
                {% set destino_ultima = pagination.page_url_base ~ 'page=' ~ pagination.last_page ~ '&per_page=' ~ pagination.per_page %}
                <a class="pagination-control"
                   href="{{ destino_ultima|raw }}"
                   hx-get="{{ destino_ultima|raw }}"
                   hx-target="{{ target }}" hx-swap="{{ swap|default('outerHTML') }}"
                   data-focus-key="pagination-last"
                   aria-label="{{ t('pagination.go_last') }}">{{ t('pagination.last') }}</a>
            {% else %}
                <button class="pagination-control pagination-control--disabled" disabled aria-label="{{ t('pagination.go_next') }}">{{ t('pagination.next') }}</button>
                <button class="pagination-control pagination-control--disabled" disabled aria-label="{{ t('pagination.go_last') }}">{{ t('pagination.last') }}</button>
            {% endif %}
        </nav>

    </div>
</div>
{% endif %}
```

Tres decisiones que importan:

1. **Los links conservan `per_page`.** Sin eso, cambiar de página resetearía el tamaño a 10 en silencio. El selector, al revés, resetea a página 1 (no manda `page`): es lo correcto cuando cambia el tamaño.
2. **`per_page` se valida contra lista blanca** (`clampPerPage`): un `?per_page=999999` cae al default en vez de traer la tabla entera a memoria — que es exactamente el bug de 18.3 con otro nombre.
3. **En vacío no se renderiza nada** (el `{% if %}` exterior): la fila "No hay tareas todavía" ya comunica el estado, y un paginador de cero páginas es ruido.

### 16.2 Búsqueda, filtro y orden con `ListQuery`

Un listado con buscador, filtro y encabezados ordenables tiene tres estados y ningún lugar dónde esconderlos: `?q=`, `?sort=&dir=` y un parámetro por filtro. Si el estado vive en la sesión, la URL deja de describir lo que se ve y no se puede compartir; si el controlador lee `sort` directo, el nombre de columna del request termina dentro del `ORDER BY`. `Framework\Http\ListQuery` resuelve las dos cosas: lee la query string, la valida contra un whitelist declarado por la pantalla y devuelve una consulta Eloquent lista.

La API:

| Miembro | Qué hace |
|---|---|
| `ListQuery::fromRequest($request, $options)` | Lee `q`, `sort`, `dir` y los filtros declarados, ya normalizados |
| `search(): ?string` | Término recortado y limitado a 100 caracteres; se escapa al armar el `LIKE` |
| `sort(): ?string` / `direction(): string` | Columna efectiva (la pedida si es válida, si no el default) y `asc`/`desc` |
| `filters(): array` | Sólo los filtros aceptados, `nombre => valor` |
| `active(): bool` | ¿La URL trae estado propio? Los defaults no cuentan |
| `apply(Builder $query): Builder` | Aplica búsqueda (OR entre columnas), filtros y orden |
| `url(string $path): string` | Ruta con el query string del estado explícito |

Las opciones son la garantía de seguridad, no una comodidad:

```php
$listQuery = ListQuery::fromRequest($request, [
    'search'  => ['title'],                       // columnas del LIKE
    'sort'    => ['title', 'created_at'],         // columnas ordenables
    'default' => ['created_at', 'desc'],          // cuando no hay sort válido
    'filters' => ['status' => ['pendiente', 'completado']],
]);
```

- **El nombre de columna nunca sale del request.** `sort` sólo se usa si está en `sort`; un filtro sólo si su nombre está declarado en `filters` y el valor está en su lista; `dir` se reduce a `asc`/`desc`. Un `?sort=id` o un `?dir=;drop` caen al default, y un `?status=borrado` se ignora sin romper la lista.
- **`LIKE` se escapa.** `%` y `_` son comodines: el término se recorta, se limita y se arma como `LIKE ? ESCAPE '\'` con bindings. Buscar `100%` busca ese literal; buscar `a_b` no matchea `aXb`.
- **La búsqueda agrupa con OR y no se escapa del grupo.** El término puede aparecer en cualquiera de las columnas de `search`; sin paréntesis, el OR dejaría afuera al filtro.

Composición con la paginación: el listado arma una sola base y la reutiliza.

```php
$listQuery = ListQuery::fromRequest($request, $opciones);

$query = $listQuery->apply(Task::query());
// Desempate estable: se llama como sentencia y no se encadena, porque `Builder`
// reenvía `orderBy` al query builder y una cadena pierde el tipo Eloquent
// (PHPStan). La columna es del código, nunca del request.
$query->orderBy('id', 'desc');

$listado = Pagination::fromRequest(
    $query,
    $request,
    $listQuery->url(Url::path('/tasks'))
);
```

`url()` devuelve `/tasks` si no hay estado y `/tasks?q=plan&status=pendiente` si lo hay. `Pagination` expone `page_url_base` (la base con `?` o `&` ya elegido), que es lo que concatenan los `<a>` de la plantilla para conservar `q`, `sort`, `dir` y los filtros al cambiar de página. `pageUrl()` compone esa misma base con `page`/`per_page` y es lo que alimenta el `HX-Push-Url` de las acciones: la URL canónica que el servidor renderizó, no los enlaces del paginador. El selector de tamaño de página es un GET, así que el formulario reemplaza la query del `action`: el componente acepta `action` (la ruta pelada) y `params` (los campos ocultos) para que cambiar el tamaño tampoco pierda el estado. Sin JS: los hidden son HTML.

El demo `tasks` usa búsqueda en `title`, filtro `status` y orden por `title`/`created_at`; `notes` usa búsqueda en `title` y `body` y las mismas columnas de orden. Los dos tienen un formulario GET, encabezados con `aria-sort` y links de orden construidos con `url()`. `contacts` queda afuera a propósito: su orden no es estado de la URL sino de Tabulator, que manda `sort[i][field]` y su propio multi-orden por AJAX. Es otro contrato —el cliente es el dueño de la grilla— y meterlo acá obligaría al primitivo a aceptar una forma que ningún listado server-rendered usa.

**Búsqueda en vivo, sin JS propio.** En los dos listados ese mismo formulario GET se dispara además con htmx: `hx-get` a la ruta del listado, `hx-trigger="input changed delay:400ms, change from:select, search"`, `hx-target` al id del panel, `hx-swap="outerHTML"` y `hx-push-url`. El debounce es el `delay` del trigger —`input changed` espera a que se deje de tipear y descarta el evento si el valor no cambió—, `change from:select` cubre el selector de estado y **no el texto**: mientras el `change` también escuchaba al input, hacer clic en «Limpiar» le quitaba el foco, disparaba una request y el swap se llevaba el clic, así que había que hacer clic dos veces; `notes`, que no tiene selector, usa `input changed delay:400ms, search`; `search` es el evento de la × nativa, por eso el campo pasa a `type="search"`. El formulario lleva `id` único y `hx-preserve="true"` porque vive DENTRO del panel que se reemplaza: sin eso cada respuesta lo cambiaría por el del servidor y el input perdería el foco y el caret a mitad de una palabra; con eso, htmx deja el nodo que ya está en el DOM. `hx-push-url` deja en la barra la misma URL con estado que produce el submit (`?q=…&status=…&sort=…`), así que la vista se comparte y se recarga igual. Limpiar no es un botón de JS sino un enlace a la ruta base (`url('/tasks')`, `url('/notes')`), con texto y `aria-label` del catálogo, que se pinta sólo si `list_query.active()` —y por eso vive fuera del formulario que `hx-preserve` conserva—: al navegar de verdad, el formulario vuelve vacío. Sin JavaScript no cambia nada: el `action` y el botón de envío siguen ahí y el formulario se manda como siempre.

### 16.3 La grilla de `contacts`: filtros de cabecera en modo remoto

La tabla de `contacts` filtra por su cuenta: los tres campos de la cabecera (Nombre, Email y Teléfono) son filtros **de la librería**, no un formulario del servidor. Con `filterMode: 'remote'` el valor viaja al endpoint y el `LIKE` lo resuelve la base sobre la tabla completa; filtrar en el cliente las diez filas de la página diría que hay menos contactos de los que hay.

La configuración es la de Tabulator, sin cajas propias, debounce casero ni `setFilter` manual:

```js excerpt
filterMode: 'remote',
headerFilterLiveFilterDelay: 400,
paginationOutOfRange: 'first',
dataSendParams: {page: 'page', size: 'per_page', sort: 'sort', filter: 'filters'},
columns: [
    // ...
    {title: i18n.columns.name, field: 'name', headerFilter: 'input', headerFilterFunc: 'like', headerFilterPlaceholder: dictionary.name},
]
```

- **`headerFilter: 'input'` y `headerFilterFunc: 'like'` por columna.** Es el filtro de cabecera nativo: `input` para el campo de texto y `like` como comparación. El `type` que viaja es `like` y el `%` del patrón lo pone el servidor, no el cliente. El placeholder sale del diccionario del locale, como el resto de los textos de la tabla: el JS no lleva una sola cadena de interfaz.
- **`headerFilterLiveFilterDelay: 400`.** Filtro en vivo con la pausa acordada: la librería espera a que el usuario deje de tipear antes de volver a pedir la página (su default son 300 ms).
- **`dataSendParams` con los cuatro nombres fijos.** Es el vocabulario del query string: `page`, `per_page`, `sort` y `filters`. El de los filtros se declara explícitamente porque la documentación de Tabulator alterna entre `filter` y `filters` para ese array, y el default no es un contrato que convenga heredar: el nombre que fija el cliente es el que lee el servidor, y `per_page` sigue siendo el nombre del resto de la app.
- **`paginationOutOfRange: 'first'`.** Un filtro que reduce las páginas puede dejar la tabla pidiendo una página que ya no existe; en modo remoto eso es un `data` vacío y un paginador mintiendo. La librería vuelve sola a la primera página al cambiar el filtro, y esta opción cubre el borde.

Del lado del servidor, `ContactController::data()` lee el array y lo valida con el mismo criterio que el orden:

```php excerpt
private const FILTERABLE = ['name' => 'name', 'email' => 'email', 'phone' => 'phone'];
private const FILTER_TYPES = ['like', '='];
```

- **`field` y `type` salen de esas constantes, nunca del request.** Un campo que no esté en `FILTERABLE` —o un tipo que no sea `like`/`=`— se ignora en silencio: el listado sale completo y ningún nombre de columna ni operador del request llega a la query.
- **El valor se escapa y el SQL declara `ESCAPE`.** `%` y `_` son comodines de `LIKE`, así que el valor se escapa primero (la barra misma va primero) y el patrón viaja como binding en un `LIKE ? ESCAPE '\'`: filtrar `100%` busca ese literal y `a_b` no matchea `aXb`. Es el mismo criterio de `ListQuery` —se repite el escapado, no el primitivo—.
- **Se filtra antes de paginar.** El `Builder` ya filtrado es el que entra a `Pagination::paginate()`, así `last_row` y `last_page` se calculan sobre el conjunto filtrado y el contador «de N filas» no miente.

El request que arma la librería (un filtro con valor, más la página y el orden):

```text
GET /contacts/data?page=2&per_page=10&sort[0][field]=name&sort[0][dir]=asc
    &filters[0][field]=name&filters[0][type]=like&filters[0][value]=ana
```

Los filtros viajan anidados como `filters[i][field|type|value]`: la misma serialización con corchetes que ya usa `sort[i][field|dir]`, y el valor va URL-encoded como cualquier otro parámetro.

**Este contrato es del demo, no de `ListQuery`.** `ListQuery` es el primitivo de los listados server-rendered: su estado vive en la URL (`?q=&sort=&dir=&status=`), el request nunca aporta un nombre de columna y la página se compone con `Pagination` sobre esa URL. La grilla AJAX tiene otro dueño del estado —el cliente manda el array de filtros y el endpoint devuelve `{last_page, last_row, data}` en vez de enlaces— así que `contacts` repite el escapado del `LIKE` en su controlador en lugar de reusar el primitivo: meter la forma AJAX adentro obligaría a `ListQuery` a aceptar un contrato que ningún listado por URL usa.

## 17. Levantar el servidor y mantenerlo vivo

```bash
php -S 127.0.0.1:8080 -t public
```

**El servidor va directo, nunca por Composer.** `composer serve` existió y se retiró: Composer ejecuta cada script como subproceso con un `process-timeout` de 300 s (default de `composer config process-timeout`) y, al vencer, lo mata con:

```
The process "php -S 0.0.0.0:8080 -t public" exceeded the timeout of 300 seconds
```

O sea: `php -S` no se cae solo a los 5 minutos, lo baja Composer. Un servidor web no cabe en un script de un solo tiro. Si te encuentras escribiendo `composer serve`, el script ahora es una guarda (`scripts/serve.php`) que aborta con esa explicación en vez de dejarte esperando media hora de debugging.

Flujo completo en un clon fresco (en este orden):

```bash
cp .env.example .env
composer install:termux            # dependencias sin resolver en el teléfono
composer dump-autoload -o
composer migrate                   # crea el schema (phinx usa safeLoad: no pide .env)
nano .env                          # descomentar ADMIN_EMAIL y ADMIN_PASSWORD (cap. 11.1)
vendor/bin/phinx seed:run -s DatabaseSeeder   # admin + datos demo
php -S 127.0.0.1:8080 -t public
```

Abre `http://localhost:8080/` desde el navegador del teléfono (bienvenida) y `http://localhost:8080/tasks` (la app).

### 17.1 Que no se te muera cuando apagas la pantalla

Android suspende los procesos cuando la pantalla se apaga, y la app deja de responder sin error visible.

```bash
pkg install termux-api
termux-wake-lock
```

### 17.2 Que sobreviva cerrar la terminal

`php -S` corre en foreground: si cierras la sesión de Termux, muere. Córrelo dentro de `tmux`:

```bash
pkg install tmux
tmux new -s app
php -S 127.0.0.1:8080 -t public   # ctrl+b, d para desprender la terminal
```

Vuelves cuando quieras con `tmux attach -t app`.

### 17.3 A quién le estás exponiendo el puerto

`0.0.0.0` significa **todas las interfaces**, incluyendo el wifi.

| Quiero | Uso |
|---|---|
| Solo desde el propio teléfono | `php -S 127.0.0.1:8080 -t public` |
| Desde la red local confiable | `php -S 0.0.0.0:8080 -t public` |
| Desde una red que no controlo | Un túnel SSH, no `0.0.0.0` |

### 17.4 El server embebido y las requests paralelas de HTMX

`php -S` es **single-threaded** por defecto: si tu página dispara dos `hx-get` al mismo tiempo, el segundo espera al primero.

```bash
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8080 -t public
```

Con workers, dos requests concurrentes sobre la **misma sesión** se contendian por el lock de archivo de PHP. El flag para eso es `session.lazy_write=1` en el `php.ini` (cap. 18.2).

### 17.5 Comandos frecuentes

```bash
composer migrate                         # corre migraciones pendientes
composer make:migration Nombre            # crea database/migrations/NNN_nombre.php con el siguiente número libre
composer make:model Nombre                # esqueleto de app/Models/Nombre.php (tabla y fillable)
vendor/bin/phinx seed:create NombreSeed  # crea un seed de datos (cap. 11.1)
vendor/bin/phinx seed:run -s DatabaseSeeder  # corre todos en orden (cap. 11.2)
vendor/bin/phinx seed:run -s NombreSeed  # corre uno solo
vendor/bin/phinx rollback -t 0           # baja todo (el "fresh", ver cap. 11)
vendor/bin/phinx status                  # up/down por migración
composer dump-autoload -o                # regenera el autoload tras agregar clases
composer db:backup                       # backup timestamped a storage/backups/
composer test                            # corre la suite (phpunit)
composer check:termux                    # 32 o 64 bits, según PHP_INT_SIZE
```

### 17.6 Backup: el teléfono se puede perder

`scripts/db-backup.php` (con `composer db:backup`): hace `VACUUM INTO` a un único archivo `storage/backups/YYYYMMDD-HHMMSS.sqlite` (gitignored: son datos reales), así que no copia los sidecars `-wal`/`-shm`/`-journal` — VACUUM INTO lee una transacción consistente y escribe un archivo nuevo. Conserva los últimos `KEEP` (default 10) y agrega `-2`, `-3`… si el timestamp se repite. La base y el path salen del mismo default relativo del cap. 6:

```php
<?php

declare(strict_types=1);

// Backup consistente de SQLite con VACUUM INTO.
// Uso: composer db:backup
// Destino: storage/backups/YYYYMMDD-HHMMSS.sqlite (gitignored: son datos reales).
//
// VACUUM INTO hace una lectura transaccional y escribe un archivo nuevo: la
// copia sale consistente aunque la app esté escribiendo, sin copiar -wal/-shm/
// -journal en caliente.
//
// Retención: KEEP (env, default 10) conserva los últimos archivos .sqlite.
// Los directorios de backups viejos no se tocan.

require __DIR__ . '/../vendor/autoload.php';

Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();

/**
 * GitHub Actions arranca PHP con variables_order=GPCS: $_ENV queda vacío
 * aunque la variable exista. getenv() es el fallback que también usa
 * phinx.php para que DB_DATABASE no dependa de la config del SAPI.
 */
function envOrDefault(string $name, string $default): string
{
    $value = $_ENV[$name] ?? null;
    if (!is_string($value) || $value === '') {
        $value = getenv($name);
    }

    return is_string($value) && $value !== '' ? $value : $default;
}

$db = envOrDefault('DB_DATABASE', __DIR__ . '/../database/database.sqlite');

if ($db === ':memory:' || !is_file($db)) {
    fwrite(STDERR, "No hay base para respaldar en '{$db}'.\n");
    exit(1);
}

$storage = __DIR__ . '/../storage';
if (!is_dir($storage) && !mkdir($storage, 0777, true) && !is_dir($storage)) {
    fwrite(STDERR, "No se pudo crear '{$storage}'.\n");
    exit(1);
}

$backupDir = $storage . '/backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0777, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "No se pudo crear '{$backupDir}'.\n");
    exit(1);
}
$backupDir = realpath($backupDir);

$base = $backupDir . '/' . date('Ymd-His');
$dest = $base . '.sqlite';
for ($suffix = 2; file_exists($dest); $suffix++) {
    $dest = $base . '-' . $suffix . '.sqlite';
}

try {
    $pdo = new PDO('sqlite:' . $db, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    // SQLite no admite parámetros en VACUUM INTO: se escapa la ruta como
    // literal SQL duplicando las comillas simples.
    $target = str_replace("'", "''", $dest);
    $pdo->exec("VACUUM INTO '{$target}'");
} catch (PDOException $e) {
    if (file_exists($dest)) {
        @unlink($dest);
    }
    fwrite(STDERR, "Falló el backup de '{$db}': {$e->getMessage()}\n");
    exit(1);
}

$keep = max(1, (int) envOrDefault('KEEP', '10'));
$backups = [];
foreach (glob($backupDir . '/*.sqlite') ?: [] as $file) {
    if (is_file($file) && preg_match('/^\d{8}-\d{6}(?:-\d+)?\.sqlite$/', basename($file))) {
        $backups[] = $file;
    }
}
// strnatcmp ordena timestamps y sufijos (-2, -3, ... -10) como números.
usort($backups, static fn (string $a, string $b): int => strnatcmp(basename($b), basename($a)));
foreach (array_slice($backups, $keep) as $old) {
    @unlink($old);
}

$size = filesize($dest);
echo "Backup en {$dest} ({$size} bytes)." . PHP_EOL;
```

No hace falta parar la app: `VACUUM INTO` hace una lectura transaccional y escribe un archivo nuevo, así que la copia sale consistente aunque haya escrituras en vuelo (lo que sí queda afuera es lo que se escriba después del backup). Y si quieres sacarlo del teléfono, con `termux-setup-storage` (cap. 1) es un `cp -r` a `~/storage/shared/Download/`.

## 18. El capítulo que de verdad importa: 32 bits

En `armv7l` el límite no es la CPU, es la **memoria**. Y casi siempre se manifiesta en Composer, no en tu app.

### 18.1 Composer es el problema, no tu app

`COMPOSER_MEMORY_LIMIT=-1` (que aparece en muchos tutoriales) es **medio consejo**: desactiva el límite interno de Composer, no el del sistema. En un proceso de 32 bits el techo sigue siendo el espacio de direcciones, y cuando lo pasas te mata el OOM killer del kernel. Mueres sin mensaje de error de PHP, que es la peor forma de morir.

Lo que sí funciona, en este orden:

1. **Resolver afuera y traer el resultado.** Resuelve el `composer.lock` en una máquina de 64 bits y pasa `composer.lock` + `vendor/`. El teléfono nunca corre el solver.
2. **`composer install:termux`, nunca `composer update`.** Con el lock commiteado, `install` no resuelve: descarga. Es la razón por la que el `.gitignore` excluye `vendor/` pero **no** `composer.lock`.
3. **Si necesitas resolver en el teléfono, pon un límite realista**, no `-1`. Un límite que Composer puede reportar es infinitamente más útil que uno que el kernel te aplica a escondidas (el script `install:termux` ya trae las banderas que bajan el pico: `--prefer-dist --no-scripts`).

### 18.2 OPcache: la mayor ganancia disponible

En un ARM de 32 bits, recompilar los mismos archivos PHP en cada request es el costo dominante. OPcache lo elimina. Verifica dónde está tu `php.ini`:

```bash
php --ini
```

Ahí vas a agregar:

```ini
; En un dispositivo con 2 GB, 64 MB de OPcache es holgado para una app chica
opcache.enable=1
opcache.memory_consumption=64
opcache.interned_strings_buffer=8
; Valida timestamps para no tener que reiniciar el server al editar código
opcache.validate_timestamps=1
opcache.revalidate_freq=0

; Libera la sesión al cerrarse en vez de en cada escritura: menos lockeo
; entre requests concurrentes de HTMX (ver 17.4)
session.lazy_write=1
```

Si tu `php -m` no lista `Zend OPcache`, el paquete de Termux no lo trae compilado y esto no aplica.

### 18.3 `memory_limit` de la app

El default suele ser 128M, que con Eloquent y una consulta de cientos de filas se queda corto. Subilo a 256M y observa:

```bash
php -r "echo ini_get('memory_limit');"
```

Si ves `Allowed memory size exhausted`, el culpable casi siempre es una consulta sin paginación sobre una tabla que crece. En un teléfono eso se convierte en el OOM killer, y ahí sí mueres sin stack trace.

### 18.4 Dónde viven las sesiones

```bash
php -i | grep -E 'session.save_path|session.gc_maxlifetime'
```

El backend de archivos de PHP guarda las sesiones en un directorio del sistema. Si `save_path` apunta a algo que Android puede limpiar, **pierdes todas las sesiones sin ningún error**. Si ese es tu caso, fijalo a un directorio que tú controles (el bootstrap ya crea `storage/sessions/` para eso; agrégalo donde corresponda antes de `session_start()`). Y agrega `/storage/sessions/` al `.gitignore` (ya está).

### 18.5 El techo de enteros

Con PHP compilado a 32 bits, `PHP_INT_MAX` ronda los **2.147 mil millones** en vez de los ~9.2 trillones de 64 bits (`composer check:termux` te dice en cuál estás). Para una app con SQLite y autoincrement no es un problema. Si alguna vez manejas IDs muy grandes o timestamps crudos como enteros, es un techo duro a tener en cuenta.

### 18.6 SQLite en WAL

`PRAGMA journal_mode=WAL` (ya seteado en `config/container.php`) te da lecturas concurrentes sin bloquear escrituras — suficiente para el patrón típico de HTMX con muchos GET parciales y algún POST ocasional. Ojo que WAL deja archivos `-wal` y `-shm` al lado de la base: si alguna vez respaldas `database.sqlite` copiando solo ese archivo, el backup va a estar incompleto. Por eso el `.gitignore` los excluye por separado y nunca van al repo.

## 19. Antes de exponer la app fuera de tu teléfono

Checklist corto. La mayoría de estos defaults son seguros **mientras la app esté en `127.0.0.1` con `APP_DEBUG=true`**; dejan de serlo en cuanto la expones.

- [ ] `APP_DEBUG=false` en `.env`. Con `true`, Whoops muestra stack traces, rutas y variables de entorno a cualquiera que abra la URL.
- [ ] `session_set_cookie_params()` con `httponly` y `samesite` (cap. 8). Con `secure => true` solo si efectivamente sirves por HTTPS — si no, el navegador no manda la cookie y la app falla en silencio.
- [ ] `127.0.0.1` en vez de `0.0.0.0`, salvo que sepas exactamente quién está en esa red.
- [ ] `.env` fuera de git (viene de `.env.example`, nunca se commitea). `composer.lock` adentro.
- [ ] HTTPS o un túnel. Sin TLS, el token CSRF y la cookie de sesión viajan en claro.
- [ ] `session.use_strict_mode=1` activo (cap. 8).
- [ ] `storage/logs/app.log` existe y lo miras de vez en cuando. Con el error handler del capítulo 7, los errores de producción sí quedan registrados; sin mirarlos, no sirve de nada.
- [ ] `APP_DEBUG=false` también apaga Whoops: la respuesta 500 es un mensaje genérico. Eso es correcto, no un bug.
- [ ] `X-Content-Type-Options`, `X-Frame-Options` y `Referrer-Policy` presentes en las respuestas, incluidas las 404 y 500 (cap. 7.2).
- [ ] Assets vendorizados pineados con `integrity` SRI (cap. 14). Sin esto, un publish del mantenedor te cambia el runtime sin deploy.

### Sobre Content-Security-Policy (y por qué no está)

No incluimos CSP en el esqueleto, y no es por ignorancia ni por pereza. Es porque en este stack exacto una CSP estricta **no es alcanzable sin romper cosas que quieres**. Esto es exactamente lo que cuesta al intentarlo:

| Lo que exige CSP estricta | Lo que cuesta en este stack |
|---|---|
| `script-src` sin `'unsafe-eval'` | El build browser de Alpine usa declaraciones `Function`, que también violan la política. Hay que cambiar la forma de servir Alpine o relajar la directiva. |
| `style-src` sin `'unsafe-inline'` | `@tailwindcss/browser` inyecta `<style>` en runtime y **no soporta nonce**. La única salida es compilar Tailwind a un CSS estático. |
| Todo lo anterior, y encima | `frame-ancestors` sí lo vas a tener, pero solo adoptando la CSP entera. |

Lo que sí hace la lista del capítulo 7.2 es bloquear lo que importa a coste cero: `nosniff`, clickjacking y fuga de `Referer`. Y lo que cierra el agujero de supply chain son los `integrity` del capítulo 14 sobre assets vendorizados.

**Cuándo reconsiderar CSP:** el día que la app sea alcanzable por alguien que no controlas **y** renderice input de usuario. Ahí XSS deja de ser teórico. Ese día el orden correcto es compilar Tailwind a CSS estático primero, y recién después adoptar CSP.

## 20. Testing: testear el esqueleto, no la demo

**El reframe que lo ordena todo: testea el esqueleto, no el ejemplo.** `TaskController` es descartable: lo vas a borrar el día que hagas tu app real. El pipeline de middlewares, el `Validator`, el `Flash`, la configuración de sesión, el `Guard` de CSRF y el contrato del panel HTMX se quedan para siempre. Los tests existen para proteger el *plumbing*, no para verificar que tu lista de tareas ande.

### 20.1 Instalación

`phpunit.xml` en la raíz:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="tests/bootstrap.php"
         colors="true"
         cacheDirectory=".phpunit.cache"
         failOnWarning="true"
         failOnRisky="true"
         failOnDeprecation="true">
    <testsuites>
        <testsuite name="app">
            <directory>tests</directory>
        </testsuite>
    </testsuites>

    <source>
        <include>
            <directory>app</directory>
        </include>
    </source>

    <php>
        <!-- force="true" + Dotenv::createImmutable() en bootstrap/app.php:
             las variables de aquí ganan, el .env real no las pisa.
             DB_DATABASE lo fija tests/bootstrap.php (SQLite temporal donde
             corren las migraciones reales). -->
        <env name="APP_ENV"    value="testing" force="true"/>
        <env name="APP_DEBUG"  value="true"    force="true"/>
    </php>
</phpunit>
```

`tests/bootstrap.php`:

```php
<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Phinx\Config\Config;
use Phinx\Migration\Manager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

// Los tests corren contra un SQLite real, no contra :memory:. Asi el esquema
// lo define Phinx (las mismas migraciones que usa la app): si una migracion
// se rompe, pierde una FK o diverge del modelo, la suite lo ve. El archivo es
// unico por proceso: dos `composer verify`
// en paralelo ya no comparten phinxlog ni se pisan las tablas.
$db = dirname(__DIR__) . '/storage/cache/tests/app-'
    . getmypid() . '-' . bin2hex(random_bytes(4)) . '.sqlite';
@mkdir(dirname($db), 0755, true);

// bootstrap/app.php lee $_ENV (Dotenv inmutable no lo pisa).
putenv('DB_DATABASE=' . $db);
$_ENV['DB_DATABASE'] = $db;
$_SERVER['DB_DATABASE'] = $db;

// El segundo argumento es la RUTA AL ARCHIVO de config: Phinx resuelve
// %%PHINX_CONFIG_DIR%% como dirname(esa ruta). Pasar el directorio del
// proyecto apuntaba a la carpeta padre y no encontraba migraciones.
$config = new Config(require __DIR__ . '/../phinx.php', dirname(__DIR__) . '/phinx.php');
$manager = new Manager($config, new ArrayInput([]), new NullOutput());
$manager->migrate($config->getDefaultEnvironment());

Tests\Support\AppFactory::make();

// La sesion se abre UNA vez, aca, y no en el primer request. En PHP >= 8.5
// session_start() vuelve a dejar $_SESSION en [] (antes conservaba lo que el
// llamador habia puesto), asi que los tests que siembran $_SESSION['user_id']
// en setUp() llegaban a /tasks sin sesion: 303 a /login y cuerpo vacio, que
// el helper de tokens reportaba como "no encontre el hidden csrf_name".
// Abriendo la sesion antes, el middleware ve PHP_SESSION_ACTIVE y no la
// reinicia, con lo cual los valores de cada setUp() sobreviven al request.
session_name($_ENV['SESSION_NAME'] ?? 'mi_app_session');
session_start();

register_shutdown_function(static function () use ($db): void {
    foreach ([$db, $db . '-wal', $db . '-shm'] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
});
```

`tests/Support/AppFactory.php` — el helper que evita el bug más tonto de esta configuración:

```php
<?php

declare(strict_types=1);

namespace Tests\Support;

use Framework\Http\Middleware\RequireAuthMiddleware;
use Slim\App;

/**
 * La app se construye una vez y se comparte entre todos los tests.
 * El esquema NO se define aca: lo aplican las migraciones de Phinx desde
 * tests/bootstrap.php. Duplicar el CREATE TABLE a mano dejaba a la suite
 * verde contra un esquema que la app nunca usa (y sin la FK de remember_tokens).
 */
final class AppFactory
{
    private static ?App $app = null;

    public static function make(): App
    {
        if (self::$app !== null) {
            return self::$app;
        }

        $app = require __DIR__ . '/../../bootstrap/app.php';

        // Ruta protegida exclusiva de la suite: los tests de auth y de base
        // path no dependen de que el scaffold demo esté instalado.
        $app->get('/_test/protected', function ($request, $response) {
            $response->getBody()->write('protected');
            return $response;
        })->add(RequireAuthMiddleware::class);
        $app->get('/_test/boom', function (): void {
            throw new RuntimeException('boom');
        });

        return self::$app = $app;
    }

    /**
     * Descarta la app cacheada para que el proximo make() vuelva a bootstrapear.
     * Solo para tests que cambian el entorno ANTES del arranque: el prefijo de
     * ruta (APP_BASE_PATH) se fija una vez, en `$app->setBasePath()`, y Twig
     * resuelve la funcion `url()` contra ese mismo prefijo. Sin este reset el
     * test correria contra una app armada con el entorno anterior y el verde no
     * diria nada. Ningun test de produccion deberia llamarlo: la app es una.
     */
    public static function reset(): void
    {
        self::$app = null;
    }
}
```

> **Un solo `require` de `bootstrap/app.php`, siempre.** `AppFactory::make()` cachea. Como el schema vive en memoria y se crea una sola vez, los tests que **escriben** filas tienen que limpiar después de sí mismos (`Task::query()->delete()` en `tearDown()`). Si no, dependes de la orden de ejecución.

Agrega `/.phpunit.cache/` y `/tests/.phpunit.result.cache` al `.gitignore` (ya están).

Correr:

```bash
vendor/bin/phpunit
composer test
# esperado: OK (la cifra la imprime este comando)
```

### 20.2 El `Validator`, con tabla

Este es el test que más retorno da por línea, y el que habría atrapado el bug de `required` del capítulo 12.

`tests/Support/ValidatorTest.php`:

```php
<?php

declare(strict_types=1);

namespace Tests\Support;

use Framework\I18n\TranslatorFactory;
use Framework\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Tests\Support\AppFactory;

final class ValidatorTest extends TestCase
{
    /**
     * Los mensajes salen del catálogo del locale activo, que en esta suite es
     * estado del PROCESO: el traductor es un singleton y otro test puede
     * haberlo dejado en inglés (`HttpTestCase::tearDown()` limpia la sesión,
     * no el traductor). Se fija `es` acá para que el español esperado no
     * dependa del orden de ejecución, y se devuelve al default del entorno al
     * terminar.
     *
     * Se cambia el locale del traductor del contenedor —el que `Trans` tiene
     * registrado desde `tests/bootstrap.php`— y no se registra uno nuevo: un
     * segundo traductor dejaría a `Trans` apuntando a otro objeto y el locale
     * por request de los tests HTTP siguientes dejaría de aplicarle.
     */
    protected function setUp(): void
    {
        self::localeAware()->setLocale('es');
    }

    protected function tearDown(): void
    {
        self::localeAware()->setLocale(TranslatorFactory::defaultLocale());
    }

    private static function localeAware(): LocaleAwareInterface
    {
        $traductor = AppFactory::make()->getContainer()->get(LocaleAwareInterface::class);

        self::assertInstanceOf(LocaleAwareInterface::class, $traductor);

        return $traductor;
    }
    /** @return array<string, array{0: array, 1: array, 2: bool}> */
    public static function cases(): array
    {
        return [
            // nombre                       datos                      reglas                    falla
            'required, valor presente'      => [['title' => 'Comprar pan'], ['title' => 'required'], false],
            'required, string vacío'       => [['title' => ''],           ['title' => 'required'], true],
            'required, null'               => [['title' => null],        ['title' => 'required'], true],
            'required, campo ausente'      => [[],                       ['title' => 'required'], true],
            'required, solo espacios'      => [['title' => '   '],       ['title' => 'required'], true],
            'max, en el límite'            => [['title' => str_repeat('a', 120)], ['title' => 'max:120'], false],
            'max, un carácter de más'      => [['title' => str_repeat('a', 121)], ['title' => 'max:120'], true],
            'max, string vacío'            => [['title' => ''],           ['title' => 'max:120'], false],
            'required + max, ambos ok'     => [['title' => 'Pan'],        ['title' => 'required|max:120'], false],
            'required + max, falla max'    => [['title' => str_repeat('a', 200)], ['title' => 'required|max:120'], true],
            'campo sin reglas ni valor'    => [[],                       ['otro' => 'required'], true],
        ];
    }

    #[DataProvider('cases')]
    public function test_valida(array $data, array $rules, bool $shouldFail): void
    {
        $validator = Validator::make($data, $rules);
        self::assertSame($shouldFail, $validator->fails());
    }

    public function test_first_error_devuelve_el_mensaje_del_primer_campo(): void
    {
        $validator = Validator::make(['title' => ''], ['title' => 'required|max:120']);

        self::assertTrue($validator->fails());
        // `errors()` es campo => mensaje, no campo => lista de mensajes.
        self::assertSame(['title' => 'Este campo es obligatorio.'], $validator->errors());
        self::assertSame('Este campo es obligatorio.', $validator->firstError());
    }

    /** @return array<string, array{0: array, 1: array, 2: string, 3: string}> */
    public static function mensajes(): array
    {
        return [
            // caso          datos                            reglas                   campo      mensaje
            'required' => [['title' => ''],                ['title' => 'required'],    'title',    'Este campo es obligatorio.'],
            'string'   => [['title' => 123],               ['title' => 'string'],      'title',    'Este campo debe ser texto.'],
            'email'    => [['email' => 'no-es-email'],     ['email' => 'email'],       'email',    'Este campo debe ser un email válido.'],
            'numeric'  => [['priority' => 'alta'],         ['priority' => 'numeric'],  'priority', 'Este campo debe ser un número.'],
            'max'      => [['title' => str_repeat('a', 51)], ['title' => 'max:50'],    'title',    'No puede superar los 50 caracteres.'],
            'min'      => [['password' => 'corta'],        ['password' => 'min:8'],    'password', 'Debe tener al menos 8 caracteres.'],
        ];
    }

    /**
     * El mensaje que ve el usuario es castellano y viene por campo: es lo que
     * la vista pinta al lado del input (S3), no el texto en inglés de Respect.
     */
    #[DataProvider('mensajes')]
    public function test_los_mensajes_son_en_castellano(array $data, array $rules, string $field, string $expected): void
    {
        $validator = Validator::make($data, $rules);

        self::assertTrue($validator->fails(), 'El caso tenía que fallar.');
        self::assertSame([$field => $expected], $validator->errors());
        self::assertSame($expected, $validator->firstError());
    }

    /**
     * S2: un typo en la regla (`requird`) no puede validar en silencio. La
     * excepción nombra la regla, el campo y el string completo, que es lo que
     * hace falta para encontrar la regla rota sin abrir el template.
     */
    public function test_una_regla_desconocida_explota_nombrando_regla_campo_y_regla_completa(): void
    {
        try {
            Validator::make(['title' => 'Comprar pan'], ['title' => 'requird|max:120']);
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('requird', $e->getMessage(), 'El mensaje no nombra la regla.');
            self::assertStringContainsString('title', $e->getMessage(), 'El mensaje no nombra el campo.');
            self::assertStringContainsString('requird|max:120', $e->getMessage(), 'El mensaje no trae la regla completa.');

            return;
        }

        self::fail('Una regla desconocida validó en silencio.');
    }

    /** @return array<string, array{0: string}> */
    public static function longitudesSinNumero(): array
    {
        return [
            'max sin parámetro' => ['max'],
            'min sin parámetro' => ['min'],
            'max con texto'     => ['max:muchos'],
            'min con texto'     => ['min:ocho'],
        ];
    }

    /**
     * `max`/`min` sin número es una regla rota: antes `(int) null` la volvía
     * `length(0)` y el campo nunca podía pasar, sin decir por qué.
     */
    #[DataProvider('longitudesSinNumero')]
    public function test_una_longitud_sin_numero_explota(string $rule): void
    {
        try {
            Validator::make(['title' => 'Comprar pan'], ['title' => $rule]);
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('title', $e->getMessage(), 'El mensaje no nombra el campo.');
            self::assertStringContainsString($rule, $e->getMessage(), 'El mensaje no trae la regla completa.');

            return;
        }

        self::fail('Un "' . $rule . '" sin número validó en silencio.');
    }

    /**
     * El mensaje sale del catálogo del locale ACTIVO, y `%max%`/`%min%` se
     * interpolan con el número de la regla: una traducción natural no puede
     * depender de la posición de un `%d` dentro de la frase.
     *
     * Antes el validador devolvía castellano fijo y `sprintf('%d')`: con
     * `APP_LOCALE=en` el aviso seguía en español, que es justo lo que se veía
     * en el formulario de login.
     */
    public function test_los_mensajes_salen_en_el_idioma_activo_con_sus_parametros(): void
    {
        self::localeAware()->setLocale('en');

        $largo = Validator::make(['title' => str_repeat('a', 51)], ['title' => 'max:50']);
        self::assertSame(['title' => 'Must not be longer than 50 characters.'], $largo->errors());

        $corto = Validator::make(['password' => 'corta'], ['password' => 'min:8']);
        self::assertSame(['password' => 'Must be at least 8 characters long.'], $corto->errors());

        $sinEmail = Validator::make(['email' => ''], ['email' => 'required']);
        self::assertSame(['email' => 'This field is required.'], $sinEmail->errors());
    }

    /**
     * Un solo mensaje por campo: gana la primera regla que falla, en el orden
     * en que están escritas. Sin eso el texto dependía del orden interno de
     * Respect y el aviso podía hablar de la regla equivocada.
     */
    public function test_la_primera_regla_que_falla_es_la_que_se_reporta(): void
    {
        // 'zzzzz' no es un email y además pasa el máximo: gana `email`.
        $primera = Validator::make(['email' => 'zzzzz'], ['email' => 'email|max:3']);
        self::assertSame(['email' => 'Este campo debe ser un email válido.'], $primera->errors());

        // Al revés: `max` gana aunque `email` también falle después.
        $segunda = Validator::make(['email' => str_repeat('a', 50)], ['email' => 'max:3|email']);
        self::assertSame(['email' => 'No puede superar los 3 caracteres.'], $segunda->errors());
    }
}
```

Fíjate en la quinta fila: `required` con `'   '` **sí falla** — esa fila es la que separa `notEmpty()` de `notOptional()` y documenta la decisión de forma ejecutable.

### 20.3 El flash: consume-una-vez

El contrato de `Flash::get()` es que **borra**. Si mañana alguien "optimiza" el `unset`, esta suite se da vuelta.

`tests/Support/FlashTest.php`:

```php
<?php

declare(strict_types=1);

namespace Tests\Support;

use Framework\Http\Flash;
use PHPUnit\Framework\TestCase;

final class FlashTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function test_devuelve_el_mensaje_y_lo_consume(): void
    {
        Flash::set('error', 'algo salio mal');

        self::assertSame('algo salio mal', Flash::get('error'));
        self::assertNull(Flash::get('error'));
    }

    public function test_un_valor_no_string_no_rompe_el_render(): void
    {
        $_SESSION['flash']['error'] = ['no', 'es', 'string'];

        self::assertNull(Flash::get('error'));
        self::assertArrayNotHasKey('error', $_SESSION['flash']);
    }
}
```

### 20.4 El flujo CSRF de punta a punta

Ejercita en una sola request real: el pipeline completo, la sesión abierta **antes** que el `Guard`, el body parsing, Twig, routing, el controlador, Eloquent y el flash. Si alguien reordena `config/middleware.php`, este test falla.

`framework/scaffolds/tasks/tests/Tasks/Http/CsrfFlowTest.php`:

```php
<?php

declare(strict_types=1);

namespace Tests\Tasks\Http;

use Tests\Tasks\Http\TasksTestCase;

/**
 * CSRF de punta a punta en una ruta del demo: el token viaja en el formulario, el
 * POST sin token no crea nada y el 400 de htmx llega con un evento que alguien
 * escucha.
 *
 * Capa tests. La autenticación en sí no se prueba acá: `/tasks` exige login y estos
 * casos entran logueados.
 *
 * Para tu entidad, copia el archivo y cambia la ruta.
 */
final class CsrfFlowTest extends TasksTestCase
{
    protected function setUp(): void
    {
        // `/tasks` exige login (RequireAuth): estos casos entran logueados.
        self::loginAs();
    }

    public function test_get_renderiza_el_formulario_con_token(): void
    {
        $response = self::app()->handle(
            self::request('GET', '/tasks')
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('name="csrf_name"', (string) $response->getBody());
    }

    public function test_post_con_token_valido_crea_la_tarea(): void
    {
        $app = self::app();

        // 1. El GET abre la sesión y deja el token en ella.
        $getResponse = $app->handle(self::request('GET', '/tasks'));
        $token = $this->scrapeToken((string) $getResponse->getBody());

        // 2. El POST reutiliza ese token.
        $postResponse = $app->handle(
            self::request('POST', '/tasks', [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
                'title'      => 'Comprar pan',
            ])
        );

        self::assertSame(200, $postResponse->getStatusCode());
        self::assertStringContainsString('Comprar pan', (string) $postResponse->getBody());
    }

    public function test_post_con_token_invalido_redirige_al_login(): void
    {
        $response = self::app()->handle(
            self::request('POST', '/tasks', [
                'csrf_name'  => 'basura',
                'csrf_value' => 'basura',
                'title'      => 'No deberia guardarse',
            ])
        );

        // Sin el failureHandler del guard esto devolvería 400 "Failed CSRF
        // check!" en texto plano; el 303 comprueba que está conectado.
        self::assertSame(303, $response->getStatusCode());
        self::assertStringNotContainsString('No deberia guardarse', (string) $response->getBody());
    }

    public function test_post_htmx_con_token_invalido_devuelve_400_y_hx_trigger(): void
    {
        $response = self::app()->handle(
            self::request('POST', '/tasks', ['title' => 'x'], ['HX-Request' => 'true'])
        );

        self::assertSame(400, $response->getStatusCode());
        // El header es JSON con la clave `csrf`: es lo que lee `@csrf.window` del
        // layout. Un texto plano no tiene claves y el listener queda en undefined.
        $hxTrigger = $response->getHeaderLine('HX-Trigger');
        self::assertStringContainsString('csrf', $hxTrigger);

        $payload = json_decode($hxTrigger, true);
        self::assertIsArray($payload, 'HX-Trigger tiene que ser JSON.');
        self::assertArrayHasKey('csrf', $payload);
    }

    public function test_el_hx_trigger_del_csrf_tiene_alguien_que_lo_escuche(): void
    {
        // Que el header salga no alcanza: htmx no swapea un 400, así que sin un
        // listener el fallo queda mudo y la tarea desaparece sin error. Este caso
        // mira la RECEPCIÓN, que es el lado que se rompe al tocar el shell.
        self::assertStringContainsString(
            '@csrf.',
            $this->shellSource(),
            'El failureHandler emite HX-Trigger:{csrf} pero nada lo escucha: el fallo CSRF queda silencioso.'
        );
    }

    public function test_el_listener_de_csrf_lee_el_valor_del_evento(): void
    {
        // El texto vive en `.value`, no en el objeto entero: con `$event.detail`
        // el aviso mostraría `[object Object]`, y buscar sólo `@csrf.` pasaría
        // con las dos variantes.
        $layout = $this->shellSource();

        self::assertStringContainsString(
            '$event.detail.value',
            $layout,
            'El listener de CSRF tiene que leer $event.detail.value: con $event.detail el aviso dice [object Object].'
        );
        self::assertStringContainsString('@csrf.window=', $layout);
    }
}
```

### 20.4.1 Aislamiento: `$_SESSION` es global

`FlashTest` hace `$_SESSION = []` en `setUp()`, y PHPUnit corre todos los tests en **un solo proceso**: esa línea borra la sesión que otros tests necesitan. Dos salidas limpias: aislar por proceso (`processIsolation="true"` en `phpunit.xml`, más lento pero cada test tiene su propio `$_SESSION`) o guardar y restaurar en vez de pisar. No dejes el `$_SESSION = []` a secas sin el `tearDown()` que restaura: es el tipo de detalle que hace que un equipo odie los tests.

### 20.5 Errores: el 404 tiene que seguir siendo 404

`tests/Http/ErrorHandlingTest.php`:

```php
<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\Support\AppFactory;
use Tests\Support\HttpTestCase;

final class ErrorHandlingTest extends HttpTestCase
{
    public function test_ruta_inexistente_devuelve_404_y_no_500(): void
    {
        $response = self::app()->handle(self::request('GET', '/no-existe'));

        self::assertSame(404, $response->getStatusCode());
    }

    public function test_las_paginas_de_error_tambien_llevan_security_headers(): void
    {
        $response = self::app()->handle(self::request('GET', '/no-existe'));

        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertSame('DENY', $response->getHeaderLine('X-Frame-Options'));
    }

    /**
     * Un 404 no es un defecto: no hay stack trace que mirar. Si Whoops lo
     * renderiza igual, cada URL mal tipeada cuesta ~154 KB de HTML de debugger
     * (medido) en vez del ~1 KB de pages/errors/error.twig. En 32 bits ese
     * pico de memoria se paga caro (cap. 17), y de paso dejas de mirar la
     * página de error real porque todo 404 se ve igual de apocalyptic.
     *
     * También fija el contrato de S7: el mensaje sale en español (no el
     * "Not found." en inglés que manda el vendor) y la página carga el bundle
     * de daisyUI; sin ese <link> todas sus clases son inertes y el código de
     * estado vuelve a verse como texto plano.
     *
     * Este test corre con APP_DEBUG=true (lo que hay en .env), o sea que
     * Whoops está construido: verifica que la rama correcta sea la elegida.
     */
    public function test_un_404_htmx_devuelve_un_partial_sin_shell(): void
    {
        $response = self::app()->handle(
            self::request('GET', '/no-existe', [], ['HX-Request' => 'true'])
        );

        self::assertSame(404, $response->getStatusCode());

        $html = (string) $response->getBody();
        self::assertStringContainsString('alert alert-error', $html);
        self::assertStringNotContainsString('<!DOCTYPE html>', $html);
        self::assertStringNotContainsString('<html', $html);
    }

    public function test_metodo_no_permitido_devuelve_405(): void
    {
        $token = self::token('/login');

        $response = self::app()->handle(self::request('POST', '/', $token));

        self::assertSame(405, $response->getStatusCode());
    }

    public function test_un_500_en_produccion_no_filtra_la_excepcion(): void
    {
        $previous = $_ENV['APP_DEBUG'] ?? null;
        $_ENV['APP_DEBUG'] = 'false';
        AppFactory::reset();

        try {
            $response = self::app()->handle(self::request('GET', '/_test/boom'));
        } finally {
            if ($previous === null) {
                unset($_ENV['APP_DEBUG']);
            } else {
                $_ENV['APP_DEBUG'] = $previous;
            }
            AppFactory::reset();
        }

        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString('boom', (string) $response->getBody());
        self::assertStringContainsString('Algo salió mal de nuestro lado.', (string) $response->getBody());
    }

    public function test_un_404_no_gasta_la_pagina_de_whoops(): void
    {
        $response = self::app()->handle(self::request('GET', '/no-existe'));

        $response->getBody()->rewind();
        $html = $response->getBody()->getContents();

        self::assertStringNotContainsString('Whoops', $html);
        self::assertStringContainsString('No encontramos esa página.', $html);
        self::assertStringContainsString('/assets/daisyui-5.7.46.css', $html);
        self::assertLessThan(4096, strlen($html), 'El 404 deberia pesar bytes, no cientos de KB.');
    }
}
```

Ese segundo test existe por una razón concreta: el `SecurityHeadersMiddleware` tiene que ir **por fuera** del `ErrorMiddleware`. Si alguien lo mueve adentro, este test falla. El tercero atrapa la regresión de Whoops (y ojo: en SAPI `cli` el PrettyPageHandler no renderiza, así que el que realmente muerde ahí es `assertStringContainsString('No encontramos esa página.')` —el mensaje en español, no el `Not found.` del vendor—).

### 20.6 Routing: la raíz y el link que nadie testeaba

`tests/Http/RoutingTest.php`:

```php
<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\Support\HttpTestCase;

/**
 * El router, y sobre todo la ruta raiz.
 *
 * El segundo test existe por un bug concreto: `pages/errors/error.twig` cierra con
 * `<a href="/">Volver al inicio</a>`, y no había ninguna ruta en `/`. El botón
 * de la página de error era, él mismo, un link muerto. Ningún test lo detectó
 * porque todos asserteaban el status de `/no-existe` y nadie seguía el link.
 */
final class RoutingTest extends HttpTestCase
{
    public function test_la_raiz_responde_y_no_un_404(): void
    {
        $response = self::app()->handle(self::request('GET', '/'));

        self::assertSame(200, $response->getStatusCode());
    }

    public function test_la_raiz_presenta_el_stack(): void
    {
        $response = self::app()->handle(self::request('GET', '/'));

        $response->getBody()->rewind();
        $html = $response->getBody()->getContents();

        self::assertStringContainsString('Slim 4', $html, 'La raiz deberia mostrar el stack.');
    }

    public function test_la_raiz_no_ofrece_ingresar_si_ya_hay_sesion(): void
    {
        self::loginAs();

        $response = self::app()->handle(self::request('GET', '/'));

        $response->getBody()->rewind();
        $html = $response->getBody()->getContents();

        self::assertStringNotContainsString('href="/login"', $html);

        $tasksInstalled = is_file(dirname(__DIR__, 2) . '/routes/tasks.php');

        if (!$tasksInstalled) {
            self::assertStringContainsString('composer demo:tasks:install', $html);
            self::assertStringNotContainsString('composer demo:tasks:remove', $html);
        } else {
            self::assertStringContainsString('composer demo:tasks:remove', $html);
        }
    }

    public function test_el_boton_de_la_pagina_de_error_no_es_un_link_muerto(): void
    {
        // Si este test falla, volvio el bug: la pagina de error enlaza a una
        // ruta que no existe y el usuario queda atrapado en un 404.
        $app = self::app();

        $error = $app->handle(self::request('GET', '/no-existe'));
        $error->getBody()->rewind();
        $html = $error->getBody()->getContents();

        self::assertStringContainsString('href="/"', $html, 'La pagina de error deberia ofrecer volver al inicio.');

        $target = $app->handle(self::request('GET', '/'));

        // assertSame(200), no assertNotSame(404): un 500 también pasa
        // "distinto de 404" y dejaba el link muerto cubierto por un test verde.
        self::assertSame(200, $target->getStatusCode(), 'El destino del link de error tiene que responder.');
    }
}
```

**Un link es un contrato**: cuando tu app muestre una URL en pantalla, un test de que esa URL **responde** es más barato que cualquier test de que la pantalla se ve bien. Comprueba el destino, no el origen.

### 20.7 Borrar y recargar el panel: lo que htmx espera recibir

`framework/scaffolds/tasks/tests/Tasks/Http/DeleteTaskTest.php` (la D del CRUD; antes de este archivo, `grep -r "delete" tests/` no devolvía ningún DELETE — el botón más usado sin un solo test):

```php
<?php

declare(strict_types=1);

namespace Tests\Tasks\Http;

use App\Models\Task;
use Tests\Tasks\Http\TasksTestCase;

/**
 * El borrado, que es la acción del CRUD que depende de dónde viajan los tokens.
 *
 * Capa tests. htmx manda los params de un DELETE en el query string, y el `Guard`
 * sólo mira el cuerpo y los headers, nunca el query string; por eso el botón manda
 * los tokens con `hx-headers`. Los casos de acá miden las dos formas.
 *
 * Para tu entidad, copia el archivo y cambia el recurso.
 */
final class DeleteTaskTest extends TasksTestCase
{
    protected function setUp(): void
    {
        // `/tasks` exige login (RequireAuth): estos casos entran logueados.
        self::loginAs();
    }

    public function test_delete_con_los_tokens_en_headers_borra_la_tarea(): void
    {
        $task = Task::create(['title' => 'Comprar pan']);
        $token = self::token();

        $response = self::app()->handle(
            self::request('DELETE', '/tasks/' . $task->id)
                ->withHeader('HX-Request', 'true')
                ->withHeader('csrf_name', $token['csrf_name'])
                ->withHeader('csrf_value', $token['csrf_value'])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertNull(Task::find($task->id), 'La tarea siguió existiendo.');
        self::assertStringNotContainsString('Comprar pan', (string) $response->getBody());
    }

    public function test_delete_con_los_tokens_en_query_string_no_pasa_el_guard(): void
    {
        $task = Task::create(['title' => 'Comprar pan']);
        $token = self::token();

        $response = self::app()->handle(
            self::request('DELETE', '/tasks/' . $task->id . '?' . http_build_query($token))
                ->withHeader('HX-Request', 'true')
        );

        // Es la medición que explica por qué el botón usa `hx-headers`: el guard
        // rechaza porque no lee el query string. El 400 es el fallo reproducido.
        self::assertSame(400, $response->getStatusCode());
        self::assertNotNull(Task::find($task->id), 'Guard rechazó: no se borra nada.');
    }

    /**
     * Sin htmx el request es un navegador pidiendo un recurso que no existe, así que
     * corresponde el 404. La rama de htmx (200 con aviso en el panel) tiene su caso en
     * `ToastFlowTest`: un 404 dentro del panel metería la página de error en la lista.
     */
    public function test_borrar_un_id_inexistente_sin_htmx_responde_404(): void
    {
        $token = self::token();

        $response = self::app()->handle(
            self::request('DELETE', '/tasks/999999', $token)
        );

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('No encontramos esa página.', (string) $response->getBody());
    }

    public function test_eliminar_pide_confirmacion_con_modal_y_sin_confirm_nativo(): void
    {
        $task = Task::create(['title' => 'Comprar pan']);

        $html = (string) self::app()->handle(self::request('GET', '/tasks'))->getBody();

        self::assertStringNotContainsString('hx-confirm', $html, 'El confirm() nativo tiene que estar muerto.');
        self::assertStringContainsString('<dialog', $html);
        self::assertStringContainsString('¿Borrar esta tarea?', $html);
        // Sólo importa que el borrado apunte al recurso correcto: la posición del
        // query string tiene su propio caso en `ListStateContractTest`.
        self::assertStringContainsString('hx-delete="/tasks/' . $task->id . '?', $html);
    }
}
```

El segundo test no assertea lo deseado: assertea el bug. Si algún día `Guard` leyera el query string, este test daría 200 y habría que releerlo. Los dos juntos dejan escrito el contrato: los tokens del DELETE viajan en headers.

`framework/scaffolds/tasks/tests/Tasks/Http/PartialRenderTest.php` (qué recibe HTMX con `HX-Request` — protege el branch de `index()`):

```php
<?php

declare(strict_types=1);

namespace Tests\Tasks\Http;

use App\Models\Task;
use Tests\Tasks\Http\TasksTestCase;

/**
 * Qué recibe htmx y qué recibe el navegador en la misma ruta.
 *
 * Capa tests. Con `HX-Request` la respuesta es el panel y nada más: si llegara
 * `index.twig` (que extiende el layout), el swap anidaría el documento entero. Sin
 * `HX-Request` el fragmento es el problema opuesto: markup sin `<head>` ni estilos.
 *
 * Para tu entidad, copia el archivo y cambia la ruta.
 */
final class PartialRenderTest extends TasksTestCase
{
    protected function setUp(): void
    {
        // `/tasks` exige login (RequireAuth): estos casos entran logueados.
        self::loginAs();
    }

    public function test_get_sin_hx_request_devuelve_la_pagina_completa(): void
    {
        $response = self::app()->handle(
            self::request('GET', '/tasks')
        );

        self::assertSame(200, $response->getStatusCode());

        $html = (string) $response->getBody();

        self::assertStringContainsString('<!DOCTYPE html>', $html);
        self::assertStringContainsString('id="alta-tarea"', $html);
    }

    public function test_get_con_hx_request_devuelve_solo_el_panel(): void
    {
        $response = self::app()->handle(
            self::request('GET', '/tasks', [], ['HX-Request' => 'true'])
        );

        self::assertSame(200, $response->getStatusCode());

        $html = (string) $response->getBody();

        self::assertStringNotContainsString('<!DOCTYPE html>', $html, 'Un <html> completo dentro del panel duplica la página.');
        self::assertStringContainsString('id="tareas-panel"', $html);
    }

    /**
     * Una mutación sin htmx (un form con JS apagado, una URL directa, un curl) no puede
     * devolver `_panel.twig`: ese fragmento viaja sin `<head>`, sin hoja de estilos y sin
     * shell, así que la acción funciona pero parece rota.
     */
    public function test_post_sin_hx_request_devuelve_la_pagina_completa(): void
    {
        $token = self::token();

        $response = self::app()->handle(
            self::request('POST', '/tasks', [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
                'title'      => 'Comprar pan',
            ])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, Task::count(), 'La tarea no se creó: la respuesta no es la que se está probando.');

        $this->assertDocumentoCompleto((string) $response->getBody());
    }

    /**
     * El par del caso anterior: si `respond()` devolviera siempre la página entera,
     * cada swap anidaría el `<body>`. La suite de avisos no lo vería, porque mira los
     * avisos y no la forma del documento.
     */
    public function test_post_con_hx_request_devuelve_solo_el_panel(): void
    {
        $token = self::token();

        $response = self::app()->handle(
            self::request('POST', '/tasks', [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
                'title'      => 'Comprar pan',
            ], ['HX-Request' => 'true'])
        );

        self::assertSame(200, $response->getStatusCode());

        $html = (string) $response->getBody();

        self::assertStringNotContainsString('<!DOCTYPE html>', $html, 'Un <html> completo dentro del panel duplica la página.');
        self::assertStringContainsString('id="tareas-panel"', $html);
    }

    public function test_delete_sin_hx_request_devuelve_la_pagina_completa(): void
    {
        $task = Task::create(['title' => 'Comprar pan']);
        $token = self::token();

        $response = self::app()->handle(
            self::request('DELETE', '/tasks/' . $task->id, [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
            ])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertNull(Task::find($task->id), 'La tarea no se borró: la respuesta no es la que se está probando.');

        $this->assertDocumentoCompleto((string) $response->getBody());
    }

    /**
     * Lo que hace que el navegador pueda pintar la respuesta: el `<link>` de la hoja de
     * estilos separa una página de un fragmento, porque el doctype también podría venir
     * de un panel mal armado.
     */
    private function assertDocumentoCompleto(string $html): void
    {
        self::assertStringContainsString('<!DOCTYPE html>', $html, 'Sin doctype el navegador queda en modo quirks.');
        self::assertStringContainsString('<html', $html, 'La mutación devolvió un fragmento, no una página.');
        self::assertStringContainsString('rel="stylesheet"', $html, 'Sin la hoja de estilos la página se ve sin CSS.');
        self::assertStringContainsString('/assets/daisyui-5.7.46.css', $html);
    }
}
```

### 20.8 Edición: la U del CRUD

`framework/scaffolds/tasks/tests/Tasks/Http/EditTaskTest.php` (cubre render del form, persistencia del PUT, validación que rechaza **conservando lo tipeado**, id inexistente y token ausente):

```php
<?php

declare(strict_types=1);

namespace Tests\Tasks\Http;

use App\Models\Task;
use Tests\Tasks\Http\TasksTestCase;

/**
 * La edición inline: el panel vuelve con una fila en modo formulario.
 *
 * Capa tests. El form de edición vive dentro de `_list.twig`, o sea dentro de la
 * región que el swap reemplaza, así que lleva sus propios tokens CSRF: los hidden del
 * alta quedan fuera y no llegan. El PUT viaja como `application/x-www-form-urlencoded`
 * y lo parsea `addBodyParsingMiddleware()`.
 *
 * Para tu entidad, copia el archivo y cambia la ruta y los campos.
 */
final class EditTaskTest extends TasksTestCase
{
    protected function setUp(): void
    {
        // `/tasks` exige login (RequireAuth): estos casos entran logueados.
        self::loginAs();
    }

    public function test_get_edit_renderiza_el_formulario_de_la_fila(): void
    {
        $task = Task::create(['title' => 'Comprar pan']);

        $response = self::app()->handle(
            self::request('GET', '/tasks/' . $task->id . '/edit')
        );

        self::assertSame(200, $response->getStatusCode());

        $html = (string) $response->getBody();

        self::assertStringContainsString('aria-label="Miga de pan"', $html);
        self::assertStringContainsString('aria-current="page">Tareas', $html);

        // Sólo el recurso destino: la posición del query string tiene su caso en
        // `ListStateContractTest`.
        self::assertStringContainsString('hx-put="/tasks/' . $task->id . '?', $html);
        self::assertStringContainsString('value="Comprar pan"', $html);
        self::assertStringContainsString('name="csrf_name"', $html);
        self::assertStringContainsString('Cancelar', $html);
    }

    /**
     * Sin htmx la petición es un navegador pidiendo un documento, y el recurso no
     * existe. Devolver 200 con un cartel le miente al protocolo: un buscador indexa la
     * URL, un proxy la cachea y un `curl --fail` no falla.
     */
    public function test_get_edit_de_un_id_inexistente_sin_htmx_responde_404(): void
    {
        $response = self::app()->handle(
            self::request('GET', '/tasks/999999/edit')
        );

        self::assertSame(404, $response->getStatusCode());

        $html = (string) $response->getBody();

        self::assertStringContainsString('No encontramos esa página.', $html, 'Tiene que salir la página de error, no el panel.');
        self::assertStringNotContainsString('tareas-panel', $html, 'Un fragmento de la app dentro de un 404 es el bug opuesto.');
    }

    /**
     * La otra mitad: un request de htmx recibe el panel re-renderizado con el aviso,
     * porque un 404 le metería la página de error dentro del panel.
     */
    public function test_get_edit_de_un_id_inexistente_con_htmx_avisa_en_el_panel(): void
    {
        $response = self::app()->handle(
            self::request('GET', '/tasks/999999/edit', [], ['HX-Request' => 'true'])
        );

        self::assertSame(200, $response->getStatusCode());

        $html = (string) $response->getBody();

        self::assertStringContainsString('tareas-panel', $html);
        self::assertStringNotContainsString('hx-put=', $html, 'No hay fila que editar.');

        $payload = json_decode($response->getHeaderLine('HX-Trigger-After-Swap'), true);

        self::assertSame(
            'La tarea no existe o ya fue eliminada.',
            $payload['toasts']['items'][0]['message'] ?? null
        );
        self::assertStringNotContainsString(
            'La tarea no existe o ya fue eliminada.',
            $html,
            'Con htmx el aviso va en el header, no en el HTML.'
        );
    }

    public function test_put_con_token_valido_actualiza_la_tarea(): void
    {
        $task = Task::create(['title' => 'Comprar pan']);
        $token = self::token();

        $response = self::app()->handle(
            self::request('PUT', '/tasks/' . $task->id, [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
                'title'      => 'Comprar pan integral',
            ])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Comprar pan integral', $task->fresh()->title);
        self::assertStringContainsString('Comprar pan integral', (string) $response->getBody());
        // El swap vuelve a la lista normal: editing_id queda en null.
        self::assertStringNotContainsString('hx-put=', (string) $response->getBody());
    }

    /**
     * Un fallo de validación no es un 2xx, y el mensaje no va por el flash genérico:
     * vive pegado al campo (`errors.title`), con `aria-invalid` para el lector. Dos
     * avisos del mismo fallo serían ruido.
     */
    public function test_put_sin_titulo_devuelve_422_con_el_error_del_campo(): void
    {
        $task = Task::create(['title' => 'Comprar pan']);
        $token = self::token();

        $response = self::app()->handle(
            self::request('PUT', '/tasks/' . $task->id, [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
                'title'      => '',
            ])
        );

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('Comprar pan', $task->fresh()->title, 'La validación falló: el título no cambia.');

        $html = (string) $response->getBody();

        self::assertStringContainsString('Este campo es obligatorio.', $html, 'El mensaje en castellano tiene que llegar al campo.');
        self::assertStringContainsString('aria-invalid="true"', $html);
        self::assertStringNotContainsString('alert-error', $html, 'El error de un campo no se repite como flash.');
        // La fila se queda en modo formulario: si volviera a la lista, el
        // usuario pierde el lugar que estaba editando junto con el error.
        self::assertStringContainsString('hx-put=', $html);
    }

    public function test_put_invalido_conserva_lo_tipeado_en_lugar_del_guardado(): void
    {
        $task = Task::create(['title' => 'Comprar pan']);
        $token = self::token();
        $tipeado = str_repeat('b', 200);

        $response = self::app()->handle(
            self::request('PUT', '/tasks/' . $task->id, [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
                'title'      => $tipeado,
            ])
        );

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('Comprar pan', $task->fresh()->title, 'La validación falló: el título no cambia.');

        $html = (string) $response->getBody();

        self::assertStringContainsString(
            'value="' . $tipeado . '"',
            $html,
            'El input se repintó con el valor guardado y perdió lo tipeado.'
        );
        self::assertStringContainsString('aria-invalid="true"', $html);
        self::assertStringContainsString('No puede superar los 120 caracteres.', $html);
    }

    /**
     * Mismo criterio que el GET de edición: sin htmx el recurso pedido no existe, así
     * que un 200 con un cartel le mentiría al protocolo.
     */
    public function test_put_a_un_id_inexistente_sin_htmx_responde_404(): void
    {
        $token = self::token();

        $response = self::app()->handle(
            self::request('PUT', '/tasks/999999', [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
                'title'      => 'No debería guardarse',
            ])
        );

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('No encontramos esa página.', (string) $response->getBody());
        self::assertSame(0, Task::count(), 'No se creó ninguna fila nueva.');
    }

    public function test_put_a_un_id_inexistente_con_htmx_avisa_en_el_panel(): void
    {
        $token = self::token();

        $response = self::app()->handle(
            self::request('PUT', '/tasks/999999', [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
                'title'      => 'No debería guardarse',
            ], ['HX-Request' => 'true'])
        );

        self::assertSame(200, $response->getStatusCode());

        $payload = json_decode($response->getHeaderLine('HX-Trigger-After-Swap'), true);

        self::assertSame(
            'La tarea no existe o ya fue eliminada.',
            $payload['toasts']['items'][0]['message'] ?? null
        );
        self::assertSame(0, Task::count(), 'No se creó ninguna fila nueva.');
    }

    public function test_put_sin_token_devuelve_400_para_htmx(): void
    {
        $task = Task::create(['title' => 'Comprar pan']);

        $response = self::app()->handle(
            self::request('PUT', '/tasks/' . $task->id, ['title' => 'No debería guardarse'], ['HX-Request' => 'true'])
        );

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('Comprar pan', $task->fresh()->title);
    }
}
```

Nota el `alert-error` en el test del flash: el panel renderiza `alert alert-error` de daisyUI, y el test asserta esa clase (antes era `bg-red-100`). El contrato es el mismo ("el flash se renderiza"); el selector cambió con el rework visual. Y el test de `editing_title` deja por escrito que en fallo de validación el input conserva lo tipeado, no el valor guardado.

### 20.9 Auth: login, remember-me y la puerta

`tests/Http/AuthTest.php`. Los tests comparten proceso (y `$_SESSION`) con el resto de la suite: cada test parte de sesión limpia y deja las tablas vacías. La cookie remember se pasa a mano por header (el cliente de tests no guarda cookies solo) y hay que poblar `$_COOKIE` a mano porque el `ServerRequest` no lo hace:

```php
<?php

declare(strict_types=1);

namespace Tests\Http;

use Framework\Auth\RememberMe;
use Framework\Auth\RememberToken;
use App\Http\Controllers\Auth\AuthController;
use App\Models\User;
use Illuminate\Database\Capsule\Manager as Capsule;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\HttpTestCase;

/**
 * Auth v1: login/logout + remember-me + puerta de rutas protegidas.
 *
 * Los tests comparten proceso (y $_SESSION) con el resto de la suite: cada
 * test parte de sesión limpia y deja las tablas vacías. La cookie remember se
 * pasa a mano por header: el cliente de tests no guarda cookies solo.
 */
final class AuthTest extends HttpTestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        // Los tokens cuelgan del usuario por FK: se van antes que el usuario.
        RememberToken::query()->delete();
        parent::tearDown();
    }

    public function test_login_muestra_el_formulario(): void
    {
        $response = self::app()->handle(self::request('GET', '/login'));

        self::assertSame(200, $response->getStatusCode());

        $html = (string) $response->getBody();

        self::assertStringContainsString('name="csrf_name"', $html);
        self::assertStringContainsString('type="password"', $html);
        self::assertStringContainsString('name="remember"', $html);
    }

    /**
     * Un campo vacío no es un fallo de credenciales: el mensaje va pegado al
     * input que lo causó (per-field, con aria) y NO por el flash genérico.
     * El flash queda para credenciales y throttling, que no son un campo.
     *
     * S5: un fallo de validación no es un 2xx. El formulario se re-renderiza
     * igual, pero el status le dice al cliente (y al log del servidor) que la
     * petición no se completó.
     */
    public function test_login_rechaza_un_email_demasiado_largo(): void
    {
        $token = self::token('/login');

        $response = self::app()->handle(
            self::request('POST', '/login', [
                'email' => str_repeat('a', 161) . '@ejemplo.com',
                'password' => 'secreto123',
            ] + $token)
        );

        self::assertSame(422, $response->getStatusCode());
        self::assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function test_login_rechaza_un_password_demasiado_largo(): void
    {
        $token = self::token('/login');

        $response = self::app()->handle(
            self::request('POST', '/login', [
                'email' => 'yo@ejemplo.com',
                'password' => str_repeat('x', 73),
            ] + $token)
        );

        self::assertSame(422, $response->getStatusCode());
        self::assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function test_login_con_datos_invalidos_muestra_el_error_por_campo(): void
    {
        $token = self::token('/login');

        $response = self::app()->handle(
            self::request('POST', '/login', ['email' => '', 'password' => ''] + $token)
        );

        self::assertSame(422, $response->getStatusCode());

        $html = (string) $response->getBody();

        self::assertStringContainsString('id="login-email-error"', $html);
        self::assertStringContainsString('id="login-password-error"', $html);
        self::assertStringContainsString('aria-invalid="true"', $html);
        self::assertStringContainsString('aria-describedby="login-email-error"', $html);
        self::assertStringContainsString('Este campo es obligatorio.', $html);
        // El canal de credenciales no se usa para validación de campos.
        self::assertStringNotContainsString('Credenciales inválidas.', $html);
    }

    public function test_dummy_hash_es_un_bcrypt_valido_de_coste_12(): void
    {
        $info = password_get_info(AuthController::DUMMY_HASH);

        self::assertSame('bcrypt', $info['algoName']);
        self::assertSame(12, $info['options']['cost']);
        self::assertSame(60, strlen(AuthController::DUMMY_HASH));
        // El dummy nunca autentica, pero igual paga el coste de bcrypt.
        self::assertFalse(password_verify('cualquier-clave', AuthController::DUMMY_HASH));
    }

    public function test_login_con_credenciales_malas_no_entra_ni_dice_cual_fallo(): void
    {
        $this->createUser('yo@ejemplo.com', 'secreto123');
        $token = self::token('/login');

        foreach ([
            ['email' => 'otro@ejemplo.com', 'password' => 'secreto123'], // email inexistente
            ['email' => 'yo@ejemplo.com', 'password' => 'clave-errada'], // clave errada
        ] as $body) {
            $response = self::app()->handle(
                self::request('POST', '/login', $body + $token)
            );

            self::assertSame(200, $response->getStatusCode());
            // El MISMO mensaje en ambos casos: decir cuál falló es enumeración.
            self::assertStringContainsString('Credenciales inválidas.', (string) $response->getBody());
        }

        self::assertArrayNotHasKey('user_id', $_SESSION);
    }

    /**
     * El login no es una pantalla de la app: dentro del shell ofrecia
     * navegacion a una ruta protegida, que sin sesion redirige de vuelta a este mismo
     * formulario. Era una puerta que no lleva a ningun lado, y ademas mostraba
     * el header, el toggle de tema y el footer de una app a la que todavia no
     * se entro. Vive en layouts/auth.twig, no en layouts/app.twig.
     */
    public function test_el_login_no_se_renderiza_dentro_del_shell(): void
    {
        $html = (string) self::app()->handle(self::request('GET', '/login'))->getBody();

        self::assertStringContainsString('action="/login"', $html);
        self::assertStringNotContainsString('id="sidebar"', $html);
        self::assertStringNotContainsString('href="/_test/protected"', $html);
    }

    public function test_login_valido_redirige_y_abre_sesion(): void
    {
        $user = $this->createUser();
        $token = self::token('/login');

        $response = self::app()->handle(
            self::request('POST', '/login', [
                'email'    => 'yo@ejemplo.com',
                'password' => 'secreto123',
            ] + $token)
        );

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/', $response->getHeaderLine('Location'));
        self::assertSame($user->id, $_SESSION['user_id'] ?? null);
    }

    /**
     * Un POST /login sin token válido no autentica: el Guard corta antes del
     * controlador. Las credenciales del caso son correctas a propósito, así que
     * lo único que impide entrar es el token.
     */
    public function test_login_con_csrf_invalido_no_autentica(): void
    {
        $this->createUser();
        $token = self::token('/login');

        $response = self::app()->handle(
            self::request('POST', '/login', [
                'email'      => 'yo@ejemplo.com',
                'password'   => 'secreto123',
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => 'token-invalido',
            ])
        );

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login', $response->getHeaderLine('Location'));
        self::assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function test_login_rota_el_token_csrf(): void
    {
        $this->createUser();
        $old = self::token('/login');

        $response = self::app()->handle(
            self::request('POST', '/login', [
                'email' => 'yo@ejemplo.com',
                'password' => 'secreto123',
            ] + $old)
        );

        self::assertSame(303, $response->getStatusCode());
        self::assertSame([], $_SESSION['csrf'] ?? []);

        $new = self::token('/');
        self::assertNotSame($old['csrf_value'], $new['csrf_value']);
    }

    public function test_login_con_remember_emite_cookie_y_guarda_solo_el_hash(): void
    {
        $this->createUser();
        $token = self::token('/login');

        $response = self::app()->handle(
            self::request('POST', '/login', [
                'email'    => 'yo@ejemplo.com',
                'password' => 'secreto123',
                'remember' => '1',
            ] + $token)
        );

        $pair = $this->rememberPair($response);
        self::assertMatchesRegularExpression('/^[0-9a-f]{24}:[0-9a-f]{64}$/', $pair);

        [$selector, $validator] = explode(':', $pair);
        $row = RememberToken::query()->where('selector', $selector)->first();

        self::assertNotNull($row, 'El token no se persistió.');
        // En base solo el hash: si se filtra la base, el par no sirve.
        self::assertNotSame($validator, $row->hashed_validator);
        self::assertTrue(password_verify($validator, $row->hashed_validator));
    }

    public function test_remember_reanuda_sesion_y_rota_el_token(): void
    {
        $user = $this->createUser();
        $pair = $this->loginWithRemember($user);

        // Request nueva sin sesión pero con la cookie.
        $_SESSION = [];
        $response = self::app()->handle(
            self::request('GET', '/_test/protected', [], ['Cookie' => 'remember=' . $pair])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($user->id, $_SESSION['user_id'] ?? null, 'La cookie no reanudó la sesión.');

        // Rotación: el selector presentado queda como tombstone y nace otro.
        [$oldSelector] = explode(':', $pair);
        $old = RememberToken::query()->where('selector', $oldSelector)->first();
        self::assertNotNull($old);
        self::assertNotNull($old->rotated_at);
        self::assertSame(1, RememberToken::query()
            ->where('user_id', $user->id)
            ->whereNull('rotated_at')
            ->count());

        $newPair = $this->rememberPair($response);
        self::assertNotSame($pair, $newPair);
    }

    public function test_remember_reutilizar_un_token_rotado_quema_la_familia(): void
    {
        $user = $this->createUser();
        $pair = $this->loginWithRemember($user);

        // Primer uso: rota el token.
        $_SESSION = [];
        $first = self::app()->handle(
            self::request('GET', '/_test/protected', [], ['Cookie' => 'remember=' . $pair])
        );
        self::assertSame(200, $first->getStatusCode());
        $newPair = $this->rememberPair($first);
        self::assertNotSame($pair, $newPair);

        // Replay del token viejo: no autentica y quema toda la familia.
        $_SESSION = [];
        $replay = self::app()->handle(
            self::request('GET', '/_test/protected', [], ['Cookie' => 'remember=' . $pair])
        );

        self::assertSame(303, $replay->getStatusCode());
        self::assertArrayNotHasKey('user_id', $_SESSION);
        self::assertSame(0, RememberToken::query()->where('user_id', $user->id)->count());
    }

    /**
     * S8 (PRESERVE): la rotación pasa a ser delete + insert dentro de una
     * transacción, pero lo que ve el browser no cambia: la respuesta renueva la
     * MISMA cookie `selector:validator` con el MISMO formato de siempre, y el
     * par nuevo tiene que volver a entrar en el request siguiente. Si el insert
     * quedara a medias, la cookie saldría igual y no resolvería nada: el usuario
     * se enteraría recién al pedir la próxima página.
     */
    public function test_remember_rota_y_la_cookie_nueva_sigue_entrando(): void
    {
        $user = $this->createUser();
        $pair = $this->loginWithRemember($user);

        $_SESSION = [];
        $rotacion = self::app()->handle(
            self::request('GET', '/_test/protected', [], ['Cookie' => 'remember=' . $pair])
        );

        // Formato completo del header, igual que antes de la transacción.
        // SESSION_SECURE no está activo en la suite, así que no hay `; Secure`.
        self::assertMatchesRegularExpression(
            '/^remember=[0-9a-f]{24}:[0-9a-f]{64}; Path=\/; HttpOnly; SameSite=Lax; Max-Age='
                . RememberMe::TTL . '$/',
            'remember=' . $this->rememberRaw($rotacion)
        );

        // El par rotado es real: con él y sin sesión se vuelve a entrar.
        $_SESSION = [];
        $reintento = self::app()->handle(
            self::request('GET', '/_test/protected', [], ['Cookie' => 'remember=' . $this->rememberPair($rotacion)])
        );

        self::assertSame(200, $reintento->getStatusCode());
        self::assertSame($user->id, $_SESSION['user_id'] ?? null, 'La cookie rotada no reanudó la sesión.');
    }

    /**
     * S8: al salir de la rotación la conexión tiene que quedar FUERA de la
     * transacción. Un `beginTransaction` sin cerrar retiene el lock de escritura
     * de SQLite: el request que rota el token pasaría, y la escritura siguiente
     * del mismo proceso se quedaría esperando para siempre.
     *
     * Esto NO prueba la atomicidad, y conviene decirlo: probarla de verdad pide
     * inyectar una falla justo entre el delete y el insert, y no hay hook
     * público para abortar ahí sin tocar el código de producción. Lo que sí se
     * puede observar desde afuera es que la transacción se abre y se cierra, y
     * que la rotación igual terminó (queda una sola fila activa, la nueva).
     */
    public function test_remember_rota_y_no_deja_la_conexion_en_transaccion(): void
    {
        $user = $this->createUser();
        $pair = $this->loginWithRemember($user);

        $_SESSION = [];
        $response = self::app()->handle(
            self::request('GET', '/_test/protected', [], ['Cookie' => 'remember=' . $pair])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(0, Capsule::connection()->transactionLevel(), 'quedó una transacción abierta.');
        self::assertSame(1, RememberToken::query()
            ->where('user_id', $user->id)
            ->whereNull('rotated_at')
            ->count());
    }

    public function test_remember_adulterado_no_entra_y_quema_todo(): void
    {
        $user = $this->createUser();
        $pair = $this->loginWithRemember($user);
        [$selector] = explode(':', $pair);

        $_SESSION = [];
        $response = self::app()->handle(
            self::request('GET', '/_test/protected', [], ['Cookie' => 'remember=' . $selector . ':' . str_repeat('0', 64)])
        );

        self::assertArrayNotHasKey('user_id', $_SESSION);
        self::assertSame(0, RememberToken::query()->where('user_id', $user->id)->count());
        self::assertStringContainsString('Max-Age=0', $this->rememberRaw($response));
    }

    public function test_remember_expirado_no_entra_y_se_limpia(): void
    {
        $user = $this->createUser();
        $validator = str_repeat('a', 64);

        RememberToken::create([
            'selector'         => 'expiretest1234567890abcd',
            'user_id'          => $user->id,
            'hashed_validator' => password_hash($validator, PASSWORD_DEFAULT),
            'expires_at'       => time() - 60,
        ]);

        $_SESSION = [];
        $response = self::app()->handle(
            self::request('GET', '/_test/protected', [], ['Cookie' => 'remember=expiretest1234567890abcd:' . $validator])
        );

        self::assertArrayNotHasKey('user_id', $_SESSION);
        self::assertNull(RememberToken::query()->where('selector', 'expiretest1234567890abcd')->first());
        self::assertStringContainsString('Max-Age=0', $this->rememberRaw($response));
    }

    public function test_ruta_protegida_sin_login_redirige(): void
    {
        $response = self::app()->handle(self::request('GET', '/_test/protected'));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login', $response->getHeaderLine('Location'));
    }

    public function test_ruta_protegida_htmx_devuelve_hx_redirect(): void
    {
        $response = self::app()->handle(self::request('GET', '/_test/protected', [], ['HX-Request' => 'true']));

        // 200 + HX-Redirect (no 303): un redirect rompería el swap de HTMX.
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('/login', $response->getHeaderLine('HX-Redirect'));
    }

    public function test_logout_cierra_quema_remember_y_redirige(): void
    {
        $user = $this->createUser();
        // El token de logout se scrapea ANTES de entrar: logueado, GET /login
        // redirige a / y ya no hay form.
        $token = self::token('/login');
        $this->loginWithRemember($user);

        $response = self::app()->handle(
            self::request('POST', '/logout', $token)
        );

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login', $response->getHeaderLine('Location'));
        self::assertArrayNotHasKey('user_id', $_SESSION);
        self::assertSame(0, RememberToken::query()->where('user_id', $user->id)->count());
        self::assertStringContainsString('Max-Age=0', $this->rememberRaw($response));
    }

    /**
     * Un POST /logout sin token válido no cierra la sesión: el Guard rechaza
     * antes del controlador, así que el usuario sigue adentro y el remember-me
     * no se quema.
     */
    public function test_logout_con_csrf_invalido_no_cierra_la_sesion(): void
    {
        $user = $this->createUser();
        // El token se scrapea ANTES de entrar, igual que en el caso feliz.
        $token = self::token('/login');
        $this->loginWithRemember($user);
        $tokensBefore = RememberToken::query()->where('user_id', $user->id)->count();

        $response = self::app()->handle(
            self::request('POST', '/logout', [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => 'token-invalido',
            ])
        );

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login', $response->getHeaderLine('Location'));
        self::assertSame($user->id, $_SESSION['user_id'] ?? null);
        self::assertSame($tokensBefore, RememberToken::query()->where('user_id', $user->id)->count());
        self::assertStringNotContainsString('Max-Age=0', $this->rememberRaw($response));
    }

    public function test_login_estando_logueado_redirige_a_la_raiz(): void
    {
        self::loginAs();

        $response = self::app()->handle(self::request('GET', '/login'));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/', $response->getHeaderLine('Location'));
    }

    private function createUser(string $email = 'yo@ejemplo.com', string $password = 'secreto123'): User
    {
        return User::create([
            'email'         => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    /** Login con remember y devuelve el par crudo de la cookie emitida. */
    private function loginWithRemember(User $user): string
    {
        $token = self::token('/login');

        $response = self::app()->handle(
            self::request('POST', '/login', [
                'email'    => $user->email,
                'password' => 'secreto123',
                'remember' => '1',
            ] + $token)
        );

        self::assertSame(303, $response->getStatusCode());

        return $this->rememberPair($response);
    }

    private function rememberPair(ResponseInterface $response): string
    {
        $raw = $this->rememberRaw($response);

        self::assertNotSame('', $raw, 'No se emitió cookie remember.');

        return explode(';', $raw, 2)[0];
    }

    private function rememberRaw(ResponseInterface $response): string
    {
        foreach ($response->getHeader('Set-Cookie') as $line) {
            if (str_starts_with($line, 'remember=')) {
                return substr($line, strlen('remember='));
            }
        }

        return '';
    }
}
```

Dos consecuencias de tener rutas protegidas que te van a morder si no las sabes:

1. **Los tests base usan `/_test/protected`.** `AppFactory` registra esa ruta solo para la suite, así los tests de auth y base path no dependen del demo. Los tests del demo (`/tasks`) viven en `framework/scaffolds/tasks/tests/Tasks/` y se instalan con el scaffold.
2. **El esquema lo aplica Phinx, no `AppFactory`.** `tests/bootstrap.php` migra un SQLite temporal en `storage/cache/tests/`; `AppFactory` solo construye la app. No hay `CREATE TABLE` espejo que mantener: si agregas una migración, la suite la corre.

### 20.10 Paginación: matemática pura + flujo con 12 filas

`tests/Support/PaginationTest.php` (sin HTTP: clamp, ventana y slices contra la SQLite de tests — si esto está verde, lo raro en pantalla es maquetación, no datos):

```php
<?php

declare(strict_types=1);

namespace Tests\Support;

use Framework\Http\Pagination;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * La matemática de la paginación, sin HTTP: clamp, ventana y slices.
 * Si esto está verde, lo que se ve raro en pantalla es maquetación, no datos.
 */
final class PaginationTest extends TestCase
{
    protected function tearDown(): void
    {
        User::query()->delete();
    }

    public function test_clamp_acepta_solo_tamanos_permitidos(): void
    {
        self::assertSame(5, Pagination::clampPerPage(5));
        self::assertSame(10, Pagination::clampPerPage(10));
        self::assertSame(25, Pagination::clampPerPage(25));
        self::assertSame(50, Pagination::clampPerPage(50));
        self::assertSame(100, Pagination::clampPerPage(100));
        self::assertSame(10, Pagination::clampPerPage(15));
        self::assertSame(10, Pagination::clampPerPage(7));
        self::assertSame(10, Pagination::clampPerPage(0));
        self::assertSame(10, Pagination::clampPerPage(-5));
        self::assertSame(10, Pagination::clampPerPage('abc'));
        self::assertSame(10, Pagination::clampPerPage(null));
    }

    /** @return array<string, array{0: int, 1: int, 2: array}> */
    public static function windows(): array
    {
        return [
            'una sola'             => [1, 1, [1]],
            'pocas'                => [1, 5, [1, 2, 3, 4, 5]],
            'inicio'               => [1, 10, [1, 2, 3, 4, 5]],
            'segunda'              => [2, 10, [1, 2, 3, 4, 5]],
            'medio'                => [5, 10, [3, 4, 5, 6, 7]],
            'sexta'                => [6, 10, [4, 5, 6, 7, 8]],
            'final'                => [9, 10, [6, 7, 8, 9, 10]],
            'última exacta'        => [10, 10, [6, 7, 8, 9, 10]],
            'seis paginas, medio'  => [3, 6, [1, 2, 3, 4, 5]],
            'cuatro de seis'       => [4, 6, [2, 3, 4, 5, 6]],
        ];
    }

    #[DataProvider('windows')]
    public function test_ventana(int $current, int $last, array $expected): void
    {
        self::assertSame($expected, Pagination::window($current, $last));
    }

    /**
     * La ventana es un bloque contiguo de hasta cinco páginas, centrado en la
     * actual y recortado en los extremos. No hay ellipsis: los saltos largos
     * quedan en Primera/Anterior/Siguiente/Última.
     */
    public function test_la_ventana_es_contigua_y_no_pasa_de_cinco_entradas(): void
    {
        foreach (range(1, 12) as $last) {
            foreach (range(1, $last) as $current) {
                $pages = Pagination::window($current, $last);
                $caso = sprintf('ventana de %d en %d', $current, $last);

                self::assertLessThanOrEqual(Pagination::WINDOW_SIZE, count($pages), $caso);
                self::assertSame(range($pages[0], $pages[array_key_last($pages)]), $pages, $caso . ': bloque contiguo');
                self::assertContains($current, $pages, $caso . ': incluye la actual');
                self::assertGreaterThanOrEqual(1, $pages[0], $caso . ': no sale por izquierda');
                self::assertLessThanOrEqual($last, $pages[array_key_last($pages)], $caso . ': no sale por derecha');
            }
        }
    }

    public function test_pagina_intermedia_trae_su_slice_y_contadores(): void
    {
        $this->seedUsers(25);

        $p = Pagination::paginate($this->query(), 2, 10, '/tasks');

        self::assertSame(25, $p['total']);
        self::assertSame(10, $p['per_page']);
        self::assertSame(2, $p['current_page']);
        self::assertSame(3, $p['last_page']);
        self::assertSame(11, $p['from']);
        self::assertSame(20, $p['to']);
        self::assertCount(10, $p['items']);
        self::assertSame('/tasks', $p['base_url']);
    }

    public function test_pagina_fuera_de_rango_se_clampea_a_la_ultima(): void
    {
        $this->seedUsers(25);

        $p = Pagination::paginate($this->query(), 99, 10, '/tasks');

        self::assertSame(3, $p['current_page']);
        self::assertCount(5, $p['items']);
        self::assertSame(21, $p['from']);
        self::assertSame(25, $p['to']);
    }

    public function test_pagina_cero_o_negativa_es_la_primera(): void
    {
        $this->seedUsers(5);

        self::assertSame(1, Pagination::paginate($this->query(), 0, 10, '/t')['current_page']);
        self::assertSame(1, Pagination::paginate($this->query(), -3, 10, '/t')['current_page']);

        // 5 tiene que ser un tamano valido, no un valor que el clamp devuelva al
        // default: si el template ofrece un tamano que el server rechaza, el
        // usuario elige 5 y la lista le muestra 10 sin explicar nada.
        self::assertSame(5, Pagination::paginate($this->query(), 1, 5, '/t')['per_page']);

        // La lista de tamanos viaja con la paginacion para que el template no
        // tenga su propia copia: dos copias se desincronizan en cuanto alguien
        // agrega o quita un tamano en un solo lado.
        self::assertSame(Pagination::ALLOWED_PER_PAGE, Pagination::paginate($this->query(), 1, 10, '/t')['allowed_per_page']);
    }

    public function test_sin_filas_no_rompe_los_contadores(): void
    {
        $p = Pagination::paginate($this->query(), 1, 10, '/tasks');

        self::assertSame(0, $p['total']);
        self::assertSame(1, $p['last_page']);
        self::assertSame(0, $p['from']);
        self::assertSame(0, $p['to']);
        self::assertCount(0, $p['items']);
    }

    public function test_per_page_invalido_cae_al_default(): void
    {
        $this->seedUsers(25);

        $p = Pagination::paginate($this->query(), 1, 999, '/tasks');

        self::assertSame(10, $p['per_page']);
        self::assertSame(3, $p['last_page']);
    }

    private function query(): Builder
    {
        return User::orderByDesc('id');
    }

    private function seedUsers(int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            User::create([
                'email'         => sprintf('user%02d@example.test', $i),
                'password_hash' => 'not-a-real-hash',
            ]);
        }
    }
}
```

La ventana es ahora un bloque fijo de cinco páginas consecutivas, sin ellipsis, para que el paginador server-side se comporte como el de Tabulator; los saltos largos quedan cubiertos por Primera/Anterior/Siguiente/Última.

`framework/scaffolds/tasks/tests/Tasks/Http/PaginationFlowTest.php` (12 filas a propósito: con pocas, todo cae en página 1 y estos tests serían verdes sin paginar nada):

```php
<?php

declare(strict_types=1);

namespace Tests\Tasks\Http;

use App\Models\Task;
use Tests\Tasks\Http\TasksTestCase;

/**
 * Paginación de punta a punta: slices, tamaño de página y contadores.
 *
 * Capa tests. Con pocas filas todo cae en la página 1 y estos casos serían verdes sin
 * paginar nada, por eso se siembran 12. Para tu entidad, copia el archivo y ajusta la
 * ruta y el texto de las filas.
 */
final class PaginationFlowTest extends TasksTestCase
{
    protected function setUp(): void
    {
        // `/tasks` exige login (RequireAuth).
        self::loginAs();

        for ($i = 1; $i <= 12; $i++) {
            Task::create(['title' => sprintf('Tarea %02d', $i)]);
        }
    }

    public function test_pagina_dos_trae_las_mas_viejas_y_contadores(): void
    {
        $response = self::app()->handle(self::request('GET', '/tasks?page=2'));

        self::assertSame(200, $response->getStatusCode());

        $html = (string) $response->getBody();

        // Orden desc por id: la 1 y la 2 caen en la página 2, la 12 queda en la 1.
        self::assertStringContainsString('Tarea 01', $html);
        self::assertStringNotContainsString('Tarea 12', $html);
        self::assertStringContainsString('Mostrando 11 al 12 de 12 tareas', $html);
    }

    public function test_per_page_grande_mete_todo_en_una(): void
    {
        $response = self::app()->handle(self::request('GET', '/tasks?per_page=25'));

        $html = (string) $response->getBody();

        self::assertStringContainsString('Tarea 01', $html);
        self::assertStringContainsString('Tarea 12', $html);
        self::assertStringContainsString('Mostrando 1 al 12 de 12 tareas', $html);
    }

    public function test_per_page_invalido_cae_al_default(): void
    {
        $response = self::app()->handle(self::request('GET', '/tasks?per_page=999&page=2'));

        $html = (string) $response->getBody();

        self::assertStringContainsString('Mostrando 11 al 12 de 12 tareas', $html);
    }

    public function test_los_links_apuntan_al_panel_y_conservan_el_tamano(): void
    {
        $response = self::app()->handle(self::request('GET', '/tasks?page=2&per_page=10'));

        $html = (string) $response->getBody();

        self::assertStringContainsString('hx-get="/tasks?page=1&per_page=10"', $html);
        self::assertStringContainsString('hx-target="#tareas-panel"', $html);
    }
}
```

### 20.11 Qué NO testear

- **Eloquent.** Es de Laravel. `Task::create()` inserta una fila: eso es un test de SQLite, no tuyo.
- **Twig.** Es de Twig. Un test de render de plantillas testea el motor de plantillas.
- **Slim.** El framework ya tiene su propia suite.
- **daisyUI.** Las clases (`btn`, `alert-error`) son del sistema: testear que existen es testear la librería. Lo que SÍ se testea es que tu HTML las mencione donde corresponde (flash) y que los contratos (panel, tokens, branch HX) sigan vivos bajo el shell nuevo.

Y una regla de costo: **cada test que escribas tiene que pagar su mantenimiento**. Un test que asserta comportamiento trivial o que se rompe con cada refactor es peor que nada, porque entrenas a ignorar rojas. Si no te da miedo que falle, no lo escribas.

## 21. Troubleshooting: síntomas, no theory

Cada entrada lleva un tag que dice de dónde sale:

| Tag | Significado |
|---|---|
| **[v]** | Verificado aquí: lo corrí contra el proyecto de referencia de esta guía y te paso la salida real. |
| **[t]** | **No verificado en dispositivo.** Es lo más probable en un teléfono real, pero nadie lo ejecutó todavía. Trata la salida esperada como hipótesis, no como hecho. |
| **[d]** | Comportamiento documentado por el proyecto upstream. No lo probé yo. |

### 21.1 La app no instala: `Unable to locate package`

**[t]** Toda la guía asume que `pkg` tiene paquetes `arm`.

```bash
uname -m                        # armv7l = 32-bit, aarch64 = 64-bit
pkg update
pkg install php -y
```

Si sigue sin encontrar el paquete, cambia de mirror y reintenta (`termux-change-repo`). Si ni así, no sigas con el cap. 2: sin PHP no hay Composer que valga.

### 21.2 PHP no trae SQLite

```bash
php -m | grep -i sqlite
# esperado: pdo_sqlite y sqlite3
```

En Termux el paquete `php` normalmente los trae adentro. **[t]** Comprueba con `which php` que esté bajo `$PREFIX/bin`.

### 21.3 La base no se crea o apunta a otro lado

**[v]** La versión vieja de esta guía moría aquí con `QueryException` cruda. Ahora el container tiene default relativo + autocreación + `RuntimeException` accionable (cap. 6): si ves ese mensaje, ejecuta `pwd` en la raíz y corrige `DB_DATABASE`.

Dos casos que el mensaje no cubre, a saber:

1. **`DB_DATABASE` resolvió a un archivo distinto en cada comando** (cap. 11: `phinx.php`, el container y `composer db:backup` leen la misma variable, pero cada uno la resuelve al arrancar, así que un `.env` distinto, un export en la sesión o un `cd` que cambia el default relativo dan paths distintos). Si el demo dice `no such table: tasks` justo después de migrar, es esto: compara el path efectivo en los dos lados, o borra la variable (default relativo para todos).
2. **`no such table: tasks` en un clon fresco** significa que el demo no está instalado: la base no incluye `tasks` por diseño. Ejecuta `composer demo:tasks:install` (copia, migra y siembra) o, si solo quieres las tablas base, `composer migrate`. Lo mismo vale para `contacts`, `notes` e `invoices`: sus tablas no existen hasta instalar ese demo.

```bash
ls -la database/                # ¿existe el archivo? ¿cuánto pesa?
vendor/bin/phinx status         # up o down
```

### 21.4 Composer muere sin decir nada

**[t]** `composer install` no imprime error de PHP y tu shell vuelve. OOM killer del kernel.

```bash
composer install:termux; echo "exit=$?"
# exit=137 es la firma del OOM killer (128 + 9 = SIGKILL)
```

La solución no es `-1`, es `install:termux` (cap. 18.1).

### 21.5 `Class "Respect\Validation\Validator" not found` o `V::create()` falla

**[v]** Aparece **en la primera request**, no en el `composer install`:

```bash
composer show respect/validation | head -2
# versions : * 2.5.0     <- correcto
# versions : * 3.x.x     <- 3.x, donde Validator pasó a ser interface
```

Causa: `composer require respect/validation` sin el `^2.0`. Corrige el `require` y `composer update respect/validation`.

### 21.6 Página de error vacía (0 bytes)

**[v]** `Twig::render()` escribe en el stream **sin rebobinar**: con el cursor al final, `getContents()` devuelve `''`. El fix (`$stream->rewind()`) ya está en el cap. 7, pero lo vas a ver si tocaste esa parte. Otro camino al mismo síntoma: un `error.twig` con error de sintaxis en `resources/views/pages/errors/` (degrada a texto plano a propósito). Para descartar la cache:

```bash
rm -rf storage/cache/twig
```

### 21.7 Un 404 que devuelve 500, o un 404 que pesa 154 KB

**[v]** Bug de Whoops, dos síntomas: 404 como 500 (`allowQuit(false)`/`sendHttpCode(false)` ausentes) y 404 de 154 KB (Whoops atendiendo 4xx; la rama correcta es `$status >= 500`).

```bash
curl -sI http://127.0.0.1:8080/no-existe | head -5
# esperas HTTP/1.1 404 + X-Frame-Options: DENY + X-Content-Type-Options: nosniff
```

### 21.8 La sesión no persiste

**[t]** Sin error visible: deslogueos o CSRF mismatch. Tres causas en orden: `session.save_path` limpiado por Android (cap. 18.4), `secure => true` sin HTTPS (la cookie no viaja), directorio inexistente (el bootstrap ya crea `storage/sessions/`).

```bash
curl -sI http://127.0.0.1:8080/tasks | grep -i set-cookie
# esperado: mi_app_session=...; path=/; HttpOnly; SameSite=Lax
```

### 21.9 El toast de CSRF no aparece

**[v]** El backend emite `HX-Trigger: {"csrf":"..."}` y el navegador lo ignora: el listener tiene que estar en el layout (el panel se reemplaza con cada swap).

```bash
curl -sI -X POST http://127.0.0.1:8080/tasks | grep -i hx-trigger
curl -s http://127.0.0.1:8080/tasks | grep -c 'csrf.window'
# esperado: 1 o más
```

### 21.10 La página se ve sin estilos o sin interactividad

**Ya no es la red**: los assets están vendorizados (cap. 14), así que "el CDN no cargó" dejó de existir como causa. Quedan dos:

1. **El archivo no se sirve**: `curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8080/assets/daisyui-5.7.46.css` tiene que dar 200. Si da 404, `public/assets/` no viajó (revisa que no lo hayas metido al `.gitignore`).
2. **El SRI no matchea**: el navegador rechaza el archivo entero y solo lo dice en la consola (`chrome://inspect` con el cable). Causa típica: CRLF tras un checkout en Windows — para eso está el `.gitattributes` (cap. 5). Verifica con el one-liner PHP del cap. 14.1.

### 21.11 La app se muere cuando apagas la pantalla

**[t]** Android suspende el proceso: `termux-wake-lock` (cap. 17.1). Si muere al **cerrar la terminal**, es `tmux` (cap. 17.2). Son dos muertes distintas.

### 21.12 `Address already in use`

**[v]** Otro proceso tiene el puerto (`tmux ls`, `lsof -i :8080` o `ss -ltnp | grep 8080`). Mata el proceso viejo en vez de abrir un puerto nuevo cada vez.

### 21.13 HTMX se cuelga o dos requests se pisan

**[v]** `php -S` single-threaded: `PHP_CLI_SERVER_WORKERS=4` + `session.lazy_write=1` (caps. 17.4 y 18.2).

### 21.14 Cómo leer el log cuando todo lo anterior falló

**[v]** El error handler loguea **5xx como `error` y 4xx como `info`** a propósito.

```bash
tail -f storage/logs/app.log
mkdir -p storage/logs storage/cache storage/sessions   # si Monolog calla, es esto
```

### 21.15 "No puede conectarse": `localhost` no es `127.0.0.1`

**[v]** `php -S localhost:8080` puede quedar escuchando solo en IPv6 (`::1`) mientras el navegador pide `127.0.0.1`. **No uses `localhost` como bind**: `127.0.0.1` (o `0.0.0.0` sólo si de verdad quieres exponerlo en la LAN, cap. 17.3), que es lo que ya hace `php -S 127.0.0.1:8080 -t public` (cap. 17).

### 21.16 Clases `is-drawer-*` sin efecto

**[v]** El ejemplo plegable de la doc de daisyUI usa `is-drawer-open:`/`is-drawer-close:`. Esas variantes **no existen en el CSS linkeado** (cero ocurrencias en `daisyui-5.7.46.css`; necesitan el compilador con daisyUI como plugin). Si las copias, quedan como clases muertas que *parecen* funcionar. Por eso el collapse de esta guía es Alpine + utilities estándar (cap. 15).

### 21.17 El icono de plegado no cambia de dirección

**[v]** `rotate-180` de Tailwind v4 usa la propiedad CSS `rotate`, que **se suma** al `transform` manual (180+180=360): con ambos, el icono vuelve a `<<` siempre. Una sola fuente de verdad: la rotación sale del CSS pre-pintado (`data-sidebar-mini`), nunca de una clase Alpine a la vez.

### 21.18 Phinx se queja del `.env` o la tabla no existe

**[v]** `Unable to read any of the environment file(s)` en un clon sin `.env`: `phinx.php` ya usa `safeLoad()`. Y `no such table` = ejecuta `composer migrate` (cap. 21.3).

### 21.19 Flash animado al recargar con el menú plegado

**[v]** Alpine aplica el estado de `localStorage` post-paint con la transición activa: el sidebar se ve abrir y cerrarse. La fix es pre-pintar (script + CSS en `<head>`, cap. 15): misma receta que el flash del tema oscuro.

### 21.20 `requires php-64bit` al instalar en el teléfono

**[v]** Este es el error literal que te escupe el solver en 32 bits (armv7l), y el único de esta guía que NO se arregla en el teléfono:

```
Problem 1
  - Root composer.json requires robmorgan/phinx ^0.16.12 -> satisfiable by robmorgan/phinx[0.16.12].
  - robmorgan/phinx 0.16.12 requires php-64bit >=8.1 -> the php-64bit package is disabled by your platform config.
```

Leelo bien: no es tu PHP viejo ni tu mirror. Phinx 0.14/0.15/0.16 exigen `php-64bit` por arquitectura (verificado paquete por paquete contra Packagist; la 0.16.12 ni pide `php` a secas). En 32 bits es imposible, punto. Y NO lo arregles con `composer update` en el teléfono: el solver no puede inventar un Phinx 0.16 de 32 bits que no existe.

La fix vive en el repo, no en tu teléfono (cap. 4: pin `^0.13`, última línea sin el requisito):

```bash
cd ~/slim4-homemade-framework
git pull
composer install:termux
composer migrate
php -S 127.0.0.1:8080 -t public
```

Si el `install` te sugiere `update`, es porque tu clon es anterior al fix: el `pull` lo resuelve. Regla de oro que este bug deja escrita: **en 32 bits el teléfono nunca resuelve dependencias** — instala (`install`) lo que se resolvió en 64 bits y vino en el lock. El `update` en Termux no es una herramienta, es el síntoma de que algo hay que traer de otro lado.

### 21.21 `Invalid CSRF storage` al bootear en tests (o al registrar rutas)

**[v]** Mensaje completo: `Invalid CSRF storage. Use session_start() before instantiating the Guard middleware or provide array storage.` Pasa si resuelves `Guard` del container al **registrar** rutas (como hacía el cierre de `/` para el form de logout): al construirse exige sesión iniciada y en registro todavía no hay ninguna. La fix es resolverlo **en request**, dentro del cierre (cap. 9) — en ejecución la sesión ya la abrió `SessionMiddleware`.

### 21.22 Suite roja de golpe tras proteger una ruta

**[v]** Proteges `/tasks` con `RequireAuth` y varios tests se ponen rojos con 303: no es regresión, es la puerta funcionando. Los tests viejos tienen que entrar logueados (inyectar `$_SESSION['user_id']` en `setUp()` + limpiar en `tearDown()`); la auth en sí se testea en `AuthTest`, no ahí. Si un test de `/tasks` falla con 303 después de un cambio de middleware, lo primero es mirar la sesión, no el controlador.

### 21.23 `Duplicate migration` con versión `2147483647`

**[v]** Si tu error dice `has the same version as "2147483647"` (precedido de warnings `The float-string "2026..." is not representable as an int, cast occurred ... Util.php on line 93`), **no tienes archivos duplicados**: tienes saturación de enteros de 32 bits. Phinx castea el prefijo `YYYYMMDDHHMMSS` a `int`; en `armv7l` todo prefijo moderno vale `PHP_INT_MAX`, así que las N migraciones son "la misma" para el tracker. La fix es versiones secuenciales (`001_`, `002_`...), que ya trae el repo (cap. 11.1): `git pull` + `composer migrate`. Si el duplicado es entre dos archivos con el MISMO prefijo creado por tú (dos `create` en el mismo segundo), renombra a prefijo único respetando el orden — pero en 32 bits renombra siempre, no solo en colisión.

### 21.24 `The process ... exceeded the timeout of 300 seconds` al levantar el servidor

**[v]** Si el servidor de dev se muere solo a los 5 minutos y ves `The process "php -S 0.0.0.0:8080 -t public" exceeded the timeout of 300 seconds`, no lo mató PHP ni Android: **lo mató Composer**. `composer run-script` ejecuta cada script como subproceso con un `process-timeout` configurable, cuyo default son 300 s (`composer config process-timeout` → `300`). Al vencer, el proceso hijo se mata y el servidor queda muerto aunque tu terminal siga viva.

La fix no es subir el timeout: es no envolver un servidor de larga vida en un runner de scripts. Directo, sin intermediario:

```bash
php -S 127.0.0.1:8080 -t public
```

Por eso el repo ya no tiene `composer serve` funcional: quedó como guarda (`scripts/serve.php`) que aborta con esta explicación. Si por alguna razón necesitas forzar el camino viejo, `COMPOSER_PROCESS_TIMEOUT=0` desactiva el límite — pero entonces el servidor vive dentro de Composer igual, con una capa de subproceso que no aporta nada (y los `Ctrl+C` se comportan peor).

## 22. Cómo verificar esta guía tú mismo

Todo lo que la guía afirma es reproducible. Los capítulos 4 a 20 son código y se **ejecutan**; los capítulos 1 a 3 y 17 a 19 son afirmaciones sobre tu teléfono y **no** se verifican desde afuera. Por eso este capítulo está partido en dos.

### 22.1 Nivel A — cinco minutos, los chequeos que pagan

```bash
# 1. Dependencias: 2.x o la app revienta en la primera request (cap. 4)
composer show respect/validation | head -2
# esperado: versions : * 2.5.0

# 2. Suite completa: el esqueleto, no la demo (cap. 20)
composer test
# esperado: OK (la cifra la imprime este comando)

# 2b. Las copias de archivos de esta guía están al día con el repo (intro)
composer docs:sync
# esperado: "nada que sincronizar"; si reescribió algo, commitealo

# 3. El 404 tiene que seguir siendo 404, con sus headers (caps. 7 y 7.2)
php -S 127.0.0.1:8080 -t public &
curl -sI http://127.0.0.1:8080/no-existe | head -5
# esperado: HTTP/1.1 404
#           X-Frame-Options: DENY
#           X-Content-Type-Options: nosniff
#           Referrer-Policy: strict-origin-when-cross-origin

# 4. El 404 tiene que pesar bytes, no cientos de KB (cap. 7)
curl -s http://127.0.0.1:8080/no-existe | wc -c
# esperado: cientos de bytes, no cientos de KB (el test exige < 4096)

# 5. La cookie de sesión tiene que viajar (cap. 8). Ojo: /tasks ahora exige
# login, así que la cookie se verifica contra /login (pública, con sesión).
curl -sI http://127.0.0.1:8080/login | grep -i set-cookie
# esperado: mi_app_session=...; path=/; HttpOnly; SameSite=Lax

# 5b. La puerta (cap. 9.2): sin login, /tasks no muestra nada.
curl -s -o /dev/null -w "%{http_code} %{redirect_url}\n" http://127.0.0.1:8080/tasks
# esperado: 303 .../login
curl -sI -H "HX-Request: true" http://127.0.0.1:8080/tasks | grep -i hx-redirect
# esperado: HX-Redirect: /login (200, no 303: el swap no sigue redirects)
```

Chequeos extra del frontend vendorizado (cap. 14) y el login (cap. 9.2):

```bash
curl -s http://127.0.0.1:8080/login | wc -c
# esperado: ~10910 (varía unos bytes con cada token CSRF).
# Lo que no puede salir es 0.
curl -s http://127.0.0.1:8080/login | grep -c 'csrf.window'
# esperado: 1 o más — el listener de CSRF tiene que estar en el layout
curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8080/assets/daisyui-5.7.46.css
# esperado: 200
curl -s http://127.0.0.1:8080/ | wc -c
# esperado: ~12686 (varía con los tokens)
```

Y el flujo de login punta a punta con cookie-jar (cap. 9.2) — la prueba que el Nivel A no cubre pero tú sí deberías hacer una vez:

```bash
curl -s -c jar.txt http://127.0.0.1:8080/login -o login.html
# extrae csrf_name/csrf_value del HTML y:
curl -s -b jar.txt -c jar.txt --data-urlencode "csrf_name=..." \
  --data-urlencode "csrf_value=..." --data-urlencode "email=TU_EMAIL" \
  --data-urlencode "password=TU_CLAVE" --data-urlencode "remember=1" \
  -i http://127.0.0.1:8080/login | grep -E "^(HTTP|Location|Set-Cookie)"
# esperado: 303, Location: /tasks, Set-Cookie de sesión + remember=... (HttpOnly, Max-Age)
curl -s -b jar.txt http://127.0.0.1:8080/tasks | wc -c
# esperado: >0 (con jar logueado; sin jar es el 303 del chequeo 5b)
```

### 22.2 Nivel B — cuarenta y cinco minutos, el que de verdad importa

La guía se verificó contra un proyecto de referencia (el código es correcto), pero eso no garantiza que no haya un salto raro o un comando que haya que improvisar. Para detectarlo, sé un lector ciego de tu propia guía:

```bash
mkdir -p ~/verificacion && cd ~/verificacion
```

Sigue los capítulos 1 a 20 **de corrido, sin abrir el proyecto de referencia**. Anota cada comando que tengas que improvisar (es el hueco), cada error que no esté en el capítulo 21 (sumalo) y cada paso que no entiendas sin contexto. Si no anotaste nada, la guía está completa.

### 22.3 Nivel C — el script que usé para encontrar los huecos

Compara cada línea no trivial de tu proyecto contra el texto de la guía y te dice qué no está documentado:

```bash
G=guia-stack-php-termux.md
for f in $(find app config routes tests resources bootstrap -type f \
           \( -name '*.php' -o -name '*.twig' \) 2>/dev/null); do
  miss=$(grep -vE '^\s*(//|\*|#|\{#)' "$f" | grep -vE '^\s*$' | sed 's/^\s*//' \
         | while read -r l; do grep -qF -- "$l" "$G" || echo x; done | wc -l)
  [ "$miss" -gt 0 ] && echo "$f: $miss lineas NO documentadas"
done
```

Dos detalles que no son opcionales: el `--` en `grep -qF --` (sin él, toda línea que empiece con `->` la interpreta como opción) y el descarte de comentarios a propósito (**el script no verifica comentarios, solo código**).

Salida real en este repo — **no es «nada»** — con `G` apuntando a la guía (aquí vive en `docs/`) y sin demos instalados:

```text
config/auth.php: 1 lineas NO documentadas
tests/Http/BasePathTest.php: 35 lineas NO documentadas
tests/Http/LoginThrottleTest.php: 71 lineas NO documentadas
tests/Http/PaginationTest.php: 32 lineas NO documentadas
tests/Http/SecurityHeadersTest.php: 51 lineas NO documentadas
tests/Http/SessionSecurityTest.php: 18 lineas NO documentadas
tests/Support/BackupTest.php: 87 lineas NO documentadas
tests/Support/CodeBlocksTest.php: 66 lineas NO documentadas
tests/Support/ComponentContractTest.php: 241 lineas NO documentadas
tests/Support/ControllerViewDefaultsTest.php: 39 lineas NO documentadas
tests/Support/DemoInstallerTest.php: 324 lineas NO documentadas
tests/Support/DocsLiveViewNamesTest.php: 46 lineas NO documentadas
tests/Support/DocsViewPathsTest.php: 41 lineas NO documentadas
tests/Support/EnvTest.php: 46 lineas NO documentadas
tests/Support/HttpTestCase.php: 44 lineas NO documentadas
tests/Support/LayoutContractTest.php: 144 lineas NO documentadas
tests/Support/LoggingTest.php: 26 lineas NO documentadas
tests/Support/RuntimeRequirementsTest.php: 18 lineas NO documentadas
tests/Support/ScaffoldViewStructureTest.php: 8 lineas NO documentadas
tests/Support/SchemaIntegrityTest.php: 24 lineas NO documentadas
tests/Support/ShellBreadcrumbContractTest.php: 31 lineas NO documentadas
tests/Support/UrlTest.php: 37 lineas NO documentadas
tests/Support/ViewClassIntegrityTest.php: 249 lineas NO documentadas
tests/Support/ViewComponentsTest.php: 61 lineas NO documentadas
tests/Support/ViewStructureTest.php: 48 lineas NO documentadas
resources/views/components/feedback/alert.twig: 15 lineas NO documentadas
resources/views/components/form/field.twig: 47 lineas NO documentadas
resources/views/components/list/simple.twig: 13 lineas NO documentadas
resources/views/components/table/tabulator.twig: 12 lineas NO documentadas
resources/views/components/ui/action-bar.twig: 10 lineas NO documentadas
resources/views/components/ui/button.twig: 53 lineas NO documentadas
resources/views/components/ui/modal.twig: 32 lineas NO documentadas
resources/views/components/ui/page-header-title.twig: 13 lineas NO documentadas
resources/views/components/ui/page-header.twig: 18 lineas NO documentadas
resources/views/layouts/auth.twig: 44 lineas NO documentadas
resources/views/layouts/parts/footer.twig: 4 lineas NO documentadas
resources/views/layouts/parts/head.twig: 14 lineas NO documentadas
resources/views/layouts/parts/ink-tokens.twig: 15 lineas NO documentadas
resources/views/layouts/parts/sidebar.twig: 38 lineas NO documentadas
resources/views/layouts/parts/toasts.twig: 32 lineas NO documentadas
resources/views/layouts/parts/topbar.twig: 43 lineas NO documentadas
resources/views/pages/errors/_htmx.twig: 4 lineas NO documentadas
```

Lo que reporta son, casi todos, archivos que la guía referencia por ruta pero no transcribe línea por línea (`tests/Support/*`, los componentes y los partials del shell) más una línea de `config/auth.php`: es la deuda de documentación, medida — y la lista cambia con la versión del repo y con los demos instalados (`app/Models/Task.php` y `app/Http/Controllers/TaskController.php` aparecen al instalar el demo). Y el alcance honesto: el `find` cubre `app`, `config`, `routes`, `tests`, `resources` y `bootstrap` — `composer.json`, `.env`, `.gitignore` y `.gitattributes` están fuera del escaneo y se verifican a ojo contra los caps. 4 y 5. Los assets vendorizados (`.js`/`.css`) también están fuera: no se copian bytes a una guía, se verifican con el SRI del cap. 14.1.

### 22.4 El chequeo de cinco segundos que sí depende de tu teléfono

```bash
uname -m                        # armv7l = 32-bit
pkg install php -y              # ¿existe php para tu arquitectura?
php -m | grep -i sqlite         # pdo_sqlite y sqlite3 tienen que aparecer
php -r "echo ini_get('memory_limit'), PHP_EOL;"
```

Si `pkg install php` responde `Unable to locate package`, vuelve al 21.1.

### 22.5 Lo que esta guía NO puede verificar por tú

| No verificado | Por qué | Cómo lo cierras |
|---|---|---|
| Que `pkg` tenga paquetes `arm` | Estado de un repo ajeno y cambiante | 22.4, o 21.1 si falla |
| Que funcione `termux-wake-lock` | Necesita Android suspendiendo el proceso | 21.11, en el teléfono |
| Consumo real de RAM bajo OOM killer | Es el OOM killer del kernel, no PHP | Cap. 18.1, con `echo "exit=$?"` |
| Que SQLite ande bien con WAL en Android | El backup tiene que llevar `-wal` y `-shm` | Cap. 18.6 |
| Render visual del shell (sidebar, temas) | Sin ojo no hay verificación de diseño | Abrir `/` y `/tasks` en el teléfono, claro y oscuro |

Todo lo demás — lógica PHP, pipeline, sesiones, CSRF, tests, headers, SRI, contratos HTMX — está verificado por ejecución, y el Nivel A lo reproduce en cinco minutos.

## 23. Archivos que existen pero NO se replican

Para que el cruce `git ls-files` vs. esta guía cierre sin fantasmas, esto es lo que hay en el repo y por qué no tiene capítulo con código para copiar:

| Archivo(s) | Por qué no se replica |
|---|---|
| `composer.lock`, `vendor/` | El lock se genera con `composer require` al seguir los caps. 4 y 20; `vendor/` se instala, nunca se escribe a mano. El lock SÍ viaja en git (cap. 18.1), vendor nunca. |
| `.env` | Local y gitignored: se **genera** con `cp .env.example .env` (cap. 5), no se copia de esta guía. |
| `database/database.sqlite` (+ `-wal`/`-shm`) | Lo crea la app sola (cap. 6) y el schema lo pone `composer migrate` (cap. 11). Nunca va a git. |
| `storage/` | Lo crea el bootstrap (cap. 7). Nunca va a git. |
| `odd/tasks/*.md` | Registros de trabajo del desarrollo (decisiones, evidencia, próximos pasos). Útiles para entender *por qué*, innecesarios para replicar el *qué*. |
| `README.md` | La puerta de entrada del repo (arranque, receta CRUD, comandos). Se lee, no se programa — igual que esta guía. |
| `app/Support/README.md` | Nota de capa: `app/Support/` es para helpers propios de la app; el framework vive en `framework/`. Se lee, no se programa. |
| `.phpunit.cache/` | Cache local de PHPUnit. |
| `docs/guia-stack-php-termux.md` | Esta guía. Se lee, no se programa. |
| `framework/Docs/CodeBlocks.php`, `scripts/docs-sync.php`, `tests/Support/CodeBlocksTest.php` | El generador de copias de esta misma guía: parsea los fences y reescribe cada copia declarada desde el repo. No se replica porque es la herramienta que mantiene este documento, no parte del framework (intro). |

> Todo lo demás (`app/Models/User.php`, `framework/Auth/RememberToken.php`, `framework/Auth/Auth.php`, `RememberMe.php`, `CsrfTokens.php`, los dos middlewares de auth, `AuthController.php`, `resources/views/pages/auth/login.twig`, `tests/Http/AuthTest.php`, las cinco migraciones base —`001` a `005`—) tiene capítulo con código copiable: caps. 7.3, 8.1, 9.2, 10, 11.1, 15.2 y 20.9. El cruce del cap. 22.3 los cubre.






