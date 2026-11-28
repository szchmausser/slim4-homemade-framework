<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * Contrato de nombres en la documentación viva.
 *
 * Un documento puede nombrar un archivo que ya no existe con su nombre suelto
 * (`_icon.twig`) o listar un `mkdir` con carpetas que el árbol ya no admite.
 * Ninguno de esos casos es una copia declarada, así que `docs:sync` no los ve:
 * este test cubre el agujero que el generador deja.
 *
 * Se revisan README, DESIGN, AGENTS y THIRD-PARTY-NOTICES, que describen el
 * proyecto para quien lo lee, más los documentos de `docs/` que hablan del árbol
 * que este clon ya tiene. Sólo los que existen: un proyecto derivado puede no
 * tener alguno, y leerlo a ciegas sería un error de PHPUnit, no una señal.
 */
final class DocsLiveViewNamesTest extends TestCase
{
    /** Nombres de relleno que los documentos usan como plantilla. */
    private const PLACEHOLDERS = ['_nombre.twig'];

    public function test_cada_nombre_de_twig_en_la_documentacion_resuelve(): void
    {
        $raiz = dirname(__DIR__, 2);
        $revisadas = 0;
        $fallas = [];

        foreach (self::documentos($raiz) as $doc) {
            foreach (preg_split('/\R/', (string) file_get_contents($doc)) ?: [] as $i => $linea) {
                if (preg_match_all('/`([A-Za-z0-9_.\/-]+\.twig)`/', $linea, $m) === 0) {
                    continue;
                }

                foreach ($m[1] as $nombre) {
                    if (in_array($nombre, self::PLACEHOLDERS, true)) {
                        continue;
                    }

                    $revisadas++;

                    if (self::resuelve($raiz, $nombre)) {
                        continue;
                    }

                    $fallas[] = basename($doc) . ':' . ($i + 1) . ' nombra `' . $nombre . '`, que no existe.';
                }
            }
        }

        self::assertSame([], $fallas, "Nombres de vistas que no resuelven:\n" . implode("\n", $fallas));
        self::assertGreaterThan(0, $revisadas, 'No se revisó ningún nombre: el test estaría pasando en vacío.');
    }

    public function test_ningun_documento_recrea_carpetas_retiradas(): void
    {
        $raiz = dirname(__DIR__, 2);
        $fallas = [];

        foreach (self::documentos($raiz) as $doc) {
            foreach (preg_split('/\R/', (string) file_get_contents($doc)) ?: [] as $i => $linea) {
                if (preg_match('#resources/views/(partials|auth|errors)\b#', $linea) === 1) {
                    $fallas[] = basename($doc) . ':' . ($i + 1) . ' menciona una carpeta retirada: ' . trim($linea);
                }
            }
        }

        self::assertSame([], $fallas, "Carpetas que el árbol ya no admite:\n" . implode("\n", $fallas));
    }

    /** @return list<string> */
    private static function documentos(string $raiz): array
    {
        $docs = [
            $raiz . '/README.md',
            $raiz . '/DESIGN.md',
            $raiz . '/AGENTS.md',
            $raiz . '/THIRD-PARTY-NOTICES.md',
        ];

        // `tutorial-crud.md` queda afuera a propósito: es un recorrido que crea su
        // propia entidad paso a paso, así que nombra rutas de la entidad del ejemplo
        // que no existen hasta que el lector las escribe (o instala el demo).
        $excluidos = ['tutorial-crud.md'];

        foreach (glob($raiz . '/docs/*.md') ?: [] as $archivo) {
            if (in_array(basename($archivo), $excluidos, true)) {
                continue;
            }

            $docs[] = $archivo;
        }

        return array_values(array_filter($docs, 'is_file'));
    }

    private static function resuelve(string $raiz, string $nombre): bool
    {
        if (str_contains($nombre, '/')) {
            return is_file($raiz . '/' . $nombre)
                || is_file($raiz . '/resources/views/' . $nombre)
                || is_file($raiz . '/resources/views/pages/' . $nombre)
                || glob($raiz . '/framework/scaffolds/*/resources/views/' . $nombre) !== []
                || glob($raiz . '/framework/scaffolds/*/resources/views/pages/' . $nombre) !== [];
        }

        return glob($raiz . '/resources/views/*/' . $nombre) !== []
            || glob($raiz . '/resources/views/*/*/' . $nombre) !== []
            || glob($raiz . '/framework/scaffolds/*/resources/views/*/' . $nombre) !== []
            || glob($raiz . '/framework/scaffolds/*/resources/views/*/*/' . $nombre) !== [];
    }
}
