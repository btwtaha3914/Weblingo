<?php

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url()
{
    $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '/index.php';
    // dirname() returns "\" on Windows for a root script.
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    return $dir === '.' || $dir === '' ? '' : $dir;
}

function url($path)
{
    $path = '/' . ltrim((string) $path, '/');
    if (APP_URL !== '') {
        return APP_URL . $path;
    }
    return base_url() . $path;
}

function current_path()
{
    $path = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
    $path = $path === false || $path === null ? '/' : rawurldecode($path);
    $base = base_url();
    if ($base !== '' && strpos($path, $base) === 0) {
        $path = substr($path, strlen($base));
    }
    $path = '/' . ltrim($path, '/');
    return $path === '' ? '/' : $path;
}

function request_method()
{
    return strtoupper(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET');
}

function json_body()
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    $cached = is_array($decoded) ? $decoded : array();
    return $cached;
}

function input_param($key, $default = null)
{
    if (isset($_GET[$key])) {
        return $_GET[$key];
    }
    $body = json_body();
    if (array_key_exists($key, $body)) {
        return $body[$key];
    }
    if (isset($_POST[$key])) {
        return $_POST[$key];
    }
    return $default;
}

function str_contains_simple($haystack, $needle)
{
    return $needle === '' || strpos($haystack, $needle) !== false;
}

function starts_with($haystack, $needle)
{
    return strncmp($haystack, $needle, strlen($needle)) === 0;
}

function ends_with($haystack, $needle)
{
    if ($needle === '') {
        return true;
    }
    return substr($haystack, -strlen($needle)) === $needle;
}

function is_ajax()
{
    $xhr = isset($_SERVER['HTTP_X_REQUESTED_WITH']) ? strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) : '';
    return $xhr === 'xmlhttprequest';
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf($token = null)
{
    if ($token === null) {
        $token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : (isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '');
    }
    return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string) $token);
}

function redirect_with_message($path, $message, $type = 'success')
{
    $_SESSION['flash'] = array('message' => $message, 'type' => $type);
    Response::redirect($path);
}

function consume_flash()
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function old($key, $default = '')
{
    return isset($_SESSION['old'][$key]) ? h($_SESSION['old'][$key]) : h($default);
}

function language_flag($code)
{
    return Languages::flag($code);
}

function language_name($code)
{
    $info = Languages::info($code);
    return $info['name'];
}

function http_json_request($url, $method = 'GET', $payload = null, $headers = array())
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, LIBRETRANSLATE_TIMEOUT);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    $allHeaders = array_merge(array('Accept: application/json'), $headers);
    if ($payload !== null) {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $allHeaders[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $allHeaders);
    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    return array(
        'ok' => $response !== false && $status >= 200 && $status < 300,
        'status' => (int) $status,
        'error' => $error,
        'body' => $response === false ? null : json_decode($response, true),
        'raw' => $response,
    );
}
