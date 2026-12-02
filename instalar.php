<?php
// Crea el primer administrador. Solo funciona mientras NO exista ningún admin
// y pide la clave de instalación que está en config.php (línea 'password').
require __DIR__ . '/lib.php';
same_origin_or_die();
if (has_admin()) { header('Location: login.php'); exit; }

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $key  = (string)($_POST['key'] ?? '');
    $user = trim((string)($_POST['username'] ?? ''));
    $p1   = (string)($_POST['p1'] ?? '');
    $p2   = (string)($_POST['p2'] ?? '');
    if (!hash_equals((string)cfg()['password'], $key)) {
        sleep(1);
        $err = 'Esa no es la clave de instalación.';
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $user)) {
        $err = 'El usuario tiene que tener de 3 a 40 letras, números, punto, guion o guion bajo.';
    } elseif (strlen($p1) < 8) {
        $err = 'La contraseña tiene que tener al menos 8 caracteres.';
    } elseif ($p1 !== $p2) {
        $err = 'Las dos contraseñas no coinciden.';
    } else {
        $db = db();
        $db->prepare("INSERT INTO users (role, username, nick, emoji, color, pass_hash, visible, created_at) VALUES ('admin', ?, ?, '⚙️', '#90a4ae', ?, 0, ?)")
           ->execute([$user, $user, password_hash($p1, PASSWORD_DEFAULT), gmdate('c')]);
        $admin = user_by_id((int)$db->lastInsertId());
        start_session_for($admin);
        set_flash('Listo, ya sos administrador. Ahora creá a los chicos en la sección «Chicos».');
        header('Location: admin.php');
        exit;
    }
}

page_head('Instalación', ['body' => 'center']);
?>
<form method="post" class="login">
    <div class="logo">🐟</div>
    <h1>Primera vez: creá al administrador</h1>
    <p class="count">Se hace una sola vez. Después los chicos se crean desde el panel.</p>
    <?php if ($err): ?><p class="err"><?= h($err) ?></p><?php endif; ?>
    <label class="lbl" for="key">Clave de instalación (está en config.php)</label>
    <input type="password" id="key" name="key" required autocomplete="off">
    <label class="lbl" for="username">Usuario del administrador</label>
    <input type="text" id="username" name="username" required autocomplete="username" value="<?= h((string)($_POST['username'] ?? '')) ?>">
    <label class="lbl" for="p1">Contraseña (8 o más caracteres)</label>
    <input type="password" id="p1" name="p1" required autocomplete="new-password">
    <label class="lbl" for="p2">Repetí la contraseña</label>
    <input type="password" id="p2" name="p2" required autocomplete="new-password">
    <button class="btn">Crear administrador</button>
</form>
</body>
</html>
