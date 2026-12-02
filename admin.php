<?php
// Panel del administrador: chicos, colecciones, ajustes y papelera.
require __DIR__ . '/lib.php';
if (!has_admin()) { header('Location: instalar.php'); exit; }
$v = viewer();
if (!is_admin($v)) { header('Location: login.php?next=admin.php'); exit; }
same_origin_or_die();
$db = db();

function pin_or_random(string $p): string {
    $p = trim($p);
    if ($p === '') return str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    if (!preg_match('/^\d{4,6}$/', $p)) throw new RuntimeException('El PIN tiene que tener de 4 a 6 números.');
    return $p;
}
function pick_emoji(string $e): string { return in_array($e, AVATAR_EMOJIS, true) ? $e : AVATAR_EMOJIS[0]; }
function pick_color(string $c): string { return in_array($c, AVATAR_COLORS, true) ? $c : AVATAR_COLORS[1]; }
function clean(string $s, int $max): string { return mb_substr(trim($s), 0, $max); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    $anchor = '';
    try {
        switch ($act) {
            case 'settings':
                set_setting('title', clean((string)($_POST['title'] ?? ''), 60));
                set_setting('public', isset($_POST['public']) ? '1' : '0');
                set_flash(write_manifest() ? 'Ajustes guardados.' : '⚠️ Ajustes guardados, pero no se pudo actualizar el nombre de la app instalable (manifest.txt no se puede escribir).');
                $anchor = '#ajustes';
                break;

            case 'password':
                $p1 = (string)($_POST['p1'] ?? '');
                if (!password_verify((string)($_POST['current'] ?? ''), (string)$v['pass_hash'])) throw new RuntimeException('La contraseña actual no es correcta.');
                if (strlen($p1) < 8) throw new RuntimeException('La contraseña nueva tiene que tener al menos 8 caracteres.');
                if ($p1 !== (string)($_POST['p2'] ?? '')) throw new RuntimeException('Las dos contraseñas nuevas no coinciden.');
                $db->prepare('UPDATE users SET pass_hash = ?, sv = sv + 1 WHERE id = ?')->execute([password_hash($p1, PASSWORD_DEFAULT), $v['id']]);
                start_session_for(user_by_id((int)$v['id']));
                set_flash('Contraseña cambiada.');
                $anchor = '#ajustes';
                break;

            case 'kid_add':
                $nick = clean((string)($_POST['nick'] ?? ''), 40);
                if ($nick === '') throw new RuntimeException('Falta el apodo.');
                $pin = pin_or_random((string)($_POST['pin'] ?? ''));
                try {
                    $db->prepare("INSERT INTO users (role, nick, emoji, color, pass_hash, visible, created_at) VALUES ('kid', ?, ?, ?, ?, 1, ?)")
                       ->execute([$nick, pick_emoji((string)($_POST['emoji'] ?? '')), pick_color((string)($_POST['color'] ?? '')), password_hash($pin, PASSWORD_DEFAULT), gmdate('c')]);
                } catch (PDOException $e) {
                    throw new RuntimeException('Ya hay alguien con ese apodo.');
                }
                $id = (int)$db->lastInsertId();
                new_collection($id, clean((string)($_POST['cname'] ?? ''), 80) ?: 'Mis cosas', pick_emoji((string)($_POST['emoji'] ?? '')), clean((string)($_POST['cnoun'] ?? ''), 40) ?: 'cosa');
                set_flash("Listo: $nick ya existe. Su PIN es $pin. Anotalo ahora: no se vuelve a mostrar (si se pierde, se cambia).");
                $anchor = '#kid' . $id;
                break;

            case 'kid_save':
                $id = (int)($_POST['id'] ?? 0);
                $nick = clean((string)($_POST['nick'] ?? ''), 40);
                if ($nick === '') throw new RuntimeException('Falta el apodo.');
                try {
                    $db->prepare("UPDATE users SET nick = ?, emoji = ?, color = ?, visible = ?, active = ? WHERE id = ? AND role = 'kid'")
                       ->execute([$nick, pick_emoji((string)($_POST['emoji'] ?? '')), pick_color((string)($_POST['color'] ?? '')),
                                  isset($_POST['visible']) ? 1 : 0, isset($_POST['active']) ? 1 : 0, $id]);
                } catch (PDOException $e) {
                    throw new RuntimeException('Ya hay alguien con ese apodo.');
                }
                set_flash('Guardado.');
                $anchor = '#kid' . $id;
                break;

            case 'kid_pin':
                $id = (int)($_POST['id'] ?? 0);
                $pin = pin_or_random((string)($_POST['pin'] ?? ''));
                $db->prepare("UPDATE users SET pass_hash = ?, fails = 0, locked_until = 0, sv = sv + 1 WHERE id = ? AND role = 'kid'")
                   ->execute([password_hash($pin, PASSWORD_DEFAULT), $id]);
                set_flash("Nuevo PIN: $pin. Anotalo ahora: no se vuelve a mostrar. Se cerró su sesión en todos los dispositivos.");
                $anchor = '#kid' . $id;
                break;

            case 'kid_logout':
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("UPDATE users SET sv = sv + 1 WHERE id = ? AND role = 'kid'")->execute([$id]);
                set_flash('Se cerró su sesión en todos los dispositivos.');
                $anchor = '#kid' . $id;
                break;

            case 'col_add':
                $id = (int)($_POST['user_id'] ?? 0);
                $name = clean((string)($_POST['name'] ?? ''), 80);
                if ($name === '') throw new RuntimeException('Falta el nombre de la colección.');
                new_collection($id, $name, clean((string)($_POST['icon'] ?? ''), 8) ?: '⭐', clean((string)($_POST['noun'] ?? ''), 40) ?: 'cosa');
                set_flash('Colección creada.');
                $anchor = '#kid' . $id;
                break;

            case 'col_save':
                $cid = (int)($_POST['id'] ?? 0);
                $name = clean((string)($_POST['name'] ?? ''), 80);
                if ($name === '') throw new RuntimeException('Falta el nombre de la colección.');
                $db->prepare('UPDATE collections SET name = ?, icon = ?, noun = ? WHERE id = ?')
                   ->execute([$name, clean((string)($_POST['icon'] ?? ''), 8) ?: '⭐', clean((string)($_POST['noun'] ?? ''), 40) ?: 'cosa', $cid]);
                $row = $db->prepare('SELECT user_id FROM collections WHERE id = ?');
                $row->execute([$cid]);
                set_flash('Colección guardada.');
                $anchor = '#kid' . (int)$row->fetchColumn();
                break;

            case 'restore':
                $db->prepare('UPDATE items SET deleted_at = NULL WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
                set_flash('Devuelto.');
                $anchor = '#papelera';
                break;

            case 'story_restore':
                $db->prepare('UPDATE stories SET deleted_at = NULL WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
                set_flash('Cuento devuelto.');
                $anchor = '#papelera';
                break;

            case 'story_purge':
                $sid = (int)($_POST['id'] ?? 0);
                $st = $db->prepare('SELECT id FROM stories WHERE id = ? AND deleted_at IS NOT NULL');
                $st->execute([$sid]);
                if ($st->fetch()) {
                    $db->prepare('DELETE FROM panels WHERE story_id = ?')->execute([$sid]);
                    $db->prepare('DELETE FROM stories WHERE id = ?')->execute([$sid]);
                    set_flash('Cuento borrado para siempre.');
                } else {
                    set_flash('⚠️ Ese cuento no está en la papelera, así que no se borró.');
                }
                $anchor = '#papelera';
                break;

            case 'purge':
                $st = $db->prepare('SELECT id, file FROM items WHERE id = ? AND deleted_at IS NOT NULL');
                $st->execute([(int)($_POST['id'] ?? 0)]);
                if ($it = $st->fetch()) {
                    drop_photo($it['file']);
                    $db->prepare('DELETE FROM items WHERE id = ?')->execute([$it['id']]);
                    set_flash('Borrado para siempre.');
                } else {
                    set_flash('⚠️ Eso no está en la papelera, así que no se borró.');
                }
                $anchor = '#papelera';
                break;
        }
    } catch (RuntimeException $e) {
        set_flash('⚠️ ' . $e->getMessage());
    }
    header('Location: admin.php' . $anchor);
    exit;
}

$flash = get_flash();
$kids = $db->query("SELECT u.*, (SELECT COUNT(*) FROM items i WHERE i.user_id = u.id AND i.deleted_at IS NULL) AS n
                    FROM users u WHERE u.role = 'kid' ORDER BY u.nick")->fetchAll();
$trash = $db->query("SELECT i.id, i.title, i.file, i.deleted_at, u.nick FROM items i JOIN users u ON u.id = i.user_id
                     WHERE i.deleted_at IS NOT NULL ORDER BY i.deleted_at DESC")->fetchAll();

$trashStories = $db->query("SELECT s.id, s.title, s.deleted_at, u.nick, (SELECT COUNT(*) FROM panels p WHERE p.story_id = s.id) AS n
                            FROM stories s JOIN users u ON u.id = s.user_id WHERE s.deleted_at IS NOT NULL ORDER BY s.deleted_at DESC")->fetchAll();

function emoji_picker(string $name, string $sel): string {
    $o = '<div class="opts pick">';
    foreach (AVATAR_EMOJIS as $e) {
        $o .= '<label class="pickopt"><input type="radio" name="' . $name . '" value="' . h($e) . '"' . ($e === $sel ? ' checked' : '') . '><span>' . h($e) . '</span></label>';
    }
    return $o . '</div>';
}
function color_picker(string $name, string $sel): string {
    $o = '<div class="opts pick">';
    foreach (AVATAR_COLORS as $c) {
        $o .= '<label class="pickopt"><input type="radio" name="' . $name . '" value="' . h($c) . '"' . ($c === $sel ? ' checked' : '') . '><span class="swatchpick" style="background:' . h($c) . '"></span></label>';
    }
    return $o . '</div>';
}

page_head('Administración · ' . site_title());
?>
<header class="top">
    <h1>⚙️ Administración</h1>
    <div class="row" style="margin:0"><a class="btn ghost small" href="index.php">Ver el sitio</a> <a class="btn ghost small" href="logout.php">Salir</a></div>
</header>
<main class="narrow wide">
<?php if ($flash): ?><p class="flash"><?= h($flash) ?></p><?php endif; ?>

<h2 class="sec" id="chicos">Chicos</h2>
<?php foreach ($kids as $k):
    $cs = $db->prepare('SELECT * FROM collections WHERE user_id = ? ORDER BY pos, id');
    $cs->execute([$k['id']]);
    $cols = $cs->fetchAll();
?>
    <details class="box kid" id="kid<?= (int)$k['id'] ?>">
        <summary>
            <?= avatar($k, 'mid') ?>
            <b><?= h($k['nick']) ?></b>
            <span class="count"><?= (int)$k['n'] ?> cosas</span>
            <?php if (!(int)$k['visible']): ?><span class="badge">oculto</span><?php endif; ?>
            <?php if (!(int)$k['active']): ?><span class="badge off">desactivado</span><?php endif; ?>
        </summary>

        <form method="post" class="stack">
            <input type="hidden" name="action" value="kid_save"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
            <label class="lbl">Apodo (es lo único que se muestra; usá apodos, no nombres reales)</label>
            <input type="text" name="nick" value="<?= h($k['nick']) ?>" maxlength="40" required>
            <label class="lbl">Avatar</label><?= emoji_picker('emoji', $k['emoji']) ?>
            <label class="lbl">Color</label><?= color_picker('color', $k['color']) ?>
            <label class="chk"><input type="checkbox" name="visible" <?= (int)$k['visible'] ? 'checked' : '' ?>> Se ve en el sitio público</label>
            <label class="chk"><input type="checkbox" name="active" <?= (int)$k['active'] ? 'checked' : '' ?>> Activo (puede entrar)</label>
            <button class="btn small">Guardar</button>
        </form>

        <div class="row">
            <a class="btn sea small" href="app.php?u=<?= (int)$k['id'] ?>">✏️ Editar sus cosas</a>
            <a class="btn ghost small" href="kid.php?u=<?= (int)$k['id'] ?>">Ver su página</a>
        </div>

        <h3 class="sub">PIN y sesiones</h3>
        <form method="post" class="row">
            <input type="hidden" name="action" value="kid_pin"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
            <input type="text" name="pin" inputmode="numeric" pattern="[0-9]{4,6}" placeholder="Nuevo PIN (vacío = al azar)" autocomplete="off">
            <button class="btn small">Cambiar PIN</button>
        </form>
        <form method="post" class="row">
            <input type="hidden" name="action" value="kid_logout"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
            <button class="btn ghost small">Cerrar su sesión en todos los dispositivos</button>
        </form>

        <h3 class="sub">Colecciones</h3>
        <?php foreach ($cols as $c): ?>
            <form method="post" class="row colrow">
                <input type="hidden" name="action" value="col_save"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <input type="text" name="icon" value="<?= h($c['icon']) ?>" maxlength="8" class="ico" aria-label="Ícono">
                <input type="text" name="name" value="<?= h($c['name']) ?>" maxlength="80" aria-label="Nombre" placeholder="Nombre (ej: Pescaditos)">
                <input type="text" name="noun" value="<?= h($c['noun']) ?>" maxlength="40" aria-label="Cómo se llama cada cosa" placeholder="Cada cosa es un… (ej: pez)">
                <button class="btn small">Guardar</button>
            </form>
        <?php endforeach; ?>
        <form method="post" class="row colrow">
            <input type="hidden" name="action" value="col_add"><input type="hidden" name="user_id" value="<?= (int)$k['id'] ?>">
            <input type="text" name="icon" placeholder="🚗" maxlength="8" class="ico" aria-label="Ícono">
            <input type="text" name="name" placeholder="Nueva colección (ej: Autitos)" maxlength="80" required>
            <input type="text" name="noun" placeholder="Cada cosa es un… (ej: auto)" maxlength="40">
            <button class="btn sea small">Agregar</button>
        </form>
    </details>
<?php endforeach; ?>

<details class="box" id="nuevo" <?= $kids ? '' : 'open' ?>>
    <summary><b>➕ Agregar un chico</b></summary>
    <form method="post" class="stack">
        <input type="hidden" name="action" value="kid_add">
        <label class="lbl">Apodo (no uses nombres reales)</label>
        <input type="text" name="nick" maxlength="40" required>
        <label class="lbl">Avatar</label><?= emoji_picker('emoji', AVATAR_EMOJIS[0]) ?>
        <label class="lbl">Color</label><?= color_picker('color', AVATAR_COLORS[1]) ?>
        <label class="lbl">PIN de 4 a 6 números (vacío = se elige uno al azar y te lo muestro)</label>
        <input type="text" name="pin" inputmode="numeric" pattern="[0-9]{4,6}" autocomplete="off">
        <label class="lbl">Su primera colección</label>
        <div class="row colrow">
            <input type="text" name="cname" placeholder="Nombre (ej: Pescaditos)" maxlength="80">
            <input type="text" name="cnoun" placeholder="Cada cosa es un… (ej: pez)" maxlength="40">
        </div>
        <button class="btn">Crear chico</button>
    </form>
</details>

<h2 class="sec" id="ajustes">Ajustes del sitio</h2>
<form method="post" class="box stack">
    <input type="hidden" name="action" value="settings">
    <label class="lbl">Título del sitio</label>
    <input type="text" name="title" value="<?= h(site_title()) ?>" maxlength="60">
    <label class="chk"><input type="checkbox" name="public" <?= site_public() ? 'checked' : '' ?>> Sitio abierto: cualquiera puede ver las colecciones sin entrar</label>
    <p class="count">Si lo apagás, solo ven el sitio los chicos y administradores que entraron.</p>
    <button class="btn small">Guardar ajustes</button>
</form>
<form method="post" class="box stack">
    <input type="hidden" name="action" value="password">
    <label class="lbl">Cambiar mi contraseña de administrador</label>
    <input type="password" name="current" placeholder="Contraseña actual" autocomplete="current-password" required>
    <input type="password" name="p1" placeholder="Nueva (8 o más caracteres)" autocomplete="new-password" required>
    <input type="password" name="p2" placeholder="Repetir la nueva" autocomplete="new-password" required>
    <button class="btn small">Cambiar contraseña</button>
</form>

<h2 class="sec" id="papelera">Papelera</h2>
<?php if (!$trash && !$trashStories): ?>
    <p class="count">La papelera está vacía.</p>
<?php endif; ?>
<?php if ($trashStories): ?>
    <h3 class="sub">Cuentos</h3>
    <?php foreach ($trashStories as $t): ?>
        <div class="box row" style="justify-content:space-between">
            <span>📖 <b><?= h($t['title'] ?: 'Sin título') ?></b> <span class="count">de <?= h($t['nick']) ?> · <?= (int)$t['n'] ?> viñetas</span></span>
            <span class="row" style="margin:0">
                <form method="post"><input type="hidden" name="action" value="story_restore"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn sea small">Devolver</button></form>
                <form method="post" onsubmit="return confirm('¿Borrar el cuento para siempre? No se puede deshacer.')"><input type="hidden" name="action" value="story_purge"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn danger small">Borrar</button></form>
            </span>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php if ($trash): ?>
    <h3 class="sub">Fotos</h3><?php endif; ?>
<?php if ($trash): ?>
    <section class="grid">
    <?php foreach ($trash as $t): ?>
        <div class="card">
            <img loading="lazy" src="img.php?f=<?= h($t['file']) ?>&t=1" alt="">
            <div class="t"><?= h($t['title'] ?: 'sin nombre') ?><br><span class="count">de <?= h($t['nick']) ?></span></div>
            <div class="row" style="padding:0 12px 14px;margin:0">
                <form method="post"><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn sea small">Devolver</button></form>
                <form method="post" onsubmit="return confirm('¿Borrar para siempre? No se puede deshacer.')"><input type="hidden" name="action" value="purge"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn danger small">Borrar</button></form>
            </div>
        </div>
    <?php endforeach; ?>
    </section>
<?php endif; ?>
</main>
<?= site_footer() ?>
</body>
</html>
