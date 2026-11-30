<?php

declare(strict_types=1);

namespace Tests\Invoices\Http;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use Tests\Support\HttpTestCase;

/**
 * Base de los tests del demo Facturas: entra con sesión, deja las dos tablas
 * vacías al empezar y al terminar cada test, y expone los atajos que usan todos
 * los casos (`page()` y `createInvoice()`).
 *
 * Hereda de `HttpTestCase` la app de prueba, `request()` y `token()`. La
 * diferencia con los demos de una sola tabla es el orden de limpieza: la hija
 * primero. Aunque el `CASCADE` de la migración haría el trabajo, el borrado
 * explícito no depende del pragma para aislar un test del anterior.
 *
 * Para tu entidad padre/hijo hereda de esta misma base y borra tu tabla hija
 * antes de la padre: la base de test es compartida, así que una fila olvidada
 * cambia el `count()` siguiente.
 */
abstract class InvoicesTestCase extends HttpTestCase
{
    protected function setUp(): void
    {
        self::loginAs();
        self::resetTables();
    }

    protected function tearDown(): void
    {
        self::resetTables();
        parent::tearDown();
    }

    /** Deja `invoice_lines` e `invoices` vacías, la hija primero. */
    protected static function resetTables(): void
    {
        InvoiceLine::query()->delete();
        Invoice::query()->delete();
    }

    /** HTML de un GET a `$path`: el camino corto de casi todos los casos. */
    protected static function page(string $path): string
    {
        return (string) self::app()->handle(self::request('GET', $path))->getBody();
    }

    /** Factura de apoyo: lo único que necesita un caso para tener un padre. */
    protected static function createInvoice(string $number = 'F-100', string $client = 'Cliente de prueba'): Invoice
    {
        return Invoice::create(['number' => $number, 'client' => $client]);
    }
}
