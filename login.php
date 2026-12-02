<?php
require __DIR__ . '/lib.php';
same_origin_or_die();
if (!has_admin()) { header('Location: instalar.php'); exit; }

$next = preg_match('/^[a-z]+\.php$/', (string)($_GET['next'] ?? '')) ? $_GET['next'] : '';
$v = viewer();
if ($v) { header('Location: ' . ($next ?: (is_admin($v) ? 'admin.php' : 'app.php'))); exit; }

$err = '';
$openId = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = ($_POST['mode'] ?? 'kid') === 'admin' ? 'admin' : 'kid';
    $db = db();
    $u = null;
    if ($mode === 'admin') {
        $st = $db->prepare("SELECT * FROM users WHERE role = 'admin' AND username = ?");
        $st->execute([trim((string)($_POST['username'] ?? ''))]);
        $u = $st->fetch() ?: null;
        $secret = (string)($_POST['password'] ?? '');
    } else {
        if (!empty($_POST['user_id'])) {
            $u = user_by_id((int)$_POST['user_id']);
            $openId = (int)$_POST['user_id'];
        } else {
            $st = $db->prepare("SELECT * FROM users WHERE role = 'kid' AND nick = ?");
            $st->execute([trim((string)($_POST['nick'] ?? ''))]);
            $u = $st->fetch() ?: null;
        }
        if ($u && $u['role'] !== 'kid') $u = null;
        $secret = (string)($_POST['pin'] ?? '');
    }
    try {
        if ($u && (int)$u['active'] === 1 && check_secret($u, $secret)) {
            start_session_for($u);
            $go = $next ?: (is_admin($u) ? 'admin.php' : 'app.php');
            header('Location: ' . $go);
            exit;
        }
        sleep(1);
        $err = $mode === 'admin' ? 'Usuario o contraseña incorrectos.' : 'Ese apodo o PIN no es correcto. Probá de nuevo.';
    } catch (RuntimeException $e) {
        $err = 'Demasiados intentos. Esperá unos minutos y probá de nuevo.';
    }
}

$kids = [];
if (site_public()) {
    $kids = db()->query("SELECT id, nick, emoji, color FROM users WHERE role = 'kid' AND active = 1 AND visible = 1 ORDER BY nick")->fetchAll();
}

page_head('Entrar');
?>
<header class="top">
    <h1>🐟 <?= h(site_title()) ?></h1>
    <a class="btn ghost small" href="index.php">← Inicio</a>
</header>
<main class="narrow">
    <?php if ($err): ?><p class="err bigerr"><?= h($err) ?></p><?php endif; ?>

    <?php if ($kids): ?>
        <h2 class="sec">¿Quién sos? Tocá tu cara</h2>
        <section class="grid kids">
        <?php foreach ($kids as $k): ?>
            <button type="button" class="kidcard" data-id="<?= (int)$k['id'] ?>" data-nick="<?= h($k['nick']) ?>">
                <?= avatar($k, 'lg') ?>
                <span class="nick"><?= h($k['nick']) ?></span>
            </button>
        <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <details class="box" <?= !$kids || ($err && !$openId && ($_POST['mode'] ?? '') !== 'admin') ? 'open' : '' ?>>
        <summary><?= $kids ? '¿No ves tu cara? Entrá con tu apodo' : 'Entrá con tu apodo' ?></summary>
        <form method="post">
            <input type="hidden" name="mode" value="kid">
            <label class="lbl" for="nick">Tu apodo</label>
            <input type="text" id="nick" name="nick" autocomplete="off">
            <label class="lbl" for="pin1">Tu PIN</label>
            <input type="password" id="pin1" name="pin" inputmode="numeric" pattern="[0-9]*" autocomplete="off">
            <button class="btn">Entrar</button>
        </form>
    </details>

    <details class="box" <?= ($_POST['mode'] ?? '') === 'admin' ? 'open' : '' ?>>
        <summary>Soy administrador</summary>
        <form method="post">
            <input type="hidden" name="mode" value="admin">
            <label class="lbl" for="un">Usuario</label>
            <input type="text" id="un" name="username" autocomplete="username">
            <label class="lbl" for="pw">Contraseña</label>
            <input type="password" id="pw" name="password" autocomplete="current-password">
            <button class="btn sea">Entrar</button>
        </form>
    </details>
</main>
<?= site_footer() ?>

<!-- teclado de números para el PIN -->
<dialog id="padDlg">
    <form method="post" id="padForm">
        <input type="hidden" name="mode" value="kid">
        <input type="hidden" name="user_id" id="padUser">
        <input type="hidden" name="pin" id="padPin">
        <h2 id="padNick" class="padname"></h2>
        <p class="err" id="padErr" hidden><?= h($err) ?></p>
        <div class="dots" id="padDots" aria-live="polite"></div>
        <div class="pad">
            <?php foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9'] as $d): ?>
                <button type="button" class="key" data-k="<?= $d ?>"><?= $d ?></button>
            <?php endforeach; ?>
            <button type="button" class="key alt" data-k="back" aria-label="Borrar">⌫</button>
            <button type="button" class="key" data-k="0">0</button>
            <button type="button" class="key ok" data-k="ok" aria-label="Entrar">✔</button>
        </div>
        <button type="button" class="btn ghost small" id="padClose">Cancelar</button>
    </form>
</dialog>

<script>
(() => {
    const dlg = document.getElementById('padDlg');
    let pin = '';
    const dots = () => { document.getElementById('padDots').textContent = pin ? '●'.repeat(pin.length) : '· · · ·'; };
    function open(id, nick, showErr) {
        pin = ''; dots();
        document.getElementById('padUser').value = id;
        document.getElementById('padNick').textContent = nick;
        document.getElementById('padErr').hidden = !showErr;
        dlg.showModal();
    }
    document.querySelectorAll('.kidcard').forEach(b => b.addEventListener('click', () => open(b.dataset.id, b.dataset.nick, false)));
    dlg.querySelectorAll('.key').forEach(k => k.addEventListener('click', () => {
        const v = k.dataset.k;
        if (v === 'back') pin = pin.slice(0, -1);
        else if (v === 'ok') {
            if (pin.length >= 4) { document.getElementById('padPin').value = pin; document.getElementById('padForm').submit(); }
            return;
        } else if (pin.length < 6) pin += v;
        dots();
    }));
    document.getElementById('padClose').addEventListener('click', () => dlg.close());
    <?php if ($openId && $err): ?>
    const kid = document.querySelector('.kidcard[data-id="<?= $openId ?>"]');
    if (kid) open(kid.dataset.id, kid.dataset.nick, true);
    <?php endif; ?>
})();
</script>
</body>
</html>
