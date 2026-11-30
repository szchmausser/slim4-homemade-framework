<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo de la entidad hija InvoiceLine: la fila que cuelga de una factura.
 *
 * Es el lado `belongsTo` de la relación: guarda `invoice_id` y no sabe borrarse
 * en cascada, porque eso lo decide la FK de la migración, no el modelo.
 *
 * `unit_price_cents` es un entero en centavos y no un decimal: en SQLite el
 * importe no tiene tipo propio y un float acumula error al sumar. El total de la
 * línea se calcula en enteros y sólo se divide para mostrarlo.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $concept
 * @property int $qty
 * @property int $unit_price_cents
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property-read Invoice $invoice
 * @method static InvoiceLine|null find(int|string $id)
 * @method static InvoiceLine create(array<string, mixed> $attributes = [])
 * @method static \Illuminate\Database\Eloquent\Builder<InvoiceLine> query()
 */
class InvoiceLine extends Model
{
    protected $fillable = ['concept', 'qty', 'unit_price_cents'];

    /**
     * La factura a la que pertenece la línea.
     *
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Total de la línea en centavos, sin salir de los enteros.
     *
     * Es el único lugar del demo que multiplica, y no puede desbordar: el
     * controlador rechaza la línea cuya suma pasaría
     * `InvoiceController::MAX_TOTAL_CENTS`, que está por debajo de `PHP_INT_MAX`
     * también en PHP de 32 bits. Sin ese techo, `999 × 25.000,00` daría
     * 2.497.500.000 y el producto se volvería float antes de llegar al `: int`.
     */
    public function lineTotalCents(): int
    {
        return $this->qty * $this->unit_price_cents;
    }
}
