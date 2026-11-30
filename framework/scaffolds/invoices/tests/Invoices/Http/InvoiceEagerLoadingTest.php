<?php

declare(strict_types=1);

namespace Tests\Invoices\Http;

use App\Models\Invoice;
use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * El listado carga las líneas de la página en una sola consulta (S6).
 *
 * La lección del demo es el eager loading: el total de cada fila se calcula sobre
 * una relación ya cargada. El test pide la misma página con dos facturas y con
 * ocho y cuenta las consultas que tocan `invoice_lines`: si el `with('lines')`
 * desapareciera, cada fila sumaría con una consulta propia y el número crecería
 * con la cantidad de facturas.
 *
 * Se cuentan consultas reales y no se lee el código: la promesa del demo es de
 * comportamiento, no de forma.
 */
final class InvoiceEagerLoadingTest extends InvoicesTestCase
{
    public function test_el_listado_no_consulta_las_lineas_una_vez_por_factura(): void
    {
        $conDos = $this->lineQueriesFor(2);
        $conOcho = $this->lineQueriesFor(8);

        self::assertSame(
            $conDos,
            $conOcho,
            'Con ocho facturas las líneas se consultan las mismas veces que con dos: si crece, es N+1.'
        );
        self::assertLessThanOrEqual(
            2,
            $conOcho,
            'Una página no necesita más de un par de consultas a invoice_lines (una para las líneas).'
        );
    }

    /**
     * Deja `$invoices` facturas con dos líneas cada una y devuelve cuántas
     * consultas tocaron `invoice_lines` al renderizar el listado.
     *
     * Limpia las dos tablas para que el conteo no dependa de filas de otros
     * métodos: la base es compartida por toda la suite.
     */
    private function lineQueriesFor(int $invoices): int
    {
        Capsule::table('invoice_lines')->delete();
        Capsule::table('invoices')->delete();

        for ($i = 1; $i <= $invoices; $i++) {
            $invoice = Invoice::create([
                'number' => 'F-' . $i,
                'client' => 'Cliente ' . $i,
            ]);

            $invoice->lines()->create([
                'concept'          => 'Servicio',
                'qty'              => 1,
                'unit_price_cents' => 1_000,
            ]);
        }

        $connection = Capsule::connection();
        $connection->enableQueryLog();
        $connection->flushQueryLog();

        self::page('/invoices');

        $queries = $connection->getQueryLog();
        $connection->disableQueryLog();

        $count = 0;
        foreach ($queries as $query) {
            if (preg_match('/\binvoice_lines\b/i', (string) $query['query']) === 1) {
                $count++;
            }
        }

        return $count;
    }
}
