<?php

declare(strict_types=1);

namespace Tests\Invoices\Http;

use App\Models\Invoice;
use App\Models\InvoiceLine;

/**
 * El padre como autoridad de sus hijas (S9) y el borrado en cascada (S10).
 *
 * Un `{id}` de factura inexistente corta la ruta anidada antes de mirar la
 * línea, y una línea que existe pero cuelga de otra factura también es 404: no
 * se confirma que exista (nunca 403) y no se toca. La baja de la factura deja
 * cero líneas por el `CASCADE` de la migración, y eso se comprueba contando
 * filas con una consulta, no leyendo el pragma.
 *
 * Para tu entidad padre/hijo, copia el archivo y cambia la ruta y el modelo de
 * la hija.
 */
final class InvoiceNestingTest extends InvoicesTestCase
{
    public function test_el_detalle_de_una_factura_inexistente_responde_404(): void
    {
        $response = self::app()->handle(self::request('GET', '/invoices/999999'));
        $html = (string) $response->getBody();

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('No encontramos esa página.', $html);
        self::assertStringNotContainsString('invoice-lines', $html, 'Un fragmento del detalle dentro de un 404 es el bug opuesto.');
    }

    public function test_agregar_una_linea_a_una_factura_inexistente_responde_404(): void
    {
        $token = self::token('/invoices');

        $response = self::app()->handle(self::request('POST', '/invoices/999999/lines', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'concept'    => 'Huérfana',
            'qty'        => '1',
            'unit_price' => '10.00',
        ]));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame(0, InvoiceLine::query()->count(), 'Sin factura no hay línea que escribir.');
    }

    public function test_borrar_una_linea_de_otra_factura_responde_404_y_no_la_borra(): void
    {
        $propia = self::createInvoice('F-400', 'Propia');
        $ajena = self::createInvoice('F-401', 'Ajena');
        $lineaAjena = $ajena->lines()->create([
            'concept'          => 'De la otra factura',
            'qty'              => 1,
            'unit_price_cents' => 500,
        ]);

        $token = self::token('/invoices');

        $response = self::app()->handle(self::request(
            'POST',
            '/invoices/' . $propia->id . '/lines/' . $lineaAjena->id . '/delete',
            [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
            ]
        ));

        self::assertSame(404, $response->getStatusCode(), 'El id del padre es la autoridad, no el lineId.');
        self::assertNotNull(InvoiceLine::query()->find($lineaAjena->id), 'La línea ajena no se borra.');
        self::assertSame(1, InvoiceLine::query()->where('invoice_id', $ajena->id)->count());
    }

    public function test_borrar_la_factura_borra_sus_lineas_en_cascada(): void
    {
        $borrada = self::createInvoice('F-500', 'Se borra');
        $borrada->lines()->create(['concept' => 'Primera', 'qty' => 1, 'unit_price_cents' => 100]);
        $borrada->lines()->create(['concept' => 'Segunda', 'qty' => 3, 'unit_price_cents' => 200]);

        $sobrevive = self::createInvoice('F-501', 'Sigue');
        $sobrevive->lines()->create(['concept' => 'De la otra', 'qty' => 1, 'unit_price_cents' => 700]);

        self::assertSame(
            2,
            InvoiceLine::query()->where('invoice_id', $borrada->id)->count(),
            'La factura a borrar tiene sus dos líneas antes de la baja.'
        );

        $token = self::token('/invoices');

        $response = self::app()->handle(self::request(
            'POST',
            '/invoices/' . $borrada->id . '/delete',
            [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
            ]
        ));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/invoices', $response->getHeaderLine('Location'));
        self::assertNull(Invoice::query()->find($borrada->id));
        self::assertSame(
            0,
            InvoiceLine::query()->where('invoice_id', $borrada->id)->count(),
            'El CASCADE de la migración borra las líneas: no quedan huérfanas.'
        );
        self::assertSame(
            1,
            InvoiceLine::query()->where('invoice_id', $sobrevive->id)->count(),
            'Las líneas de otra factura no se tocan.'
        );
    }
}
