<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use Framework\Http\Controller;
use Framework\Http\Flash;
use Framework\Http\ListQuery;
use Framework\Http\Pagination;
use Framework\Http\Url;
use Framework\I18n\Trans;
use Framework\Validation\Validator;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpNotFoundException;

/**
 * Controlador de Facturas: el padre, sus líneas y las utilidades que comparten.
 *
 * Lo llama Slim desde `routes/invoices.php`, ya con sesión, CSRF y login
 * resueltos. Usa `Invoice`/`InvoiceLine`, `ListQuery`, `Validator` y `Pagination`,
 * y responde por el `Controller` base.
 *
 * Lo que agrega frente a los demos de una sola tabla es el padre como autoridad:
 * toda ruta anidada busca primero la factura, y una línea que existe pero cuelga
 * de otra factura responde 404. Nunca 403 —no se confirma que la fila exista— y
 * nunca un borrado por `lineId` suelto.
 *
 * Para tu entidad hija: copia el archivo y cambia el modelo y el nombre de la
 * relación; el recorrido es el mismo.
 */
final class InvoiceController extends Controller
{
    /**
     * Rango aceptado de cantidad.
     *
     * `Validator` sólo tiene `required|string|email|numeric|max|min`, y `max`/`min`
     * son longitud de texto, no rango numérico: por eso el entero se acota acá y
     * el mensaje sale del catálogo del demo.
     */
    private const MIN_QTY = 1;
    private const MAX_QTY = 999;

    /** Tope de un precio unitario: 999.999,99 unidades en centavos. */
    private const MAX_CENTS = 99_999_999;

    /**
     * Tope del total de una factura: 999.999,99 unidades en centavos.
     *
     * En PHP de 32 bits `PHP_INT_MAX` es 2.147.483.647, así que una suma mayor no
     * cabe en un entero y se convierte en float. El techo deja margen y, sobre
     * todo, deja comprobar el producto **sin multiplicar**: `999 × 99.999.999` ya
     * sale del entero de la plataforma, y `lineTotalCents()` declara `: int`. Lo
     * que decide el límite es la suma, no cada factor por separado.
     */
    private const MAX_TOTAL_CENTS = 99_999_999;

    /* Utilidades primero: no son acciones de ruta y las consumen las de abajo. */

    /**
     * Datos del listado: la página pedida de facturas con sus líneas, la metadata
     * del paginador y la miga de pan.
     *
     * `ListQuery` resuelve búsqueda y orden desde el query string: `q` recorre
     * `number` y `client`, y `sort` sólo acepta columnas reales. El total no entra
     * en el orden porque no es una columna: se calcula con las líneas.
     *
     * `with('lines')` carga las líneas de la página en una sola consulta. Sin el
     * eager loading, el total de cada fila dispararía una consulta propia (N+1).
     * El `orderBy('id', 'desc')` desempata dos facturas creadas en el mismo
     * segundo y la columna sale del código, nunca del request.
     *
     * @return array<string, mixed>
     */
    private function pageData(Request $request): array
    {
        $listQuery = ListQuery::fromRequest($request, [
            'search'  => ['number', 'client'],
            'sort'    => ['number', 'client', 'created_at'],
            'default' => ['created_at', 'desc'],
        ]);

        $query = $listQuery->apply(Invoice::query());
        // Eager loading de la relación: es lo que evita el N+1 al sumar.
        $query->with('lines');
        // Se llama como sentencia para no encadenar y conservar el tipo que
        // PHPStan necesita.
        $query->orderBy('id', 'desc');

        $pagination = Pagination::fromRequest(
            $query,
            $request,
            $listQuery->url(Url::path('/invoices'))
        );

        return [
            'invoices'    => $pagination['items'],
            'pagination'  => $pagination,
            'list_query'  => $listQuery,
            'breadcrumbs' => $this->breadcrumbs(Trans::t('nav.invoices'), 'package'),
        ];
    }

    /**
     * Render único del listado: lo usan el `index` y el rechazo de `store`.
     *
     * Con `HX-Request` devuelve sólo el panel, porque la página entera anidaría
     * un segundo shell. El `HX-Push-Url` sale sólo en 2xx: un 422 no es una
     * página que el usuario haya navegado.
     *
     * @param array<string, mixed> $extra  datos del llamador: errores, lo tipeado, el modal a abrir
     * @param int                  $status estado HTTP de la respuesta; 422 en un rechazo
     */
    private function renderList(Request $request, Response $response, array $extra = [], int $status = 200): Response
    {
        $data = $this->pageData($request);

        $template = $request->hasHeader('HX-Request') ? 'pages/invoices/_panel.twig' : 'pages/invoices/index.twig';

        $rendered = $this->render($request, $response, $template, $data + $extra + [
            'active' => 'invoices',
        ])->withStatus($status);

        if ($status >= 400) {
            return $rendered;
        }

        return $rendered->withHeader('HX-Push-Url', Pagination::pageUrl(
            $data['pagination']['base_url'],
            $data['pagination']['current_page'],
            $data['pagination']['per_page']
        ));
    }

    /**
     * Render del detalle: la página completa o sólo la región de líneas.
     *
     * Con `HX-Request` devuelve `_lines.twig`, que es lo que las acciones de línea
     * reemplazan. La miga se arma con la factura en la tercera posición, así el
     * header muestra Inicio › Facturas › número y el enlace de vuelta no depende
     * de un botón.
     *
     * @param array<string, mixed> $extra  errores y valores tipeados de la línea
     * @param int                  $status 422 en un rechazo de línea
     */
    private function renderShow(Request $request, Response $response, Invoice $invoice, array $extra = [], int $status = 200): Response
    {
        $template = $request->hasHeader('HX-Request') ? 'pages/invoices/_lines.twig' : 'pages/invoices/show.twig';

        return $this->render($request, $response, $template, $extra + [
            'invoice'     => $invoice,
            'errors'      => [],
            'form_values' => [],
            'active'      => 'invoices',
            'breadcrumbs' => $this->breadcrumbsFor(
                Trans::t('nav.invoices'),
                Url::path('/invoices'),
                $invoice->number
            ),
        ])->withStatus($status);
    }

    /**
     * Busca la factura del `{id}` con sus líneas cargadas, o lanza 404.
     *
     * Es el primer paso de toda ruta anidada: sin la factura no hay línea que
     * mirar, y el `lineId` por sí solo no autoriza nada.
     */
    private function findInvoice(Request $request, array $args): Invoice
    {
        $invoice = Invoice::find((int) ($args['id'] ?? 0));

        if ($invoice === null) {
            throw new HttpNotFoundException($request);
        }

        // Carga explícita: `totalCents()` y la tabla de líneas la necesitan, y
        // cargarla acá deja una sola consulta por render.
        $invoice->load('lines');

        return $invoice;
    }

    /**
     * Convierte la cantidad tipeada al entero que se guarda, o null si no sirve.
     *
     * `ctype_digit` rechaza `-1`, `2.5` y `" 2"`: un entero escrito a mano no tiene
     * por qué pasar por `(int)`, que aceptaría la basura silenciosamente. El rango
     * es del demo (1..999), no una regla de negocio del framework.
     */
    private function parseQty(string $value): ?int
    {
        if (!ctype_digit($value)) {
            return null;
        }

        $qty = (int) $value;

        return $qty >= self::MIN_QTY && $qty <= self::MAX_QTY ? $qty : null;
    }

    /**
     * Convierte el precio tipeado (unidades con `.` decimal) a centavos enteros.
     *
     * El formulario manda el valor crudo y el backend lo guarda en centavos: el
     * `round` existe porque `0.29 * 100` puede caer en 28.999… y truncar perdería
     * un centavo. Un valor negativo o fuera del tope devuelve null y el llamador
     * lo convierte en error de campo.
     */
    private function parseCents(string $value): ?int
    {
        if (!is_numeric($value)) {
            return null;
        }

        $units = (float) $value;

        if ($units < 0) {
            return null;
        }

        $cents = (int) round($units * 100);

        return $cents <= self::MAX_CENTS ? $cents : null;
    }

    /**
     * ¿La línea nueva haría que el total de la factura pase del techo?
     *
     * La comprobación no multiplica a ciegas: en PHP de 32 bits `999 × 99_999_999`
     * ya no cabe en un int y el producto se volvería float, que es justo el
     * defecto que este chequeo evita. Primero se pregunta cuántas unidades de
     * precio entran en el techo (división entera) y sólo después se multiplica,
     * cuando el resultado ya está garantizado dentro del rango.
     *
     * El total previo también está garantizado por el mismo invariante: toda línea
     * pasó por acá antes de escribirse, y el seeder respeta el tope.
     */
    private function exceedsInvoiceTotal(Invoice $invoice, int $qty, int $cents): bool
    {
        // Una línea de precio 0 sólo puede pasarse si el total ya está en el techo.
        if ($cents > 0 && $qty > intdiv(self::MAX_TOTAL_CENTS, $cents)) {
            return true;
        }

        $lineCents = $qty * $cents;

        return $lineCents > self::MAX_TOTAL_CENTS - $invoice->totalCents();
    }

    /* Acciones de ruta: las invoca Slim, una por cada ruta de `routes/invoices.php`. */

    /** `GET /invoices`: el listado. Delega en `renderList()`. */
    public function index(Request $request, Response $response): Response
    {
        return $this->renderList($request, $response);
    }

    /**
     * `POST /invoices`: el alta.
     *
     * Valida forma con `Validator` y después consulta si el número ya existe. Las
     * dos cosas producen el mismo 422: si el número choca, el error va en su campo
     * y no se escribe nada. El índice único de la migración sigue siendo la
     * garantía frente a dos altas simultáneas.
     */
    public function store(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $data['number'] = trim((string) ($data['number'] ?? ''));
        $data['client'] = trim((string) ($data['client'] ?? ''));

        $validator = Validator::make($data, [
            'number' => 'required|max:20',
            'client' => 'required|max:120',
        ]);

        $errors = $validator->errors();

        // Sólo consulta si la forma ya es válida: un campo vacío no merece además
        // un aviso de duplicado.
        if ($errors === [] && Invoice::query()->where('number', $data['number'])->exists()) {
            $errors['number'] = Trans::t('invoices.error_number_taken');
        }

        if ($errors !== []) {
            return $this->renderList($request, $response, [
                'errors'            => $errors,
                'form_values'       => $data,
                'open_create_modal' => true,
            ], 422);
        }

        Invoice::create([
            'number' => (string) $data['number'],
            'client' => (string) $data['client'],
        ]);

        Flash::set('success', Trans::t('invoices.created'));

        return $this->redirect($response, '/invoices');
    }

    /** `GET /invoices/{id}`: el detalle con sus líneas. */
    public function show(Request $request, Response $response, array $args): Response
    {
        return $this->renderShow($request, $response, $this->findInvoice($request, $args));
    }

    /**
     * `POST /invoices/{id}/lines`: agrega una línea a la factura del `{id}`.
     *
     * Valida forma y después acota cantidad y precio con los parsers, porque el
     * `Validator` no tiene reglas de rango numérico. Un rechazo devuelve 422 con
     * los errores por campo y lo tipeado, y no escribe nada: el formulario es el
     * mismo que se repinta en la región de líneas.
     *
     * Con htmx responde la región y el aviso viaja como evento de `render()`. Sin
     * htmx redirige al detalle: POST/Redirect/GET, para que refrescar no reenvíe el
     * formulario.
     */
    public function storeLine(Request $request, Response $response, array $args): Response
    {
        $invoice = $this->findInvoice($request, $args);

        $data = (array) $request->getParsedBody();
        $data['concept']    = trim((string) ($data['concept'] ?? ''));
        $data['qty']        = trim((string) ($data['qty'] ?? ''));
        $data['unit_price'] = trim((string) ($data['unit_price'] ?? ''));

        $validator = Validator::make($data, [
            'concept'    => 'required|max:160',
            'qty'        => 'required|numeric',
            'unit_price' => 'required|numeric',
        ]);

        $errors = $validator->errors();

        $qty = $this->parseQty($data['qty']);
        $cents = $this->parseCents($data['unit_price']);

        // El rango sólo se evalúa si la forma pasó: si `qty` es "abc", el mensaje
        // útil es el de `numeric`, no el del rango.
        if (!isset($errors['qty']) && $qty === null) {
            $errors['qty'] = Trans::t('invoices.error_qty');
        }

        if (!isset($errors['unit_price']) && $cents === null) {
            $errors['unit_price'] = Trans::t('invoices.error_price');
        }

        // Techo del total. Sin este chequeo, una línea que pasa todas las reglas de
        // arriba (999 × 25.000,00 = 2.497.500.000 centavos) desborda el entero de
        // 32 bits, `qty * unit_price_cents` se vuelve float y el `: int` de
        // `lineTotalCents()` lanza TypeError: el detalle y el listado devolverían
        // 500 para siempre con datos que el backend aceptó.
        if (!isset($errors['qty']) && !isset($errors['unit_price']) && $qty !== null && $cents !== null) {
            if ($this->exceedsInvoiceTotal($invoice, $qty, $cents)) {
                $errors['unit_price'] = Trans::t('invoices.error_total');
            }
        }

        if ($errors !== [] || $qty === null || $cents === null) {
            return $this->renderShow($request, $response, $invoice, [
                'errors'      => $errors,
                'form_values' => $data,
            ], 422);
        }

        // `create` por la relación: Eloquent pone el `invoice_id` solo, así que el
        // formulario nunca puede escribir una línea en otra factura.
        $invoice->lines()->create([
            'concept'          => (string) $data['concept'],
            'qty'              => $qty,
            'unit_price_cents' => $cents,
        ]);

        Flash::set('success', Trans::t('invoices.line_created'));

        if (!$request->hasHeader('HX-Request')) {
            return $this->redirect($response, '/invoices/' . $invoice->id);
        }

        // Relectura: la instancia anterior tiene `lines` cargada y no ve la nueva.
        return $this->renderShow($request, $response, $this->findInvoice($request, $args));
    }

    /**
     * `POST /invoices/{id}/lines/{lineId}/delete`: borra una línea de esa factura.
     *
     * La línea se busca **dentro** de la factura del `{id}`: una que cuelga de otra
     * responde 404 y no se toca. Ese `where` es la autorización de fila que da el
     * padre.
     */
    public function destroyLine(Request $request, Response $response, array $args): Response
    {
        $invoice = $this->findInvoice($request, $args);

        $line = InvoiceLine::query()
            ->where('invoice_id', $invoice->id)
            ->where('id', (int) ($args['lineId'] ?? 0))
            ->first();

        if ($line === null) {
            throw new HttpNotFoundException($request);
        }

        $line->delete();

        Flash::set('success', Trans::t('invoices.line_deleted'));

        if (!$request->hasHeader('HX-Request')) {
            return $this->redirect($response, '/invoices/' . $invoice->id);
        }

        return $this->renderShow($request, $response, $this->findInvoice($request, $args));
    }

    /**
     * `POST /invoices/{id}/delete`: borra la factura y sus líneas.
     *
     * No borra las líneas a mano: el `ON DELETE CASCADE` de la migración se encarga
     * y la conexión corre con las FK encendidas. Ese es el punto del demo: la
     * integridad la declara el esquema, no el controlador.
     */
    public function destroy(Request $request, Response $response, array $args): Response
    {
        $invoice = $this->findInvoice($request, $args);

        $invoice->delete();

        Flash::set('success', Trans::t('invoices.deleted'));

        return $this->redirect($response, '/invoices');
    }
}
