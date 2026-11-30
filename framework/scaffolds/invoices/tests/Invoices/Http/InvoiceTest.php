<?php

declare(strict_types=1);

namespace Tests\Invoices\Http;

use App\Models\Invoice;
use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * Alta de facturas (S7): la válida crea y redirige, la incompleta y la repetida
 * responden 422 con el error en su campo y no escriben nada.
 *
 * El 422 no es una página nueva: es el listado otra vez con el modal de alta
 * abierto, los mensajes por campo y lo tipeado. Se comprueba el código, el `id`
 * del nodo de error de cada campo y el `count()` antes y después.
 *
 * Para tu entidad, copia el archivo y cambia la ruta y los campos.
 */
final class InvoiceTest extends InvoicesTestCase
{
    public function test_crea_una_factura_y_redirige_al_listado(): void
    {
        $token = self::token('/invoices');

        $response = self::app()->handle(self::request('POST', '/invoices', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'number'     => 'F-100',
            'client'     => 'Cliente nuevo',
        ]));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/invoices', $response->getHeaderLine('Location'));
        self::assertSame(1, Invoice::query()->count());

        $invoice = Invoice::query()->firstOrFail();

        self::assertSame('F-100', $invoice->number);
        self::assertSame('Cliente nuevo', $invoice->client);

        $html = self::page('/invoices');

        self::assertStringContainsString('F-100', $html, 'la factura nueva aparece en el listado');
        self::assertStringContainsString('Cliente nuevo', $html);
    }

    public function test_el_alta_con_campos_vacios_da_422_por_campo_y_no_crea(): void
    {
        $token = self::token('/invoices');

        $response = self::app()->handle(self::request('POST', '/invoices', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'number'     => '',
            'client'     => '',
        ]));
        $html = (string) $response->getBody();

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(0, Invoice::query()->count(), 'Un rechazo no escribe ninguna fila.');
        // Un nodo de error por campo: el mensaje del `Validator` se ata al input
        // por `aria-describedby`, así que el id dice qué campo falló.
        self::assertStringContainsString('id="number-error"', $html);
        self::assertStringContainsString('id="client-error"', $html);
        self::assertStringContainsString('Este campo es obligatorio.', $html);
        self::assertMatchesRegularExpression('/invoice-create-modal[^>]*open/', $html, 'El 422 reabre el modal de alta.');
    }

    public function test_un_numero_repetido_da_422_en_number_y_no_crea(): void
    {
        self::createInvoice('F-200', 'Cliente original');
        $token = self::token('/invoices');

        $response = self::app()->handle(self::request('POST', '/invoices', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'number'     => 'F-200',
            'client'     => 'Otro cliente',
        ]));
        $html = (string) $response->getBody();

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(1, Invoice::query()->count(), 'El número repetido no crea una segunda fila.');
        self::assertStringContainsString('Ese número de factura ya existe.', $html);
        self::assertStringContainsString('id="number-error"', $html, 'El error va en el campo número.');
        self::assertDoesNotMatchRegularExpression('/id="client-error"/', $html, 'El cliente era válido: no lleva error.');
        self::assertStringContainsString('value="F-200"', $html, 'El rechazo repinta el número tipeado.');
        self::assertStringContainsString('value="Otro cliente"', $html);
        self::assertSame('Cliente original', Invoice::query()->firstOrFail()->client, 'La fila original no se toca.');
    }
    public function test_el_conteo_de_lineas_se_formatea_con_el_locale(): void
    {
        $invoice = self::createInvoice('F-500', 'Cliente con muchas líneas');

        // Alta en bloque por tandas: mil filas en una sola sentencia superarían el
        // límite de variables de SQLite en builds viejas.
        for ($tanda = 0; $tanda < 10; $tanda++) {
            $rows = [];
            for ($i = 0; $i < 100; $i++) {
                $rows[] = [
                    'invoice_id'       => $invoice->id,
                    'concept'          => 'Ítem',
                    'qty'              => 1,
                    'unit_price_cents' => 100,
                    'created_at'       => date('Y-m-d H:i:s'),
                    'updated_at'       => date('Y-m-d H:i:s'),
                ];
            }
            Capsule::table('invoice_lines')->insert($rows);
        }

        self::assertStringContainsString(
            'Líneas: 1.000',
            self::page('/invoices'),
            'El conteo se formatea con el separador del locale; crudo diría 1000.'
        );
    }
}
