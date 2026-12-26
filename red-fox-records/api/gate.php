<?php
/* Red Fox · download gate e aviso de lançamento.
   Fluxo: formulário -> e-mail de confirmação -> botão na página -> arquivo liberado (download) ou nome na lista (release).
   Nada de seguir playlist em troca: Spotify, SubmitHub e Groover proíbem isso.
   Dados ficam fora da pasta pública: ~/redfox-dados (itens.json, config.json, arquivos/, gate.sqlite). */
declare(strict_types=1);

const TTL_CONFIRMAR = 172800; // 48 h
$dir = getenv('RF_DADOS') ?: '/home/' . get_current_user() . '/redfox-dados';
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function pagina(string $titulo, string $corpo, int $codigo = 200): never {
    http_response_code($codigo);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . h($titulo) . ' · Red Fox Records</title><style>
body{background:#0E0E0E;color:#F3EBDD;font:1rem/1.5 system-ui,sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;margin:0;padding:1.5rem;box-sizing:border-box;text-align:center}
main{max-width:380px;width:100%}h1{font-size:1.7rem;line-height:1.2}p{color:#C9C0B2}a{color:#F3EBDD}
button{width:100%;min-height:52px;border:0;border-radius:999px;background:#FF5A1F;color:#0E0E0E;font:700 1.08rem system-ui,sans-serif;cursor:pointer}</style></head><body><main><h1>' . h($titulo) . '</h1>' . $corpo . '</main></body></html>';
    exit;
}

function botao(string $acao, string $token, string $texto): string {
    return '<form method="post"><input type="hidden" name="acao" value="' . $acao . '"><input type="hidden" name="t" value="' . h($token) . '"><button>' . h($texto) . '</button></form>';
}

function json(string $arquivo): array {
    $d = is_file($arquivo) ? json_decode((string) file_get_contents($arquivo), true) : null;
    return is_array($d) ? $d : [];
}

$itens = json("$dir/itens.json");
$conf = json("$dir/config.json");
if (!$itens || empty($conf['remetente']) || empty($conf['url'])) {
    pagina('Not open yet', '<p>This page is not active yet. Please come back soon.</p>', 503);
}

$db = new PDO("sqlite:$dir/gate.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec('PRAGMA busy_timeout=4000');
$db->exec('CREATE TABLE IF NOT EXISTS pessoas(token TEXT PRIMARY KEY, slug TEXT NOT NULL, email TEXT NOT NULL, novidades INTEGER NOT NULL, criado INTEGER NOT NULL, confirmado INTEGER, avisado INTEGER, UNIQUE(slug,email))');
$db->exec('CREATE TABLE IF NOT EXISTS tentativas(quem TEXT NOT NULL, quando INTEGER NOT NULL)');
// Quem não confirma em 48 h é apagado.
$db->prepare('DELETE FROM pessoas WHERE confirmado IS NULL AND criado < ?')->execute([time() - TTL_CONFIRMAR]);
$db->prepare('DELETE FROM tentativas WHERE quando < ?')->execute([time() - 3600]);

function achar(PDO $db, string $token): ?array {
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) return null;
    $q = $db->prepare('SELECT * FROM pessoas WHERE token=?');
    $q->execute([$token]);
    return $q->fetch() ?: null;
}

function enviar(array $conf, string $para, string $assunto, string $texto, string $sair): bool {
    $msg = "From: Red Fox Records <{$conf['remetente']}>\nTo: <$para>\nSubject: =?UTF-8?B?" . base64_encode($assunto) . "?=\n"
        . "MIME-Version: 1.0\nContent-Type: text/plain; charset=UTF-8\nContent-Transfer-Encoding: base64\n"
        . "List-Unsubscribe: <$sair>\nDate: " . date('r') . "\n\n" . chunk_split(base64_encode($texto), 76, "\n");
    $p = popen((getenv('RF_SENDMAIL') ?: '/usr/sbin/sendmail') . ' -t -i -f ' . escapeshellarg($conf['remetente']), 'w');
    if (!$p) return false;
    fwrite($p, $msg);
    return pclose($p) === 0;
}

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$acao = (string) ($_POST['acao'] ?? '');

if ($post && $acao === 'pedir') {
    $slug = (string) ($_POST['slug'] ?? '');
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $ok = ['<p>If the address is right, an email from Red Fox Records is on its way. Tap the link in it within 48 hours.</p>', 'Check your inbox'];
    if (!empty($_POST['website'])) pagina($ok[1], $ok[0]); // robô
    if (!isset($itens[$slug])) pagina('Not found', '<p>This item does not exist.</p>', 404);
    if (strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) pagina('Check the address', '<p>That email address does not look right. Go back and try again.</p>', 422);

    // Limites: por aparelho e por endereço de e-mail. O IP vira um código que muda todo dia e some em 1 h.
    $sal = date('Y-m-d') . $dir;
    foreach (['ip' . ($_SERVER['REMOTE_ADDR'] ?? '') => 8, 'em' . $email => 3] as $quem => $max) {
        $cod = hash('sha256', $sal . $quem);
        $q = $db->prepare('SELECT COUNT(*) FROM tentativas WHERE quem=?');
        $q->execute([$cod]);
        if ((int) $q->fetchColumn() >= $max) pagina('Too many tries', '<p>Please wait an hour and try again.</p>', 429);
        $db->prepare('INSERT INTO tentativas VALUES(?,?)')->execute([$cod, time()]);
    }

    $q = $db->prepare('SELECT token FROM pessoas WHERE slug=? AND email=?');
    $q->execute([$slug, $email]);
    $token = $q->fetchColumn();
    if (!$token) {
        $token = bin2hex(random_bytes(24));
        $db->prepare('INSERT INTO pessoas(token,slug,email,novidades,criado) VALUES(?,?,?,?,?)')->execute([$token, $slug, $email, empty($_POST['novidades']) ? 0 : 1, time()]);
    }
    $i = $itens[$slug];
    $release = ($i['tipo'] ?? '') === 'release';
    $texto = ($release ? "Tap to confirm and we will write to you the day \"{$i['titulo']}\" is out:" : "Tap to confirm and download \"{$i['titulo']}\":")
        . "\n\n{$conf['url']}?c=$token\n\nDidn't ask for this? Ignore this email and your address is deleted in 48 hours.\nDelete my address now: {$conf['url']}?u=$token\n\nRed Fox Records, Berlin\n{$conf['privacidade']}\n";
    if (!enviar($conf, $email, $release ? "Confirm: {$i['titulo']}" : "Your download: {$i['titulo']}", $texto, "{$conf['url']}?u=$token")) {
        pagina('Email not sent', '<p>Something failed on our side. Please try again later.</p>', 502);
    }
    pagina($ok[1], $ok[0]);
}

if ($post && ($acao === 'confirmar' || $acao === 'apagar')) {
    $p = achar($db, (string) ($_POST['t'] ?? ''));
    if ($acao === 'apagar') {
        if ($p) $db->prepare('DELETE FROM pessoas WHERE token=?')->execute([$p['token']]);
        pagina('Deleted', '<p>Your address is gone from this list.</p>');
    }
    if (!$p || !isset($itens[$p['slug']])) pagina('Link expired', '<p>Please ask for a new email on the page.</p>', 410);
    $db->prepare('UPDATE pessoas SET confirmado=COALESCE(confirmado,?) WHERE token=?')->execute([time(), $p['token']]);
    $i = $itens[$p['slug']];
    if (($i['tipo'] ?? '') === 'release') pagina("You're on the list", '<p>We will email you the day "' . h($i['titulo']) . '" is out.</p>');
    $arq = "$dir/arquivos/" . basename((string) ($i['arquivo'] ?? ''));
    if (!is_file($arq)) pagina('File missing', '<p>The file is not here yet. Your spot is saved.</p>', 503);
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($arq));
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($arq)) . '"');
    readfile($arq);
    exit;
}

// Abrir o link do e-mail só mostra um botão: leitores automáticos de e-mail abrem links sozinhos.
if (isset($_GET['c'])) {
    $p = achar($db, (string) $_GET['c']);
    if (!$p || !isset($itens[$p['slug']])) pagina('Link expired', '<p>Please ask for a new email on the page.</p>', 410);
    $release = ($itens[$p['slug']]['tipo'] ?? '') === 'release';
    pagina($itens[$p['slug']]['titulo'], '<p>' . ($release ? 'One tap and you are on the list.' : 'One tap and the download starts.') . '</p>' . botao('confirmar', $p['token'], $release ? 'Confirm' : 'Download'));
}
if (isset($_GET['u'])) {
    pagina('Delete my address?', '<p>You will not hear from us about this again.</p>' . botao('apagar', (string) $_GET['u'], 'Delete'));
}
pagina('Red Fox Records', '<p><a href="../">Go to the site</a></p>', 404);
