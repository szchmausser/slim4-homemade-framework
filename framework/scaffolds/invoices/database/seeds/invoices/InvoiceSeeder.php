<?php

declare(strict_types=1);

use App\Models\Invoice;
use Phinx\Seed\AbstractSeed;

/**
 * Sembrador del demo Facturas: doce facturas con sus líneas.
 *
 * Phinx lo corre al instalar el demo y escribe por los modelos `Invoice` y
 * `InvoiceLine`. Es idempotente: si ya hay facturas no escribe nada, así que
 * reinstalar no duplica filas.
 *
 * Las líneas se crean por la relación (`$invoice->lines()->create()`), que es lo
 * mismo que hace el controlador: el `invoice_id` lo pone Eloquent y no aparece
 * escrito a mano. Doce facturas con 10 filas por página dejan el listado con dos
 * páginas para probar el paginador, y cada una con entre una y cuatro líneas para
 * que el total se vea distinto en cada fila.
 *
 * Para tu entidad hija: copia el archivo, cambia el modelo y los conceptos.
 */
final class InvoiceSeeder extends AbstractSeed
{
    public function run(): void
    {
        // El seeder corre por CLI, fuera de la app: este require arranca el
        // bootstrap, que es lo que deja a Eloquent conectado antes de usar el
        // modelo. La ruta sube tres niveles porque el archivo vive en
        // database/seeds/invoices/.
        require_once __DIR__ . '/../../../bootstrap/app.php';

        if (Invoice::query()->exists()) {
            echo 'InvoiceSeeder: invoices already present, nothing to do.' . PHP_EOL;
            return;
        }

        // Número, cliente y las líneas de cada factura: concepto, cantidad y
        // precio unitario en unidades (el seeder lo convierte a centavos al
        // crear, igual que el formulario).
        $invoices = [
            ['F-2026-001', 'Estudio Norte', [
                ['Diseño de marca', 1, 120000.00],
                ['Manual de uso', 2, 45000.00],
            ]],
            ['F-2026-002', 'Cooperativa Sur', [
                ['Consultoría mensual', 1, 180000.00],
                ['Horas extra', 6, 9500.00],
                ['Viáticos', 1, 22000.00],
            ]],
            ['F-2026-003', 'Panadería El Trigo', [
                ['Sitio web', 1, 90000.00],
            ]],
            ['F-2026-004', 'Distribuidora Andina', [
                ['Soporte anual', 1, 240000.00],
                ['Capacitación', 2, 35000.00],
            ]],
            ['F-2026-005', 'Taller Ramos', [
                ['Landing de campaña', 1, 65000.00],
                ['Copy', 3, 8000.00],
            ]],
            ['F-2026-006', 'Clínica del Valle', [
                ['Auditoría de accesibilidad', 1, 150000.00],
            ]],
            ['F-2026-007', 'Librería Central', [
                ['Catálogo en línea', 1, 110000.00],
                ['Migración de datos', 4, 18000.00],
            ]],
            ['F-2026-008', 'Transportes Ríos', [
                ['Panel de seguimiento', 1, 210000.00],
                ['Soporte mensual', 3, 25000.00],
            ]],
            ['F-2026-009', 'Café La Esquina', [
                ['Menú digital', 1, 40000.00],
                ['Fotografía', 2, 15000.00],
            ]],
            ['F-2026-010', 'Constructora Pampa', [
                ['Intranet', 1, 300000.00],
                ['Migración de usuarios', 1, 45000.00],
                ['Capacitación', 5, 12000.00],
            ]],
            ['F-2026-011', 'Óptica Visión', [
                ['Turnos en línea', 1, 85000.00],
            ]],
            ['F-2026-012', 'Editorial Horizonte', [
                ['Suscripciones', 1, 175000.00],
                ['Informe de ventas', 1, 30000.00],
                ['Ajuste de importes', 2, 7500.00],
            ]],
        ];

        foreach ($invoices as [$number, $client, $lines]) {
            $invoice = Invoice::create([
                'number' => $number,
                'client' => $client,
            ]);

            foreach ($lines as [$concept, $qty, $unitPrice]) {
                $invoice->lines()->create([
                    'concept'          => $concept,
                    'qty'              => $qty,
                    // Entero en centavos, igual que el controlador: el float
                    // aparece sólo para escribir el precio del dato de ejemplo.
                    'unit_price_cents' => (int) round($unitPrice * 100),
                ]);
            }
        }

        echo 'InvoiceSeeder: 12 invoices with their lines created.' . PHP_EOL;
    }
}
