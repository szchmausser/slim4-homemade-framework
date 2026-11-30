<?php

declare(strict_types=1);

namespace Tests\Invoices\Http;

use App\Models\Invoice;

/**
 * CSRF y sesión de punta a punta en el demo Facturas (S13).
 *
 * El token viaja en los formularios; un POST con token inválido no llega al
 * controlador (el guard corta antes y redirige al login) y una ruta del grupo sin
 * sesión también termina en el login. En los dos casos no se escribe ninguna
 * fila.
 *
 * La autenticación en sí no se prueba acá: sus casos viven en la suite base.
 *
 * Para tu entidad, copia el archivo y cambia la ruta.
 */
final class CsrfFlowTest extends InvoicesTestCase
{
    public function test_post_con_token_invalido_redirige_al_login_y_no_crea(): void
    {
        $response = self::app()->handle(self::request('POST', '/invoices', [
            'csrf_name'  => 'basura',
            'csrf_value' => 'basura',
            'number'     => 'F-900',
            'client'     => 'No debería guardarse',
        ]));

        // Sin el failureHandler del guard esto devolvería 400 "Failed CSRF
        // check!" en texto plano; el 303 comprueba que está conectado.
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login', $response->getHeaderLine('Location'));
        self::assertStringNotContainsString('No debería guardarse', (string) $response->getBody());
        self::assertSame(0, Invoice::query()->count(), 'Un token inválido no escribe.');
    }

    public function test_sin_sesion_el_listado_redirige_al_login(): void
    {
        unset($_SESSION['user_id']);

        $response = self::app()->handle(self::request('GET', '/invoices'));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login', $response->getHeaderLine('Location'));
    }

    public function test_sin_sesion_el_alta_redirige_al_login_y_no_crea(): void
    {
        unset($_SESSION['user_id']);

        // Token válido del formulario de login: el CSRF pasa y quien corta es
        // RequireAuth, que es justo la capa que este caso tiene que medir.
        $token = self::token('/login');

        $response = self::app()->handle(self::request('POST', '/invoices', [
            'csrf_name'  => $token['csrf_name'],
            'csrf_value' => $token['csrf_value'],
            'number'     => 'F-901',
            'client'     => 'Sin sesión',
        ]));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login', $response->getHeaderLine('Location'));
        self::assertSame(0, Invoice::query()->count());
    }
}
