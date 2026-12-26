<?php
/* Red Fox e Rigo Nandes · download gate e aviso de lançamento (um sistema, duas marcas).
   Fluxo: formulário -> e-mail de confirmação -> botão na página -> arquivo liberado (download) ou nome na lista (release).
   Nada de seguir playlist em troca: Spotify, SubmitHub e Groover proíbem isso.
   No dia do lançamento, no servidor: php gate.php avisar <slug> <link>          (só conta quantos)
                                      php gate.php avisar <slug> <link> --enviar (manda, uma vez por pessoa)
   Dados ficam fora da pasta pública: ~/redfox-dados (itens.json, config.json, arquivos/, gate.sqlite). */
declare(strict_types=1);

const TTL_CONFIRMAR = 172800; // 48 h
$dir = getenv('RF_DADOS') ?: '/home/' . get_current_user() . '/redfox-dados';
$cli = PHP_SAPI === 'cli';

const MARCAS = [
    'redfox' => ['nome' => 'Red Fox Records', 'lang' => 'en', 'fundo' => '#0E0E0E', 'cor' => '#FF5A1F', 'letra' => '#0E0E0E'],
    'rigo' => ['nome' => 'Rigo Nandes', 'lang' => 'pt', 'fundo' => '#0F0E0C', 'cor' => '#E63B2E', 'letra' => '#FFFFFF'],
];
const TEXTOS = [
    'en' => [
        'fechado' => ['Not open yet', 'This page is not active yet. Please come back soon.'],
        'veja' => ['Check your inbox', 'If the address is right, an email from %s is on its way. Tap the link in it within 48 hours.'],
        'nao_existe' => ['Not found', 'This item does not exist.'],
        'email_ruim' => ['Check the address', 'That email address does not look right. Go back and try again.'],
        'demais' => ['Too many tries', 'Please wait an hour and try again.'],
        'nao_saiu' => ['Email not sent', 'Something failed on our side. Please try again later.'],
        'apagado' => ['Deleted', 'Your address is gone from this list.'],
        'vencido' => ['Link expired', 'Please ask for a new email on the page.'],
        'na_lista' => ["You're on the list", 'We will email you the day "%s" is out.'],
        'sem_arquivo' => ['File missing', 'The file is not here yet. Your spot is saved.'],
        'apagar' => ['Delete my address?', 'You will not hear from us about this again.'],
        'toque_lista' => 'One tap and you are on the list.', 'toque_baixar' => 'One tap and the download starts.',
        'b_confirmar' => 'Confirm', 'b_baixar' => 'Download', 'b_apagar' => 'Delete', 'site' => 'Go to the site',
        'm_lista' => ['Confirm: %s', 'Tap to confirm and we will write to you the day "%s" is out:'],
        'm_baixar' => ['Your download: %s', 'Tap to confirm and download "%s":'],
        'm_saiu' => ['Out now: %s', '"%s" is out. Listen here:'],
        'm_engano' => "Didn't ask for this? Ignore this email and your address is deleted in 48 hours.", 'm_apagar' => 'Delete my address now:',
    ],
    'pt' => [
        'fechado' => ['Ainda não abriu', 'Esta página ainda não está ativa. Volte daqui a pouco.'],
        'veja' => ['Olhe seu e-mail', 'Se o endereço estiver certo, um e-mail de %s está a caminho. Toque no link dele em até 48 horas.'],
        'nao_existe' => ['Não encontrado', 'Este item não existe.'],
        'email_ruim' => ['Confira o endereço', 'Esse e-mail não parece certo. Volte e tente de novo.'],
        'demais' => ['Muitas tentativas', 'Espere uma hora e tente de novo.'],
        'nao_saiu' => ['O e-mail não saiu', 'Algo falhou do nosso lado. Tente de novo mais tarde.'],
        'apagado' => ['Apagado', 'Seu e-mail saiu desta lista.'],
        'vencido' => ['Link vencido', 'Peça um novo e-mail na página.'],
        'na_lista' => ['Você está na lista', 'Você recebe um e-mail no dia em que "%s" sair.'],
        'sem_arquivo' => ['Falta o arquivo', 'O arquivo ainda não está aqui. Seu lugar está guardado.'],
        'apagar' => ['Apagar meu e-mail?', 'Você não recebe mais nada sobre isto.'],
        'toque_lista' => 'Um toque e você entra na lista.', 'toque_baixar' => 'Um toque e o download começa.',
        'b_confirmar' => 'Confirmar', 'b_baixar' => 'Baixar', 'b_apagar' => 'Apagar', 'site' => 'Ir para o site',
        'm_lista' => ['Confirme: %s', 'Toque para confirmar e receber um aviso no dia em que "%s" sair:'],
        'm_baixar' => ['Seu download: %s', 'Toque para confirmar e baixar "%s":'],
        'm_saiu' => ['Saiu: %s', '"%s" saiu. Ouça aqui:'],
        'm_engano' => 'Não pediu isto? Ignore este e-mail e seu endereço é apagado em 48 horas.', 'm_apagar' => 'Apagar meu e-mail agora:',
    ],
];
$marca = 'redfox';

if (!$cli) header('Content-Type: text/html; charset=utf-8');
if (!$cli) header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function t(string $chave): string|array {
    return TEXTOS[MARCAS[$GLOBALS['marca']]['lang']][$chave];
}

/** Página pronta de TEXTOS: título e frase; %s na frase recebe $valor. */
function aviso(string $chave, int $codigo = 200, string $valor = ''): never {
    [$titulo, $frase] = t($chave);
    pagina($titulo, '<p>' . h(sprintf($frase, $valor)) . '</p>', $codigo);
}

function pagina(string $titulo, string $corpo, int $codigo = 200): never {
    $m = MARCAS[$GLOBALS['marca']];
    http_response_code($codigo);
    echo '<!DOCTYPE html><html lang="' . $m['lang'] . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . h("$titulo · {$m['nome']}") . '</title><style>
body{background:' . $m['fundo'] . ';color:#F3EBDD;font:1rem/1.5 system-ui,sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;margin:0;padding:1.5rem;box-sizing:border-box;text-align:center}
main{max-width:380px;width:100%}h1{font-size:1.7rem;line-height:1.2}p{color:#C9C0B2}a{color:#F3EBDD}
button{width:100%;min-height:52px;border:0;border-radius:999px;background:' . $m['cor'] . ';color:' . $m['letra'] . ';font:700 1.08rem system-ui,sans-serif;cursor:pointer}</style></head><body><main><h1>' . h($titulo) . '</h1>' . $corpo . '</main></body></html>';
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

/** Passa a falar com a marca do item. Sem remetente e endereço configurados, a marca está fechada. */
function usarMarca(array $item): array {
    $m = $item['marca'] ?? 'redfox';
    if (isset(MARCAS[$m])) $GLOBALS['marca'] = $m;
    $c = $GLOBALS['conf'][$m] ?? [];
    if (!isset(MARCAS[$m]) || empty($c['remetente']) || empty($c['url']) || empty($c['privacidade'])) {
        if ($GLOBALS['cli']) exit("Falta configurar a marca '$m' em config.json.\n");
        aviso('fechado', 503);
    }
    return $c;
}

// Antes de saber o item, a marca vem do endereço aberto.
if (str_starts_with((string) ($_SERVER['HTTP_HOST'] ?? ''), 'rigonandes.')) $marca = 'rigo';
if (!$itens || !$conf) {
    if ($cli) exit("Faltam itens.json e config.json em $dir.\n");
    aviso('fechado', 503);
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
    $msg = "From: " . MARCAS[$GLOBALS['marca']]['nome'] . " <{$conf['remetente']}>\nTo: <$para>\nSubject: =?UTF-8?B?" . base64_encode($assunto) . "?=\n"
        . "MIME-Version: 1.0\nContent-Type: text/plain; charset=UTF-8\nContent-Transfer-Encoding: base64\n"
        . "List-Unsubscribe: <$sair>\nDate: " . date('r') . "\n\n" . chunk_split(base64_encode($texto), 76, "\n");
    $p = popen((getenv('RF_SENDMAIL') ?: '/usr/sbin/sendmail') . ' -t -i -f ' . escapeshellarg($conf['remetente']), 'w');
    if (!$p) return false;
    fwrite($p, $msg);
    return pclose($p) === 0;
}

if ($cli) {
    [, $cmd, $slug, $link] = array_pad($argv, 4, '');
    if ($cmd !== 'avisar' || ($itens[$slug]['tipo'] ?? '') !== 'release' || !str_starts_with($link, 'https://')) {
        exit("Uso: php gate.php avisar <slug de lancamento> <link https> [--enviar]\n");
    }
    $c = usarMarca($itens[$slug]);
    $q = $db->prepare('SELECT * FROM pessoas WHERE slug=? AND confirmado IS NOT NULL AND avisado IS NULL');
    $q->execute([$slug]);
    $lista = $q->fetchAll();
    if (!in_array('--enviar', $argv, true)) exit(count($lista) . " pessoa(s) para avisar. Nada foi enviado; use --enviar.\n");
    [$assunto, $frase] = t('m_saiu');
    $foi = 0;
    foreach ($lista as $p) {
        $sair = "{$c['url']}?u={$p['token']}";
        $texto = sprintf($frase, $itens[$slug]['titulo']) . "\n\n$link\n\n" . t('m_apagar') . " $sair\n\n" . MARCAS[$marca]['nome'] . "\n{$c['privacidade']}\n";
        if (!enviar($c, $p['email'], sprintf($assunto, $itens[$slug]['titulo']), $texto, $sair)) continue;
        $db->prepare('UPDATE pessoas SET avisado=? WHERE token=?')->execute([time(), $p['token']]);
        $foi++;
    }
    exit("$foi de " . count($lista) . " avisada(s).\n");
}

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$acao = (string) ($_POST['acao'] ?? '');

if ($post && $acao === 'pedir') {
    $slug = (string) ($_POST['slug'] ?? '');
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!isset($itens[$slug])) aviso('nao_existe', 404);
    $i = $itens[$slug];
    $c = usarMarca($i);
    $nome = MARCAS[$marca]['nome'];
    if (!empty($_POST['website'])) aviso('veja', 200, $nome); // robô
    if (strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) aviso('email_ruim', 422);

    // Limites: por aparelho e por endereço de e-mail. O IP vira um código que muda todo dia e some em 1 h.
    $sal = date('Y-m-d') . $dir;
    foreach (['ip' . ($_SERVER['REMOTE_ADDR'] ?? '') => 8, 'em' . $email => 3] as $quem => $max) {
        $cod = hash('sha256', $sal . $quem);
        $q = $db->prepare('SELECT COUNT(*) FROM tentativas WHERE quem=?');
        $q->execute([$cod]);
        if ((int) $q->fetchColumn() >= $max) aviso('demais', 429);
        $db->prepare('INSERT INTO tentativas VALUES(?,?)')->execute([$cod, time()]);
    }

    $q = $db->prepare('SELECT token FROM pessoas WHERE slug=? AND email=?');
    $q->execute([$slug, $email]);
    $token = $q->fetchColumn();
    if (!$token) {
        $token = bin2hex(random_bytes(24));
        $db->prepare('INSERT INTO pessoas(token,slug,email,novidades,criado) VALUES(?,?,?,?,?)')->execute([$token, $slug, $email, empty($_POST['novidades']) ? 0 : 1, time()]);
    }
    [$assunto, $frase] = t(($i['tipo'] ?? '') === 'release' ? 'm_lista' : 'm_baixar');
    $texto = sprintf($frase, $i['titulo']) . "\n\n{$c['url']}?c=$token\n\n" . t('m_engano') . "\n" . t('m_apagar') . " {$c['url']}?u=$token\n\n$nome\n{$c['privacidade']}\n";
    if (!enviar($c, $email, sprintf($assunto, $i['titulo']), $texto, "{$c['url']}?u=$token")) aviso('nao_saiu', 502);
    aviso('veja', 200, $nome);
}

if ($post && ($acao === 'confirmar' || $acao === 'apagar')) {
    $p = achar($db, (string) ($_POST['t'] ?? ''));
    $i = $p ? ($itens[$p['slug']] ?? null) : null;
    if ($i) $marca = isset(MARCAS[$i['marca'] ?? '']) ? $i['marca'] : 'redfox';
    if ($acao === 'apagar') {
        if ($p) $db->prepare('DELETE FROM pessoas WHERE token=?')->execute([$p['token']]);
        aviso('apagado');
    }
    if (!$i) aviso('vencido', 410);
    $db->prepare('UPDATE pessoas SET confirmado=COALESCE(confirmado,?) WHERE token=?')->execute([time(), $p['token']]);
    if (($i['tipo'] ?? '') === 'release') aviso('na_lista', 200, $i['titulo']);
    $arq = "$dir/arquivos/" . basename((string) ($i['arquivo'] ?? ''));
    if (!is_file($arq)) aviso('sem_arquivo', 503);
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($arq));
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($arq)) . '"');
    readfile($arq);
    exit;
}

// Abrir o link do e-mail só mostra um botão: leitores automáticos de e-mail abrem links sozinhos.
if (isset($_GET['c'])) {
    $p = achar($db, (string) $_GET['c']);
    $i = $p ? ($itens[$p['slug']] ?? null) : null;
    if (!$i) aviso('vencido', 410);
    usarMarca($i);
    $release = ($i['tipo'] ?? '') === 'release';
    pagina($i['titulo'], '<p>' . h(t($release ? 'toque_lista' : 'toque_baixar')) . '</p>' . botao('confirmar', $p['token'], t($release ? 'b_confirmar' : 'b_baixar')));
}
if (isset($_GET['u'])) {
    [$titulo, $frase] = t('apagar');
    pagina($titulo, '<p>' . h($frase) . '</p>' . botao('apagar', (string) $_GET['u'], t('b_apagar')));
}
pagina(MARCAS[$marca]['nome'], '<p><a href="../">' . h(t('site')) . '</a></p>', 404);
