<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use Framework\Auth\Auth;
use Framework\Auth\RememberMe;
use Framework\Auth\Throttle;
use Framework\Auth\UserProvider;
use Framework\Http\Controller;
use Framework\Http\CsrfTokens;
use Framework\Http\Flash;
use Framework\Http\Url;
use Framework\I18n\Trans;
use Framework\Validation\Validator;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class AuthController extends Controller
{
    /**
     * Hash bcrypt valido de una clave aleatoria, con el mismo coste que usa
     * password_hash(PASSWORD_DEFAULT) en PHP >= 8.4. Cuando el email no existe
     * se verifica contra este hash en vez de saltarse password_verify: un hash
     * invalido (o de otro coste) tarda distinto y vuelve a enumerar cuentas
     * por timing. Debe tener 60 caracteres o bcrypt lo rechaza al instante.
     */
    public const DUMMY_HASH = '$2y$12$hmGwg9QWNfE1u1JP/s90ReQugq9oOeSa4YlxVNYaQFX3/eCtS84G2';

    // Mismo mensaje (y misma clave) para credenciales malas y para cuenta
    // throttled: el texto se busca en el catálogo al momento de avisar, no se
    // guarda en una constante, porque la constante se resolvería una sola vez
    // —al cargar la clase— y no sabría en qué idioma está la petición.
    private const INVALID_CREDENTIALS_KEY = 'auth.invalid_credentials';

    /**
     * Aviso del bloqueo por intentos fallidos.
     *
     * Es un texto propio y no el de credenciales inválidas: el contador es por
     * email + IP (y por IP), así que anunciarlo no dice nada sobre si la cuenta
     * existe —sólo refleja los fallos que ya hizo ese origen— y evita que el
     * usuario legítimo crea que su clave se rompió cuando el login ni siquiera la
     * está comparando.
     */
    private const THROTTLED_KEY = 'auth.throttled';

    public function show(Request $request, Response $response): Response
    {
        if (Auth::check()) {
            return $this->redirect($response, '/');
        }

        return $this->render($request, $response, 'pages/auth/login.twig', [
            'active' => 'login',
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $email = trim((string) ($data['email'] ?? ''));

        $validator = Validator::make($data, [
            'email'    => 'required|email|max:160',
            'password' => 'required|max:72',
        ]);

        if ($validator->fails()) {
            // Errores por campo y NO flash: el aviso tiene que quedar pegado al
            // input que lo causó, que es lo único que dice qué corregir. El
            // flash sigue siendo el canal de credenciales y de throttling,
            // que no son un campo del formulario.
            //
            // 422 y no 200: el formulario se re-renderiza igual (es la única
            // forma de mostrar el mensaje sin JS), pero un login con campos
            // inválidos no se completó. El 200 le decía al cliente —y al log
            // del servidor— que la petición había salido bien.
            return $this->render($request, $response, 'pages/auth/login.twig', [
                'active' => 'login',
                'email'  => $email,
                'errors' => $validator->errors(),
            ])->withStatus(422);
        }

        // IP del cliente para el throttling. En CLI/tests puede no venir.
        $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'desconocida');

        // Antes de tocar la base de usuarios: si ya hay demasiados fallos no se
        // gasta bcrypt ni se busca al usuario. El aviso es el del bloqueo, no el de
        // credenciales inválidas: con el texto genérico, una clave correcta seguía
        // respondiendo «Credenciales inválidas.» y el usuario no tenía forma de
        // saber que el login no la estaba comparando.
        if (Throttle::tooMany($email, $ip) || Throttle::tooManyByIp($ip)) {
            Flash::set('error', Trans::t(self::THROTTLED_KEY));

            return $this->render($request, $response, 'pages/auth/login.twig', [
                'active' => 'login',
                'email'  => $email,
            ]);
        }

        $user = UserProvider::findByEmail($email);

        // Dummy bcrypt cuando el email no existe: así el tiempo de respuesta
        // no delata si la cuenta existe o no (enumeración por timing).
        $hash = $user === null ? self::DUMMY_HASH : (string) $user->getAttribute('password_hash');
        $password = (string) ($data['password'] ?? '');

        if ($user === null || !password_verify($password, $hash)) {
            Throttle::hit($email, $ip);

            // Genérico a propósito: nunca decir si falló el email o la clave.
            Flash::set('error', Trans::t(self::INVALID_CREDENTIALS_KEY));

            return $this->render($request, $response, 'pages/auth/login.twig', [
                'active' => 'login',
                'email'  => $email,
            ]);
        }

        // Login válido: se perdona el historial de fallos de este email + IP.
        Throttle::clear($email, $ip);

        // Rehash silencioso si cambió el algoritmo o el costo.
        if (password_needs_rehash((string) $user->getAttribute('password_hash'), PASSWORD_DEFAULT)) {
            $user->setAttribute('password_hash', password_hash($password, PASSWORD_DEFAULT));
            $user->save();
        }

        Auth::login((int) $user->getKey());
        CsrfTokens::rotate($this->guard);

        $response = $this->redirect($response, '/');

        if (!empty($data['remember'])) {
            $response = $response->withAddedHeader(
                'Set-Cookie',
                RememberMe::cookieHeader(RememberMe::create((int) $user->getKey()))
            );
        }

        return $response;
    }

    public function destroy(Request $request, Response $response): Response
    {
        $id = Auth::id();
        if ($id !== null) {
            RememberMe::clearUser($id);
        }

        Auth::logout();
        Flash::set('info', Trans::t('auth.logged_out'));

        $response = $this->redirect($response, '/login');

        return $response->withAddedHeader('Set-Cookie', RememberMe::cookieHeader(clear: true));
    }
}
