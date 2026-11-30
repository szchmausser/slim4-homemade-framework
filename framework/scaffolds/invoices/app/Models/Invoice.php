<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo de la entidad Invoice: qué tabla lee, qué columnas se pueden escribir,
 * qué tipos devuelve cada lectura y quién es su entidad hija.
 *
 * Eloquent no sabe de HTTP ni de vistas: describe la fila y la relación. La tabla
 * la crea la migración (`database/migrations/invoices/930_create_invoices_table.php`),
 * el controlador escribe a través de este modelo y las vistas reciben instancias.
 *
 * La tabla no se declara: Eloquent la deriva del nombre de la clase (`Invoice` →
 * `invoices`).
 *
 * `lines()` es la mitad PHP de la relación; la otra mitad es el `FOREIGN KEY` de
 * la migración, que es quien garantiza el borrado en cascada en la base. Sin la
 * FK, `$invoice->delete()` dejaría las líneas huérfanas.
 *
 * Las anotaciones no son decorativas: PHPStan las lee para tipar cada fila y
 * detectar un campo que no existe.
 *
 * @property int $id
 * @property string $number
 * @property string $client
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, InvoiceLine> $lines
 * @method static Invoice|null find(int|string $id)
 * @method static Invoice create(array<string, mixed> $attributes = [])
 * @method static \Illuminate\Database\Eloquent\Builder<Invoice> query()
 */
class Invoice extends Model
{
    protected $fillable = ['number', 'client'];

    /**
     * Líneas de la factura.
     *
     * La clave foránea vive en `invoice_lines`, así que la relación es `hasMany`
     * y no necesita condiciones: Eloquent la deriva del nombre del modelo.
     *
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /**
     * Total de la factura en centavos.
     *
     * Suma las líneas **ya cargadas**: el listado y el detalle usan
     * `with('lines')`, así que recorrerlas no dispara una consulta por factura.
     * Si llamas a este método con la relación sin cargar, Eloquent la consulta
     * una vez por instancia: ese es el N+1 que el eager loading evita.
     *
     * `qty * unit_price_cents` es multiplicación de enteros y la suma también:
     * el total nunca pasa por coma flotante. El float aparece sólo al formatear
     * para mostrar (`/ 100` y el filtro `|num`).
     *
     * La suma tampoco puede desbordar, y eso lo garantiza el alta de cada línea:
     * el controlador rechaza la que pasaría `InvoiceController::MAX_TOTAL_CENTS`,
     * un techo que cabe en `PHP_INT_MAX` de 32 bits. Si el techo se subiera sin
     * mirar ese límite, esta suma devolvería float y el `: int` lanzaría
     * TypeError en cada render del listado y del detalle.
     */
    public function totalCents(): int
    {
        $total = 0;

        foreach ($this->lines as $line) {
            $total += $line->lineTotalCents();
        }

        return $total;
    }
}
