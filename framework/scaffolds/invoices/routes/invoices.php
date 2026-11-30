<?php

declare(strict_types=1);

use App\Http\Controllers\InvoiceController;
use Framework\Http\Middleware\RequireAuthMiddleware;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/**
 * Rutas del demo Facturas.
 *
 * El archivo devuelve una función que recibe la aplicación de Slim. El bootstrap
 * carga todos los `routes/*.php` por convención —`web.php` primero, el resto en
 * orden alfabético—, así que agregar una entidad es crear su archivo, no editar
 * el bootstrap.
 *
 * Las rutas hijas llevan el id del padre en la URL (`/invoices/{id}/lines`): la
 * factura es la autoridad de sus líneas, y por eso el controlador busca primero
 * la factura y después la línea dentro de ella. Con `/lines/{id}` a secas, el id
 * de la línea sería suficiente para tocar una factura ajena.
 *
 * Todas las mutaciones entran por `POST` y no por `PUT`/`DELETE`: un formulario
 * HTML sólo envía `GET` y `POST`, así el demo funciona sin JS, y el método no
 * tiene que describir la intención —la describe la URL—. El CSRF es global, así
 * que cada `POST` necesita el token de `components/form/csrf.twig`.
 */
return function (App $app) {
    // El middleware se monta sobre el grupo: protege las seis rutas de una sola
    // vez. Es autorización de entidad completa; la de fila no existe en los
    // demos (ver README).
    $app->group('/invoices', function (RouteCollectorProxy $route) {
        $route->get('', [InvoiceController::class, 'index']);                 // listado paginado
        $route->post('', [InvoiceController::class, 'store']);                // alta desde el modal
        $route->get('/{id}', [InvoiceController::class, 'show']);             // detalle con sus líneas
        $route->post('/{id}/delete', [InvoiceController::class, 'destroy']);  // baja del padre (cascada)
        $route->post('/{id}/lines', [InvoiceController::class, 'storeLine']); // alta de una línea
        $route->post('/{id}/lines/{lineId}/delete', [InvoiceController::class, 'destroyLine']); // baja de una línea
    })->add(RequireAuthMiddleware::class);
};
