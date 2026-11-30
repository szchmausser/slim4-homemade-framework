<?php

declare(strict_types=1);

namespace Tests\Invoices\Http;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Líneas de una factura: el alta (S8), el techo del total (S15) y el pie de la
 * tabla.
 *
 * La línea válida se guarda con el precio en centavos enteros, y cada rechazo
 * —cantidad fuera de rango, precio negativo o fuera de rango, total que pasa el
 * techo— da 422 con el mensaje de SU campo, sin escribir ninguna línea. El pie de
 * la tabla se compara contra la suma de los totales renderizados de cada fila, no
 * contra el modelo.
 *
 * El rango vive en el controlador y no en `Validator` (sus `min`/`max` son
 * longitud de texto), así que el mensaje de rango sale del catálogo del demo y
 * el de formato, del catálogo base. Acá se comprueban los dos por el id del nodo
 * de error, que es lo que ata el mensaje al input.
 *
 * Para tu entidad hija, copia el archivo y cambia la ruta, los campos y el
 * valor esperado en centavos.
 */
final class InvoiceLineTest extends InvoicesTestCase
{
    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->invoice = self::createInvoice('F-300', 'Cliente con líneas');
    }

    public function test_crea_una_linea_con_el_precio_en_centavos(): void
    {
        $token = self::token('/invoices');

        $response = self::app()->handle(self::request('POST', '/invoices/' . $this->invoice->id . '/lines', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'concept'    => 'Diseño de marca',
            'qty'        => '2',
            'unit_price' => '12.50',
        ]));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/invoices/' . $this->invoice->id, $response->getHeaderLine('Location'));

        $line = InvoiceLine::query()->firstOrFail();

        self::assertSame($this->invoice->id, $line->invoice_id, 'El dueño de la línea lo pone la relación, no el formulario.');
        self::assertSame('Diseño de marca', $line->concept);
        self::assertSame(2, $line->qty);
        self::assertSame(1250, $line->unit_price_cents, '«12.50» se guarda como 1250 centavos enteros, nunca como float.');

        $detail = self::page('/invoices/' . $this->invoice->id);

        self::assertStringContainsString('Diseño de marca', $detail);
        self::assertStringContainsString('25,00', $detail, 'El total de la línea (2 × 12,50) sale con dos decimales.');
    }

    /**
     * @param string $qty     cantidad tipeada que el rango 1..999 tiene que rechazar
     * @param string $mensaje mensaje que el catálogo da para ese rechazo
     */
    #[DataProvider('cantidadesFueraDeRango')]
    public function test_una_cantidad_invalida_da_422_con_su_mensaje_y_no_crea(string $qty, string $mensaje): void
    {
        $token = self::token('/invoices');

        $response = self::app()->handle(self::request('POST', '/invoices/' . $this->invoice->id . '/lines', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'concept'    => 'Concepto válido',
            'qty'        => $qty,
            'unit_price' => '10.00',
        ]));
        $html = (string) $response->getBody();

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(0, InvoiceLine::query()->count(), 'Ninguna línea se escribe si algo falla.');
        self::assertSame($mensaje, self::errorDeCampo($html, 'qty'), 'El mensaje va atado al campo que falló.');
        self::assertDoesNotMatchRegularExpression('/id="unit_price-error"/', $html, 'El precio era válido: no lleva error.');
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function cantidadesFueraDeRango(): array
    {
        return [
            // `notEmpty()` de respect/validation cuenta `"0"` como vacío, así que
            // el primer mensaje que ve el usuario es el de `required` y no el del
            // rango: el campo sigue rechazado y la fila no se escribe.
            'cero'    => ['0', 'Este campo es obligatorio.'],
            'de más'  => ['1000', 'La cantidad tiene que ser un número entero entre 1 y 999.'],
            'decimal' => ['2.5', 'La cantidad tiene que ser un número entero entre 1 y 999.'],
        ];
    }

    public function test_un_precio_negativo_da_422_con_su_mensaje_y_no_crea(): void
    {
        $token = self::token('/invoices');

        $response = self::app()->handle(self::request('POST', '/invoices/' . $this->invoice->id . '/lines', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'concept'    => 'Concepto válido',
            'qty'        => '1',
            'unit_price' => '-1',
        ]));
        $html = (string) $response->getBody();

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(0, InvoiceLine::query()->count());
        self::assertSame(
            'El precio tiene que ser un número entre 0 y 999.999,99.',
            self::errorDeCampo($html, 'unit_price'),
            'El precio negativo lleva su propio mensaje de campo.'
        );
        self::assertDoesNotMatchRegularExpression('/id="qty-error"/', $html, 'La cantidad era válida: el único error es el precio.');
    }

    public function test_el_rechazo_conserva_lo_tipeado(): void
    {
        $token = self::token('/invoices');

        $response = self::app()->handle(self::request('POST', '/invoices/' . $this->invoice->id . '/lines', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'concept'    => 'Concepto tipeado a mano',
            'qty'        => '1000',
            'unit_price' => '9.99',
        ]));
        $html = (string) $response->getBody();

        self::assertSame(422, $response->getStatusCode());
        // El formulario es el mismo que se repinta: sin `form_values` el usuario
        // tendría que volver a escribir todo por un campo mal tipeado.
        self::assertStringContainsString('value="Concepto tipeado a mano"', $html);
        self::assertStringContainsString('value="1000"', $html);
        self::assertStringContainsString('value="9.99"', $html);
        self::assertSame('La cantidad tiene que ser un número entero entre 1 y 999.', self::errorDeCampo($html, 'qty'));
    }

    public function test_una_linea_que_pasaria_el_techo_del_total_no_se_guarda(): void
    {
        $token = self::token('/invoices');

        // 999 × 25.000,00 = 2.497.500.000 centavos: entra en las reglas de campo
        // (cantidad 1..999, precio >= 0) y en PHP de 32 bits ya no cabe en un int.
        $response = self::app()->handle(self::request('POST', '/invoices/' . $this->invoice->id . '/lines', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'concept'    => 'Línea que desborda el entero',
            'qty'        => '999',
            'unit_price' => '25000.00',
        ]));
        $html = (string) $response->getBody();

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(0, InvoiceLine::query()->count(), 'La línea que pasaría el techo del total no se escribe.');
        self::assertSame(
            'El total de la factura no puede pasar de 999.999,99: esta línea lo dejaría por encima.',
            self::errorDeCampo($html, 'unit_price'),
            'El rechazo por techo lleva su propio mensaje, no el del precio negativo.'
        );
    }

    public function test_el_techo_cuenta_las_lineas_que_ya_estan(): void
    {
        // 999 × 1.000,00 = 999.000,00 centavos de total: entra justo debajo del
        // techo, así que el alta tiene que aceptarla.
        $token = self::token('/invoices');

        $aceptada = self::app()->handle(self::request('POST', '/invoices/' . $this->invoice->id . '/lines', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'concept'    => 'Casi el techo',
            'qty'        => '999',
            'unit_price' => '1000.00',
        ]));

        self::assertSame(303, $aceptada->getStatusCode(), 'La línea que cabe en el techo se guarda.');
        self::assertSame(1, InvoiceLine::query()->count());

        // 100.000 centavos más pasarían el techo por un centavo.
        $rechazada = self::app()->handle(self::request('POST', '/invoices/' . $this->invoice->id . '/lines', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'concept'    => 'La que pasa',
            'qty'        => '1',
            'unit_price' => '1000.00',
        ]));
        $html = (string) $rechazada->getBody();

        self::assertSame(422, $rechazada->getStatusCode());
        self::assertSame(1, InvoiceLine::query()->count(), 'La línea previa sigue ahí y la nueva no se escribe.');
        self::assertSame(
            'El total de la factura no puede pasar de 999.999,99: esta línea lo dejaría por encima.',
            self::errorDeCampo($html, 'unit_price')
        );

        // El detalle sigue renderizando: el total guardado suma dentro del entero.
        self::assertStringContainsString('999.000,00', self::page('/invoices/' . $this->invoice->id));
    }

    /**
     * El total de la factura cierra la columna que lo produce.
     *
     * Se compara el valor del pie contra la suma de los totales **renderizados**
     * de cada fila, no contra `Invoice::totalCents()`: así el test falla si el pie
     * se desincroniza de la tabla, que es el defecto que se puede cometer acá. La
     * suma incluye la cantidad de cada línea (2 × 7.500), por eso el total no
     * coincide con sumar la columna de precios unitarios.
     */
    public function test_el_pie_de_la_tabla_suma_los_totales_de_linea(): void
    {
        $token = self::token('/invoices');

        // Tres líneas con un total distinto cada una: 175.000,00 + 30.000,00 +
        // 15.000,00 (2 × 7.500,00).
        $lineas = [
            ['Suscripciones', '1', '175000.00'],
            ['Informe de ventas', '1', '30000.00'],
            ['Ajuste de importes', '2', '7500.00'],
        ];

        foreach ($lineas as [$concept, $qty, $price]) {
            $alta = self::app()->handle(self::request('POST', '/invoices/' . $this->invoice->id . '/lines', [
                'csrf_name'  => $token['csrf_name'],
                'csrf_value' => $token['csrf_value'],
                'concept'    => $concept,
                'qty'        => $qty,
                'unit_price' => $price,
            ]));
            self::assertSame(303, $alta->getStatusCode(), 'La línea «' . $concept . '» tiene que guardarse.');
        }

        $html = self::page('/invoices/' . $this->invoice->id);

        self::assertSame(
            3,
            preg_match_all('#id="invoice-line-total-\d+"[^>]*>([^<]+)<#', $html, $filas),
            'La tabla tiene que mostrar el total de cada una de las tres líneas.'
        );

        $suma = 0;
        foreach ($filas[1] as $totalDeLinea) {
            $suma += self::centavos($totalDeLinea);
        }

        self::assertSame(22_000_000, $suma, 'La suma de los totales de línea es 220.000,00.');
        self::assertSame(
            $suma,
            self::centavos(self::celda($html, 'invoice-lines-total')),
            'El pie de la tabla tiene que ser la suma de los totales de línea, no de los precios unitarios.'
        );
    }

    public function test_una_factura_sin_lineas_muestra_el_pie_en_cero(): void
    {
        $html = self::page('/invoices/' . $this->invoice->id);

        self::assertStringContainsString('Esta factura no tiene líneas.', $html);
        self::assertSame(
            0,
            self::centavos(self::celda($html, 'invoice-lines-total')),
            'Sin líneas, el pie sigue existiendo y dice 0,00.'
        );
    }

    /**
     * Convierte un importe formateado por el locale activo a centavos enteros.
     *
     * En `es` el grupo es `.` y el decimal `,`: se quita el punto y se cambia la
     * coma antes de multiplicar, o `1.234,56` se leería como 1,23.
     */
    private static function centavos(string $formateado): int
    {
        return (int) round((float) str_replace(['.', ','], ['', '.'], trim($formateado)) * 100);
    }

    /** Valor del nodo con ese id, para leer una celda concreta del HTML. */
    private static function celda(string $html, string $id): string
    {
        self::assertSame(
            1,
            preg_match('#id="' . $id . '"[^>]*>([^<]+)<#', $html, $match),
            'No se encontró la celda ' . $id . '.'
        );

        return $match[1];
    }

    /**
     * Texto del nodo de error de un campo: `field.twig` imprime el mensaje en un
     * `<p>` con `id="<campo>-error"` desde `aria-describedby`. Leerlo de ahí es
     * lo que prueba que el mensaje está atado a ESE campo y no suelto en la página.
     */
    private static function errorDeCampo(string $html, string $campo): string
    {
        self::assertSame(
            1,
            preg_match('#id="' . $campo . '-error"[^>]*>([^<]*)</p>#', $html, $match),
            'No se encontró el nodo de error del campo ' . $campo . '.'
        );

        return $match[1];
    }
}
