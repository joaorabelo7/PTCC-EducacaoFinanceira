<?php
require_once __DIR__ . '/seguranca.php';
iniciar_sessao_segura();
require_once __DIR__ . '/conexao.php';

// Autoload do Composer (google/apiclient). Instale com "composer install" na raiz do projeto.
foreach ([dirname(__DIR__) . '/vendor/autoload.php', __DIR__ . '/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require_once $autoload;
        break;
    }
}

// Credenciais: google-config.php (formato antigo, se existir) ou .env
// (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET / GOOGLE_REDIRECT_URL).
if (is_file(__DIR__ . '/google-config.php')) {
    require_once __DIR__ . '/google-config.php';
}
$googleClientId = defined('GOOGLE_CLIENT_ID') ? (string)GOOGLE_CLIENT_ID : afdeConfig('GOOGLE_CLIENT_ID');
$googleClientSecret = defined('GOOGLE_CLIENT_SECRET') ? (string)GOOGLE_CLIENT_SECRET : afdeConfig('GOOGLE_CLIENT_SECRET');
$googleRedirect = defined('GOOGLE_REDIRECT_URL') ? (string)GOOGLE_REDIRECT_URL : afdeConfig('GOOGLE_REDIRECT_URL');

$classeCliente = class_exists('Google\\Client') ? 'Google\\Client' : (class_exists('Google_Client') ? 'Google_Client' : '');
$classeOauth = class_exists('Google\\Service\\Oauth2') ? 'Google\\Service\\Oauth2' : (class_exists('Google_Service_Oauth2') ? 'Google_Service_Oauth2' : '');
if ($classeCliente === '' || $classeOauth === '' || $googleClientId === '' || $googleClientSecret === '' || $googleRedirect === '') {
    error_log('[google-callback] Biblioteca google/apiclient ausente (rode composer install) ou GOOGLE_* não configurado no .env.');
    http_response_code(503);
    exit('O login com Google não está configurado neste servidor.');
}

$client = new $classeCliente();
$client->setClientId($googleClientId);
$client->setClientSecret($googleClientSecret);
$client->setRedirectUri($googleRedirect);
$client->addScope('email');
$client->addScope('profile');

if (!isset($_GET['code'])) {
    $_SESSION['google_oauth_state'] = bin2hex(random_bytes(32));
    $client->setState($_SESSION['google_oauth_state']);
    header('Location: ' . $client->createAuthUrl());
    exit;
}

$stateRecebido = (string)($_GET['state'] ?? '');
$stateEsperado = $_SESSION['google_oauth_state'] ?? null;
unset($_SESSION['google_oauth_state']);
if (!$stateEsperado || !hash_equals($stateEsperado, $stateRecebido)) {
    http_response_code(403);
    exit('Não foi possível validar esta tentativa de login com o Google.');
}

try {
    // fetchAccessTokenWithAuthCode() é o método da v2; authenticate() era o da v1.
    $token = method_exists($client, 'fetchAccessTokenWithAuthCode')
        ? $client->fetchAccessTokenWithAuthCode((string)$_GET['code'])
        : $client->authenticate((string)$_GET['code']);
    if (is_array($token) && isset($token['error'])) {
        throw new RuntimeException('Google OAuth: ' . (string)$token['error']);
    }
    $oauth = new $classeOauth($client);
    $userInfo = $oauth->userinfo->get();
    $email = strtolower(trim((string)$userInfo->getEmail()));
    $googleId = trim((string)$userInfo->getId());
    $nomeGoogle = (string)$userInfo->getName();
    $fotoGoogle = (string)$userInfo->getPicture();
    if ($email === '' || $googleId === '' || !$userInfo->getVerifiedEmail()) {
        throw new RuntimeException('Conta Google sem e-mail verificado.');
    }

    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE email = ?');
    $stmt->execute([$email]);
    $existente = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$existente) {
        $stmt = $pdo->prepare("INSERT INTO usuarios (oauth_uid, nome, email, foto, provedor) VALUES (?, ?, ?, ?, 'google')");
        $stmt->execute([$googleId, $nomeGoogle, $email, $fotoGoogle]);
        $idUsuario = (int)$pdo->lastInsertId();
    } else {
        // Só o mesmo Google subject pode reentrar. Nunca vincular Google a
        // conta local preexistente por e-mail sem confirmação explícita.
        if (!empty($existente['oauth_uid']) && !hash_equals((string)$existente['oauth_uid'], $googleId)) {
            throw new RuntimeException('Identidade Google divergente.');
        }
        if (empty($existente['oauth_uid'])) {
            $_SESSION['mensagem'] = 'Esta conta já existe. Entre com e-mail e senha ou use a recuperação de conta.';
            header('Location: ../front-end/login.php');
            exit;
        }
        $idUsuario = (int)$existente['id'];
    }

    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['id'] = $idUsuario;
    $_SESSION['usuario'] = [
        'id' => $idUsuario,
        'nome' => $nomeGoogle,
        'email' => $email,
        'foto' => $fotoGoogle,
    ];
    $_SESSION['nome'] = $nomeGoogle;
    $_SESSION['email'] = $email;
    $_SESSION['foto'] = $fotoGoogle;
    header('Location: ../front-end/home.php');
    exit;
} catch (Throwable $e) {
    tratar_erro_bd($e, 'google-callback');
    http_response_code(400);
    exit('Não foi possível concluir o login com o Google.');
}
