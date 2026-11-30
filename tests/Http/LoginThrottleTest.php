<?php

declare(strict_types=1);

namespace Tests\Http;

use Framework\Auth\Throttle;
use App\Models\User;
use Illuminate\Database\Capsule\Manager as Capsule;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Tests\Support\HttpTestCase;

/**
 * Throttling del login: 5 fallos / 15 min por email + IP.
 *
 * El bloqueo tiene aviso propio (`auth.throttled`) y el fallo de credenciales
 * conserva el genérico: mientras el par está bloqueado, ni la clave correcta
 * entra, así que decir «credenciales inválidas» dejaba al usuario sin forma de
 * saber que el login ni siquiera estaba comparando. Anunciarlo no permite
 * enumerar cuentas: el contador mira fallos del par email + IP y de la IP, y se
 * consulta antes de buscar al usuario.
 *
 * Corre contra las migraciones reales (login_attempts viene de la 006) y
 * limpia la tabla en setUp/tearDown: la suite comparte proceso y base.
 */
final class LoginThrottleTest extends HttpTestCase
{
    private const EMAIL = 'yo@ejemplo.com';

    private const PASSWORD = 'secreto123';

    private const IP = '203.0.113.7';

    protected function setUp(): void
    {
        $_SESSION = [];
        Capsule::table('login_attempts')->delete();
    }

    protected function tearDown(): void
    {
        Capsule::table('login_attempts')->delete();
        parent::tearDown();
    }

    public function test_cinco_fallos_bloquean_el_sexto_aun_con_la_clave_correcta(): void
    {
        $this->createUser();
        $token = self::token('/login');

        for ($i = 0; $i < Throttle::MAX_ATTEMPTS; $i++) {
            $response = $this->post('clave-errada', $token);

            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('Credenciales inválidas.', (string) $response->getBody());
        }

        self::assertSame(Throttle::MAX_ATTEMPTS, $this->attempts());

        // Clave correcta, pero la ventana ya esta llena: no entra.
        $response = $this->post(self::PASSWORD, $token);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('', $response->getHeaderLine('Location'));
        self::assertArrayNotHasKey('user_id', $_SESSION);

        // Aviso propio del bloqueo: el contador es por email + IP, así que no
        // revela si la cuenta existe y el usuario deja de creer que su clave se
        // rompió.
        $html = (string) $response->getBody();
        self::assertStringContainsString('Demasiados intentos fallidos.', $html);
        self::assertStringNotContainsString('Credenciales inválidas.', $html);

        // El intento bloqueado no se registra: el contador no crece solo.
        self::assertSame(Throttle::MAX_ATTEMPTS, $this->attempts());
    }

    public function test_el_aviso_del_bloqueo_no_depende_de_que_la_cuenta_exista(): void
    {
        $token = self::token('/login');

        for ($i = 0; $i < Throttle::MAX_ATTEMPTS; $i++) {
            $this->post('clave-errada', $token, 'nadie@ejemplo.com');
        }

        $html = (string) $this->post('otra-clave', $token, 'nadie@ejemplo.com')->getBody();

        self::assertStringContainsString('Demasiados intentos fallidos.', $html, 'El aviso sale también para un email que no existe.');
        self::assertStringNotContainsString('Credenciales inválidas.', $html);
    }

    public function test_el_login_exitoso_limpia_el_contador(): void
    {
        $user = $this->createUser();
        $token = self::token('/login');

        for ($i = 0; $i < 4; $i++) {
            $this->post('clave-errada', $token);
        }
        self::assertSame(4, $this->attempts());

        $response = $this->post(self::PASSWORD, $token);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame($user->id, $_SESSION['user_id'] ?? null);
        self::assertSame(0, $this->attempts(), 'El login exitoso deberia limpiar los fallos.');

        // Y el contador limpio se nota en el comportamiento: 4 fallos nuevos
        // siguen por debajo del limite y la clave correcta vuelve a entrar.
        unset($_SESSION['user_id']);
        for ($i = 0; $i < 4; $i++) {
            $this->post('clave-errada', $token);
        }

        $response = $this->post(self::PASSWORD, $token);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame($user->id, $_SESSION['user_id'] ?? null);
    }

    public function test_la_ventana_expira_a_los_quince_minutos(): void
    {
        $user = $this->createUser();
        $token = self::token('/login');

        for ($i = 0; $i < Throttle::MAX_ATTEMPTS; $i++) {
            $this->post('clave-errada', $token);
        }
        self::assertTrue(Throttle::tooMany(self::EMAIL, self::IP));

        // Envejecer los fallos mas alla de la ventana (como haria el reloj).
        Capsule::table('login_attempts')
            ->where('email', self::EMAIL)
            ->where('ip', self::IP)
            ->update(['attempted_at' => time() - Throttle::WINDOW - 1]);

        self::assertFalse(Throttle::tooMany(self::EMAIL, self::IP));

        $response = $this->post(self::PASSWORD, $token);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame($user->id, $_SESSION['user_id'] ?? null);
    }

    public function test_el_bloqueo_es_por_email_y_por_ip(): void
    {
        $this->createUser();
        $otro = $this->createUser('otro@ejemplo.com', 'otra-clave');
        $token = self::token('/login');

        for ($i = 0; $i < Throttle::MAX_ATTEMPTS; $i++) {
            $this->post('clave-errada', $token);
        }

        // Mismo email desde otra IP: no hereda el bloqueo.
        $response = $this->post(self::PASSWORD, $token, self::EMAIL, '198.51.100.9');
        self::assertSame(303, $response->getStatusCode());

        // Otro email desde la IP bloqueada: tampoco hereda el bloqueo.
        $response = $this->post('otra-clave', $token, 'otro@ejemplo.com', self::IP);
        self::assertSame(303, $response->getStatusCode());
        self::assertSame($otro->id, $_SESSION['user_id'] ?? null);
    }

    public function test_el_limite_normaliza_el_email(): void
    {
        for ($i = 0; $i < Throttle::MAX_ATTEMPTS; $i++) {
            Throttle::hit('Yo@Ejemplo.com', self::IP);
        }

        self::assertTrue(Throttle::tooMany(self::EMAIL, self::IP));
    }

    public function test_el_limite_por_ip_frena_muchas_cuentas(): void
    {
        for ($i = 0; $i < Throttle::MAX_ATTEMPTS_PER_IP; $i++) {
            Throttle::hit('user' . $i . '@ejemplo.com', self::IP);
        }

        self::assertTrue(Throttle::tooManyByIp(self::IP));
        self::assertFalse(Throttle::tooManyByIp('203.0.113.8'));
    }

    private function createUser(string $email = self::EMAIL, string $password = self::PASSWORD): User
    {
        return User::create([
            'email'         => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    private function attempts(): int
    {
        return Capsule::table('login_attempts')
            ->where('email', self::EMAIL)
            ->where('ip', self::IP)
            ->count();
    }

    private function post(
        string $password,
        array $token,
        string $email = self::EMAIL,
        string $ip = self::IP
    ): ResponseInterface {
        // Este request no sale del base a proposito: el throttle cuenta por
        // email + IP, y la IP viaja en REMOTE_ADDR, un server param que ningun
        // otro test necesita. Es la unica excepcion al scaffolding compartido.
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', 'http://localhost/login', ['REMOTE_ADDR' => $ip])
            ->withBody((new StreamFactory())->createStream(http_build_query([
                'email'    => $email,
                'password' => $password,
            ] + $token)))
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded');

        return self::app()->handle($request);
    }
}
