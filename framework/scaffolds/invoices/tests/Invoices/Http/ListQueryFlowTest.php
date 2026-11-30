<?php

declare(strict_types=1);

namespace Tests\Invoices\Http;

/**
 * Búsqueda, orden y paginación del listado de Facturas, de punta a punta (S5).
 *
 * La búsqueda recorre `number` y `client`; el orden sólo acepta `number`,
 * `client` y `created_at`, y la paginación conserva `q`. El default es
 * `created_at desc` con desempate por id: en los tests todas las filas comparten
 * el segundo de creación, así que el orden visible es el de creación inverso.
 *
 * El caso del `sort` desconocido es el contrato del whitelist: no está
 * declarado, así que se ignora y se ordena por el default, en vez de llegar al
 * SQL o reventar.
 *
 * Para tu entidad padre, copia el archivo y cambia la ruta y las columnas.
 */
final class ListQueryFlowTest extends InvoicesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        self::createInvoice('F-001', 'Estudio Norte');
        self::createInvoice('F-002', 'Cooperativa Sur');
        self::createInvoice('F-003', 'Zeta final');
    }

    public function test_la_busqueda_recorre_numero_y_cliente(): void
    {
        $porNumero = self::page('/invoices?q=F-002');

        self::assertStringContainsString('F-002', $porNumero, 'coincide por número');
        self::assertStringNotContainsString('F-001', $porNumero);
        self::assertStringNotContainsString('F-003', $porNumero);
        self::assertStringContainsString('Mostrando 1 al 1 de 1 registros', $porNumero);

        $porCliente = self::page('/invoices?q=Norte');

        self::assertStringContainsString('F-001', $porCliente, 'coincide por cliente');
        self::assertStringNotContainsString('F-002', $porCliente);
        self::assertStringNotContainsString('F-003', $porCliente);
        self::assertStringContainsString('Mostrando 1 al 1 de 1 registros', $porCliente);
    }

    public function test_el_orden_por_las_columnas_del_whitelist_cambia_con_sort_y_dir(): void
    {
        $porNumeroAsc = self::page('/invoices?sort=number&dir=asc');

        self::assertLessThan(
            self::posicion($porNumeroAsc, 'F-003'),
            self::posicion($porNumeroAsc, 'F-001'),
            'dir=asc ordena por número de la F-001 a la F-003'
        );

        $porNumeroDesc = self::page('/invoices?sort=number&dir=desc');

        self::assertLessThan(
            self::posicion($porNumeroDesc, 'F-001'),
            self::posicion($porNumeroDesc, 'F-003'),
            'dir=desc invierte el orden'
        );

        $porCliente = self::page('/invoices?sort=client&dir=asc');

        self::assertLessThan(
            self::posicion($porCliente, 'Zeta final'),
            self::posicion($porCliente, 'Estudio Norte'),
            'client también es ordenable por la URL'
        );
        self::assertLessThan(
            self::posicion($porCliente, 'Estudio Norte'),
            self::posicion($porCliente, 'Cooperativa Sur')
        );
    }

    public function test_sort_fuera_del_whitelist_cae_al_default_sin_romper(): void
    {
        $porDefecto = self::page('/invoices');

        self::assertLessThan(
            self::posicion($porDefecto, 'F-001'),
            self::posicion($porDefecto, 'F-003'),
            'el default muestra primero la última factura creada'
        );

        $response = self::app()->handle(self::request('GET', '/invoices?sort=id&dir=asc'));
        $conId = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode(), 'Un sort fuera del whitelist no es un error: se ignora.');
        self::assertSame(
            self::posicion($porDefecto, 'F-003') < self::posicion($porDefecto, 'F-001'),
            self::posicion($conId, 'F-003') < self::posicion($conId, 'F-001'),
            'sort=id no es del whitelist: el orden tiene que seguir siendo el default'
        );
    }

    public function test_la_paginacion_conserva_la_busqueda(): void
    {
        foreach (range(1, 12) as $i) {
            self::createInvoice(sprintf('ACME-%03d', $i), 'Acme');
        }

        $html = self::page('/invoices?q=Acme');

        self::assertStringContainsString('Mostrando 1 al 10 de 12 registros', $html);
        self::assertStringContainsString(
            'href="/invoices?q=Acme&page=2&per_page=10"',
            $html,
            'el enlace de página conserva q y usa & porque la base ya trae query string'
        );
        self::assertStringContainsString(
            '<input type="hidden" name="q" value="Acme">',
            $html,
            'el selector de tamaño de página conserva la búsqueda'
        );
    }

    private static function posicion(string $html, string $texto): int
    {
        $posicion = strpos($html, $texto);

        self::assertNotFalse($posicion, 'No se encontró «' . $texto . '» en el listado.');

        return (int) $posicion;
    }
}
