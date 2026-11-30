<?php

declare(strict_types=1);

/**
 * Ficha del módulo Facturas: un ítem del sidebar cuando el demo está instalado y,
 * siempre, una tarjeta en la portada.
 *
 * `label`, `summary` y `why` son CLAVES del catálogo del demo
 * (`lang/<locale>/invoices.php`): se traducen al render, nunca acá. `key` es lo
 * que el controlador fija como `active`; si no coincide, el sidebar nunca marca
 * la sección. `href` pasa por `url()` en el layout, así que el base path se
 * aplica solo.
 *
 * `position` 40 deja Facturas después de Tareas (10), Contactos (20) y Notas
 * (30), y el orden final lo decide el `usort` del contenedor.
 */
return [
    'label'    => 'nav.invoices',
    'href'     => '/invoices',
    'icon'     => 'package',
    'key'      => 'invoices',
    'summary'  => 'invoices.summary',
    'why'      => 'invoices.why',
    'position' => 40,
];
