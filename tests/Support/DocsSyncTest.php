<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * Contrato del generador de copias (`composer docs:sync`).
 *
 * El generador no es un gate: reescribe lo que declara un archivo y no compara
 * nada. Estos casos fijan su alcance, que es justo lo que antes dependía de
 * listas de directorios escritas a mano:
 *
 *  - la documentación viva son los `.md` de la raíz y `docs/`, así que una copia
 *    en el README se regenera igual que una de la guía;
 *  - un `excerpt` es un fragmento, no una copia: no se toca;
 *  - `odd/`, `specs/` y `.specify/` son registros de proceso: se leen, no se
 *    reescriben.
 */
final class DocsSyncTest extends TestCase
{
    private string $raiz;

    protected function setUp(): void
    {
        $this->raiz = sys_get_temp_dir() . '/docs-sync-' . bin2hex(random_bytes(6));

        foreach (['', '/config', '/docs', '/odd/tasks'] as $dir) {
            mkdir($this->raiz . $dir, 0777, true);
        }

        file_put_contents($this->raiz . '/config/a.php', "<?php\n\nreturn 'real';\n");
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->raiz)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->raiz, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            $archivo = (string) $file->getPathname();
            $file->isDir() ? rmdir($archivo) : unlink($archivo);
        }

        rmdir($this->raiz);
    }

    public function test_regenera_las_copias_de_la_raiz_y_de_docs(): void
    {
        $this->writeMarkdown('/README.md', 'sin-copias-viejas');
        $this->writeMarkdown('/docs/guia.md', 'sin-copias-viejas');

        self::assertSame(0, $this->sync(), 'docs:sync debe terminar sin error.');

        self::assertStringContainsString("return 'real';", $this->read('/README.md'));
        self::assertStringContainsString("return 'real';", $this->read('/docs/guia.md'));
        self::assertStringNotContainsString('sin-copias-viejas', $this->read('/README.md'));
    }

    public function test_no_toca_un_fragmento_marcado_excerpt(): void
    {
        $this->writeMarkdown('/docs/guia.md', 'fragmento-intacto', 'php excerpt');

        self::assertSame(0, $this->sync());

        self::assertStringContainsString('fragmento-intacto', $this->read('/docs/guia.md'));
    }

    public function test_no_reescribe_los_registros_de_proceso(): void
    {
        $this->writeMarkdown('/odd/tasks/t1.md', 'registro-historico');

        self::assertSame(0, $this->sync());

        self::assertStringContainsString('registro-historico', $this->read('/odd/tasks/t1.md'));
    }

    /** Escribe un Markdown con una copia declarada de `config/a.php`. */
    private function writeMarkdown(string $relative, string $cuerpo, string $info = 'php'): void
    {
        file_put_contents($this->raiz . $relative, "Archivo `config/a.php`:\n\n```" . $info . "\n" . $cuerpo . "\n```\n");
    }

    private function read(string $relative): string
    {
        return (string) file_get_contents($this->raiz . $relative);
    }

    /** Ejecuta el generador contra el árbol de prueba. */
    private function sync(): int
    {
        $script = dirname(__DIR__, 2) . '/scripts/docs-sync.php';
        $comando = sprintf(
            '%s %s --root=%s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($script),
            escapeshellarg($this->raiz)
        );

        $salida = [];
        exec($comando, $salida, $codigo);

        if ($codigo !== 0) {
            self::fail('docs:sync falló: ' . implode("\n", $salida));
        }

        return $codigo;
    }
}
