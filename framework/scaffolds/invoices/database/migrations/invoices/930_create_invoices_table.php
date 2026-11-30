<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Tabla de facturas: la entidad padre del demo.
 *
 * `number` lleva índice único porque es el identificador que el usuario escribe:
 * el controlador además consulta antes de insertar para responder un 422 con
 * mensaje, pero la garantía última es el índice —dos altas simultáneas no pueden
 * dejar dos facturas con el mismo número—.
 *
 * Las líneas no viven acá: cuelgan de esta tabla por `invoice_lines.invoice_id`
 * (migración 931) y se van con la factura por `ON DELETE CASCADE`.
 *
 * El límite de `number`/`client` tiene que coincidir con el `max:` del
 * controlador y con el `maxlength` del formulario; si cambia uno, cambian los
 * tres.
 */
final class CreateInvoicesTable extends AbstractMigration
{
    public function change(): void
    {
        $this->table('invoices')
            ->addColumn('number', 'string', ['limit' => 20])
            ->addColumn('client', 'string', ['limit' => 120])
            ->addIndex(['number'], ['unique' => true, 'name' => 'invoices_number_unique'])
            ->addTimestamps()
            ->create();
    }
}
