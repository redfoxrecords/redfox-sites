<?php
/*
 * Recebe o formulário de /submit/ e manda por e-mail para a curadoria.
 * Roda só no Uberspace (redfoxberlin.rigoland.nl); no GitHub Pages o formulário aponta para cá.
 * Fora da pasta pública guarda: a contagem de envios por visitante (IP embaralhado, apagada em 1 dia)
 * e uma cópia de cada envio (apagada depois de 90 dias), caso o e-mail falhe.
 * Mudou o que é guardado aqui? Atualize também /privacy/.
 */
declare(strict_types=1);
mb_internal_encoding('UTF-8');

const TO = 'curadoria@rigoland.nl';
const SITE = 'https://redfoxberlin.rigoland.nl';
const ORIGINS = [SITE, 'https://redfoxrecords.github.io'];
const MAX_PER_HOUR = 5;    // por visitante
const MAX_PER_DAY = 100;   // no total, para um robô não encher a caixa
const KEEP_COPY = 90 * 86400;

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Vary: Origin');
if (in_array($origin, ORIGINS, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
}

function finish(int $code, string $result, array $fields = []): never
{
    global $wantsJson;
    if ($wantsJson) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['result' => $result, 'fields' => $fields]);
    } else {
        $lang = ($_POST['lang'] ?? '') === 'pt' ? 'pt' : 'en';
        header('Location: ' . SITE . '/submit/?lang=' . $lang . '&r=' . $result . '#result', true, 303);
    }
    exit;
}

function field(string $name, int $max, bool $multiline = false): string
{
    $v = $_POST[$name] ?? '';
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
        return '';
    }
    $v = str_replace(["\r\n", "\r"], "\n", $v);
    $v = preg_replace($multiline ? '/[^\P{C}\n\t]/u' : '/\p{C}+/u', $multiline ? '' : ' ', $v);
    return mb_substr(trim($v), 0, $max);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ' . SITE . '/submit/', true, 302);
    exit;
}
if ($origin !== '' && !in_array($origin, ORIGINS, true)) {
    finish(403, 'error');
}

// Armadilhas para robôs: campo invisível preenchido, ou formulário enviado em menos de 3 segundos.
// Respondem "ok" para o robô não tentar de outro jeito.
$elapsed = $_POST['elapsed'] ?? '';
if (field('website', 200) !== '' || (is_string($elapsed) && ctype_digit($elapsed) && (int) $elapsed < 3)) {
    finish(200, 'ok');
}

$band = field('band', 120);
$email = field('email', 200);
$song = field('song', 500);
$social = field('social', 600, true);
$about = field('about', 2000, true);

if ($song !== '' && !preg_match('~^[a-z][a-z0-9+.-]*:~i', $song)) {
    $song = 'https://' . $song;
}
$bad = [];
if ($band === '') $bad[] = 'band';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $bad[] = 'email';
if (!filter_var($song, FILTER_VALIDATE_URL) || !preg_match('~^https?://[^/\s]+\.[^/\s]+~i', $song)) $bad[] = 'song';
if ($about === '') $bad[] = 'about';
if (($_POST['human'] ?? '') !== 'yes') $bad[] = 'human';
if ($bad) {
    finish(422, 'invalid', $bad);
}
if (preg_match_all('~https?://~i', $about) > 5) {
    finish(422, 'invalid', ['about']);
}

// Limite de envios e cópia de segurança, fora da pasta pública.
umask(0077);
$dir = getenv('REDFOX_DATA_DIR') ?: '/home/yogi/redfox-submissions';
if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
    error_log('redfox submit: sem pasta de dados');
    finish(500, 'error');
}
$now = time();
$lock = fopen("$dir/limits.json", 'c+');
if (!$lock || !flock($lock, LOCK_EX)) {
    finish(500, 'error');
}
$state = json_decode((string) stream_get_contents($lock), true) ?: [];
$salt = $state['salt'] ?? bin2hex(random_bytes(16));
$hits = array_values(array_filter($state['hits'] ?? [], fn($h) => $h[0] > $now - 86400));
$who = substr(hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', $salt), 0, 20);
$mine = count(array_filter($hits, fn($h) => $h[1] === $who && $h[0] > $now - 3600));
if ($mine >= MAX_PER_HOUR || count($hits) >= MAX_PER_DAY) {
    finish(429, 'limit');
}
$hits[] = [$now, $who];
rewind($lock);
ftruncate($lock, 0);
fwrite($lock, json_encode(['salt' => $salt, 'hits' => $hits]));
fflush($lock);

foreach (glob("$dir/*.txt") ?: [] as $old) {
    if (filemtime($old) < $now - KEEP_COPY) {
        unlink($old);
    }
}

$body = "Banda: $band\nMúsica: $song\nE-mail: $email\n\n"
    . "Redes sociais:\n" . ($social !== '' ? $social : '(não informou)') . "\n\n"
    . "Sobre a banda:\n$about\n\n"
    . "--\nEnviado pelo formulário do site da Red Fox. Para falar com a banda, é só responder este e-mail.\n";
$copy = "$dir/" . gmdate('Ymd-His', $now) . '-' . bin2hex(random_bytes(3)) . '.txt';
$saved = file_put_contents($copy, $body) !== false;
flock($lock, LOCK_UN);

$headers = [
    'From' => mb_encode_mimeheader('Formulário Red Fox', 'UTF-8', 'B') . ' <' . TO . '>',
    'Reply-To' => $email,
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/plain; charset=UTF-8',
    'Content-Transfer-Encoding' => 'base64',
];
$sent = mail(
    TO,
    mb_encode_mimeheader('Música nova: ' . $band, 'UTF-8', 'B'),
    chunk_split(base64_encode($body)),
    $headers,
    '-f' . TO
);
if (!$sent) {
    error_log('redfox submit: e-mail falhou' . ($saved ? ', cópia em ' . $copy : ''));
}
finish($sent || $saved ? 200 : 500, $sent || $saved ? 'ok' : 'error');
