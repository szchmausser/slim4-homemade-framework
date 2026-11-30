<?php

declare(strict_types=1);

// Catálogo del demo Facturas en español. Viaja con el scaffold y lo instala y
// lo quita el propio demo: sin `composer demo:invoices:install`, estas claves no
// existen en el proyecto. `nav.invoices` está acá porque el nombre del módulo es
// texto del demo y no del shell.
//
// Mismas claves que `lang/en/invoices.php`. Parámetros:
// `%count%` (cantidad de líneas), `%number%`, `%client%` y `%concept%`, que
// `t('clave', {'%nombre%': valor})` sustituye.
//
// Sin plurales: no hay motor de pluralización en el catálogo, así que
// `invoices.lines_count` se escribe «Líneas: %count%» y no «%count% líneas»,
// que diría «1 líneas».

return [
    // Etiqueta del módulo en el sidebar y en la portada.
    'nav.invoices' => 'Facturas',

    // Pantalla, modal y flashes.
    'invoices.title'           => 'Facturas',
    'invoices.subtitle'        => 'Facturas con sus líneas, total en centavos y borrado en cascada.',
    'invoices.add'             => 'Nueva factura',
    'invoices.list_heading'    => 'Todas las facturas',
    'invoices.create_title'    => 'Nueva factura',
    'invoices.create_subtitle' => 'El número no se repite; el cliente es obligatorio.',
    'invoices.create_submit'   => 'Crear factura',
    'invoices.empty'           => 'No hay facturas todavía.',
    'invoices.created'         => 'Factura creada.',
    'invoices.deleted'         => 'Factura eliminada.',
    'invoices.cancel'          => 'Cancelar',
    'invoices.summary'         => 'Relación uno a muchos: la factura y sus líneas, con clave foránea, borrado en cascada y total calculado en enteros.',
    'invoices.why'             => 'Es el patrón del tutorial con una entidad hija: mira cómo se arma la ruta anidada, cómo se carga la relación sin una consulta por fila y cómo el total se suma en centavos.',

    // Campos del padre.
    'invoices.field_number' => 'Número',
    'invoices.field_client' => 'Cliente',

    // Detalle y miga de pan.
    'invoices.detail_subtitle' => 'Cliente: %client%',
    'invoices.back'            => 'Volver a facturas',
    'invoices.open_aria'       => 'Abrir la factura %number%',

    // Listado: búsqueda y orden (ListQuery); el orden sólo acepta number,
    // client y created_at, la búsqueda recorre number y client.
    'invoices.search'             => 'Buscar',
    'invoices.search_placeholder' => 'Buscar por número o cliente',
    'invoices.sort_label'         => 'Ordenar por',
    'invoices.sort_number'        => 'Número',
    'invoices.sort_client'        => 'Cliente',
    'invoices.sort_created'       => 'Creada',
    'invoices.clear'              => 'Limpiar',
    'invoices.clear_aria'         => 'Limpiar búsqueda y orden',
    'invoices.lines_count'        => 'Líneas: %count%',

    // Líneas: la entidad hija.
    'invoices.lines_heading'       => 'Líneas',
    'invoices.lines_empty'         => 'Esta factura no tiene líneas.',
    'invoices.total'               => 'Total de las líneas',
    'invoices.col_total'           => 'Total de la línea',
    'invoices.actions'             => 'Acciones',
    'invoices.add_line'            => 'Agregar línea',
    'invoices.field_concept'       => 'Concepto',
    'invoices.field_qty'           => 'Cantidad',
    'invoices.field_unit_price'    => 'Precio unitario',
    'invoices.price_placeholder'   => '0.00',
    'invoices.line_created'        => 'Línea agregada.',
    'invoices.line_deleted'        => 'Línea eliminada.',
    'invoices.line_delete_aria'    => 'Borrar la línea %concept%',
    'invoices.line_delete_title'   => 'Borrar línea',
    'invoices.line_delete_question' => '¿Borrar «%concept%»? No se puede deshacer.',
    'invoices.line_delete_confirm' => 'Borrar línea',

    // Borrado del padre.
    'invoices.delete_title'    => 'Borrar factura',
    'invoices.delete_aria'     => 'Borrar la factura %number%',
    'invoices.delete_question' => '¿Borrar la factura «%number%» y todas sus líneas? No se puede deshacer.',
    'invoices.delete_confirm'  => 'Borrar factura',

    // Errores de campo que no produce el `Validator` genérico.
    'invoices.error_number_taken' => 'Ese número de factura ya existe.',
    'invoices.error_qty'          => 'La cantidad tiene que ser un número entero entre 1 y 999.',
    'invoices.error_price'        => 'El precio tiene que ser un número entre 0 y 999.999,99.',
    'invoices.error_total'        => 'El total de la factura no puede pasar de 999.999,99: esta línea lo dejaría por encima.',
];
