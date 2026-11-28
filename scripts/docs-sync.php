<?php

declare(strict_types=1);

// Regenera las copias de archivos del repo que viven en la documentación viva:
// los `*.md` de la raíz y los de `docs/`. Uso: composer docs:sync
//
// La documentación copia archivos enteros (resources/views/..., tests/...).
// Copiar a mano se pudre: cuando el archivo cambia, la copia queda vieja. Este
// script es el GENERADOR, no un gate: reescribe cada fence que declara un
// archivo con el contenido real del repo, sin comparar ni fallar. Un generador
// no puede quedar desfasado, porque no compara: produce.
//
// No es un gate local a propósito, y no está en `composer verify`. La
// verificación es de CI y va DESPUÉS de regenerar:
//
//     composer docs:sync && git diff --exit-code -- '*.md'
//
// Así el fallo siempre trae su propio arreglo, en vez de detectar algo que el
// comando de reparación no alcanza.
//
// Un fence marcado `excerpt` (fragmento: un método, tres líneas de un array) no
// se toca: no es una copia.
//
// Los registros de proceso (`odd/`, `specs/`, `.specify/`, `.gsd/`) quedan
// afuera: son historia, no documentación viva, y reescribirlos falsificaría el
// registro.
//
// `--root=<dir>` apunta el generador a otro árbol; existe para los tests.

require __DIR__ . '/../vendor/autoload.php';

// `$argv` sólo existe en CLI y PHPStan lo marca como indefinido en el ámbito
// global del archivo, así que se lee de `$_SERVER`.
$argv = $_SERVER['argv'] ?? [];

$root = rtrim((string) (rootArg($argv) ?? dirname(__DIR__)), '/\\');
$files = liveMarkdown($root);
$touched = 0;

foreach ($files as $file) {
    $markdown = (string) file_get_contents($file);
    $lines = preg_split('/\R/', $markdown) ?: [];
    $blocks = Framework\Docs\CodeBlocks::parse($markdown);
    $changed = false;

    // De abajo hacia arriba: reemplazar no corre los índices de lo que falta.
    foreach (array_reverse($blocks) as $block) {
        $path = Framework\Docs\CodeBlocks::resolvePath($block['intro'], $root);
        if ($path === null || Framework\Docs\CodeBlocks::isExcerpt($block['info'])) {
            continue;
        }

        $real = @file_get_contents($root . '/' . $path);
        if ($real === false) {
            fwrite(STDERR, "No se pudo leer '{$path}': la copia declarada en " . relative($root, $file) . ':' . $block['line'] . " no existe.\n");
            exit(1);
        }

        $normalized = Framework\Docs\CodeBlocks::normalize($real);
        if (Framework\Docs\CodeBlocks::normalize($block['content']) === $normalized) {
            continue;
        }

        $replacement = array_merge(
            ['```' . $block['info']],
            $normalized === '' ? [] : explode("\n", $normalized),
            ['```']
        );

        array_splice($lines, $block['line'] - 1, $block['end_line'] - $block['line'] + 1, $replacement);
        $changed = true;
        $touched++;
        fwrite(STDOUT, sprintf("%s:%d sincronizado con %s\n", relative($root, $file), $block['line'], $path));
    }

    if ($changed) {
        $tmp = $file . '.tmp';
        $content = implode("\n", $lines);

        if (file_put_contents($tmp, $content) === false || !rename($tmp, $file)) {
            @unlink($tmp);
            fwrite(STDERR, "No se pudo escribir '{$file}'.\n");
            exit(1);
        }
    }
}

fwrite(STDOUT, $touched === 0
    ? "Docs sync: nada que sincronizar." . PHP_EOL
    : "Docs sync OK ({$touched} bloque(s))." . PHP_EOL);

/**
 * Documentación viva: los Markdown de la raíz y los de `docs/`. No hay lista de
 * directorios de código que mantener: el generador lee la ruta que declara cada
 * fence, así que un árbol nuevo queda cubierto sin editar este script.
 *
 * @return list<string>
 */
function liveMarkdown(string $root): array
{
    $files = glob($root . '/*.md') ?: [];
    $docs = $root . '/docs';

    if (is_dir($docs)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($docs, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'md') {
                $files[] = (string) $file->getPathname();
            }
        }
    }

    $files = array_values(array_unique($files));
    sort($files);

    return $files;
}

/**
 * @param array<int, string> $argv
 */
function rootArg(array $argv): ?string
{
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--root=')) {
            $value = substr($arg, 7);

            return $value === '' ? null : $value;
        }
    }

    return null;
}

function relative(string $root, string $path): string
{
    $prefix = rtrim(str_replace('\\', '/', $root), '/') . '/';
    $normalized = str_replace('\\', '/', $path);

    return str_starts_with($normalized, $prefix) ? substr($normalized, strlen($prefix)) : $normalized;
}
