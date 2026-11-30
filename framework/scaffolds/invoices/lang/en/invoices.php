<?php

declare(strict_types=1);

// Invoices demo catalog in English. It travels with the scaffold and the demo
// installs and removes it: without `composer demo:invoices:install`, these keys do
// not exist in the project. `nav.invoices` lives here because the module name is
// demo text, not shell text.
//
// Same keys as `lang/es/invoices.php`. Parameters: `%count%` (line count),
// `%number%`, `%client%` and `%concept%`, replaced by
// `t('key', {'%name%': value})`.

return [
    // Module label in the sidebar and on the home page.
    'nav.invoices' => 'Invoices',

    // Screen, modal and flashes.
    'invoices.title'           => 'Invoices',
    'invoices.subtitle'        => 'Invoices with their lines, totals in cents and cascade delete.',
    'invoices.add'             => 'New invoice',
    'invoices.list_heading'    => 'All invoices',
    'invoices.create_title'    => 'New invoice',
    'invoices.create_subtitle' => 'The number is unique; the client is required.',
    'invoices.create_submit'   => 'Create invoice',
    'invoices.empty'           => 'No invoices yet.',
    'invoices.created'         => 'Invoice created.',
    'invoices.deleted'         => 'Invoice deleted.',
    'invoices.cancel'          => 'Cancel',
    'invoices.summary'         => 'One-to-many relation: an invoice and its lines, with a foreign key, cascade delete and totals computed in integers.',
    'invoices.why'             => 'The tutorial pattern with a child entity: look at the nested route, the eager-loaded relation instead of one query per row, and the total summed in cents.',

    // Parent fields.
    'invoices.field_number' => 'Number',
    'invoices.field_client' => 'Client',

    // Detail and breadcrumb.
    'invoices.detail_subtitle' => 'Client: %client%',
    'invoices.back'            => 'Back to invoices',
    'invoices.open_aria'       => 'Open invoice %number%',

    // List: search and sort (ListQuery); sort only accepts number, client and
    // created_at; search covers number and client.
    'invoices.search'             => 'Search',
    'invoices.search_placeholder' => 'Search by number or client',
    'invoices.sort_label'         => 'Sort by',
    'invoices.sort_number'        => 'Number',
    'invoices.sort_client'        => 'Client',
    'invoices.sort_created'       => 'Created',
    'invoices.clear'              => 'Clear',
    'invoices.clear_aria'         => 'Clear search and sort',
    'invoices.lines_count'        => 'Lines: %count%',

    // Lines: the child entity.
    'invoices.lines_heading'        => 'Lines',
    'invoices.lines_empty'          => 'This invoice has no lines.',
    'invoices.total'                => 'Lines total',
    'invoices.col_total'            => 'Line total',
    'invoices.actions'              => 'Actions',
    'invoices.add_line'             => 'Add line',
    'invoices.field_concept'        => 'Concept',
    'invoices.field_qty'            => 'Quantity',
    'invoices.field_unit_price'     => 'Unit price',
    'invoices.price_placeholder'    => '0.00',
    'invoices.line_created'         => 'Line added.',
    'invoices.line_deleted'         => 'Line deleted.',
    'invoices.line_delete_aria'     => 'Delete line %concept%',
    'invoices.line_delete_title'    => 'Delete line',
    'invoices.line_delete_question' => 'Delete “%concept%”? This cannot be undone.',
    'invoices.line_delete_confirm'  => 'Delete line',

    // Parent delete.
    'invoices.delete_title'    => 'Delete invoice',
    'invoices.delete_aria'     => 'Delete invoice %number%',
    'invoices.delete_question' => 'Delete invoice “%number%” and all its lines? This cannot be undone.',
    'invoices.delete_confirm'  => 'Delete invoice',

    // Field errors the generic Validator does not produce.
    'invoices.error_number_taken' => 'That invoice number already exists.',
    'invoices.error_qty'          => 'Quantity must be a whole number between 1 and 999.',
    'invoices.error_price'        => 'Price must be a number between 0 and 999,999.99.',
    'invoices.error_total'        => 'The invoice total cannot exceed 999,999.99: this line would push it over.',
];
