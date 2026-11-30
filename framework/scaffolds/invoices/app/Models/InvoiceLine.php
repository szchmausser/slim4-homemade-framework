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
    /**
     * Tope del total de una factura: 999.999,99 unidades.
     *
     * Vive acá y no en el controlador porque es una propiedad del par
     * factura/línea, y hay dos puertas de entrada a la misma invariante: el alta
     * del controlador y cualquier escritura por el modelo. En PHP de 32 bits
     * `PHP_INT_MAX` es 2.147.483.647; con este techo la suma se mantiene abajo y
     * `Invoice::totalCents()` puede declarar `: int` sin lanzar TypeError.
     */
    public const MAX_TOTAL_CENTS = 99_999_999;

    protected $fillable = ['concept', 'qty', 'unit_price_cents'];

    /**
     * ¿La línea nueva haría que el total de la factura pase el techo?
     *
     * No multiplica a ciegas: en PHP de 32 bits `999 × 99_999_999` ya no cabe en
     * un int y el producto se volvería float. Primero pregunta cuántas unidades de
     * precio entran en el techo (división entera) y sólo después multiplica, con el
     * resultado ya garantizado dentro del rango.
     *
     * `$currentTotalCents` sale de `Invoice::totalCents()`, que suma líneas que
     * pasaron por esta misma comprobación.
     */
    public static function wouldExceedInvoiceTotal(int $qty, int $unitPriceCents, int $currentTotalCents): bool
    {
        if ($unitPriceCents > 0 && $qty > intdiv(self::MAX_TOTAL_CENTS, $unitPriceCents)) {
            return true;
        }

        return $qty * $unitPriceCents > self::MAX_TOTAL_CENTS - $currentTotalCents;
    }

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
     * Es el único lugar del demo que multiplica, y no puede desbordar: el alta
     * rechaza la línea que pasaría `self::MAX_TOTAL_CENTS` (ver
     * `wouldExceedInvoiceTotal()`), un techo que cabe en `PHP_INT_MAX` también en
     * PHP de 32 bits. Sin ese techo, `999 × 25.000,00` daría 2.497.500.000 y el
     * producto se volvería float antes de llegar al `: int`.
     */
    public function lineTotalCents(): int
    {
        return $this->qty * $this->unit_price_cents;
    }
}
