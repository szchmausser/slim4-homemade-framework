<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Tabla de líneas de factura: la entidad hija del demo.
 *
 * La clave foránea es la mitad de la relación que enseña este demo: `invoice_id`
 * apunta a `invoices.id` y `ON DELETE CASCADE` hace que borrar la factura borre
 * sus líneas sin que el controlador toque una segunda tabla.
 *
 * Ese `CASCADE` se ejecuta de verdad porque la conexión SQLite corre con
 * `foreign_keys` encendidas (`config/container.php`, opción
 * `foreign_key_constraints`). Con el pragma apagado —el default de SQLite— esta
 * FK sería decorativa.
 *
 * `unit_price_cents` es entero: el importe viaja en centavos y el total se suma
 * sin coma flotante. `qty` también es entero: este demo no factura fracciones.
 *
 * El índice de `invoice_id` no lo crea la FK: SQLite no indexa la columna por
 * declarar la restricción, y la carga de líneas por factura filtra por ella.
 */
final class CreateInvoiceLinesTable extends AbstractMigration
{
    public function change(): void
    {
        $this->table('invoice_lines')
            ->addColumn('invoice_id', 'integer')
            ->addColumn('concept', 'string', ['limit' => 160])
            ->addColumn('qty', 'integer')
            ->addColumn('unit_price_cents', 'integer')
            ->addIndex(['invoice_id'], ['name' => 'invoice_lines_invoice_id'])
            ->addForeignKey('invoice_id', 'invoices', 'id', ['delete' => 'CASCADE'])
            ->addTimestamps()
            ->create();
    }
}
