<?php
// Copiá este archivo como config.php y completalo. config.php NO se sube al repositorio.
// (En el hosting lo arma solo deploy/publicar.php, con claves nuevas al azar.)
return [
    'title'    => 'El Rincón de los Tesoros',

    // Clave de instalación: se pide una sola vez, para crear al primer administrador (instalar.php).
    'password' => 'cambiar-esta-clave',

    // Texto largo y al azar: firma las sesiones y da nombre al archivo de la base SQLite. Cambialo.
    'secret'   => 'cambiar-este-texto-por-algo-largo-y-al-azar',

    // Base de datos MySQL (hostings como InfinityFree). Si no se completa, usa SQLite en data/
    // (ideal para probar en la PC).
    // 'db_host' => 'sql000.infinityfree.com',
    // 'db_name' => 'if0_00000000_tesoros',
    // 'db_user' => 'if0_00000000',
    // 'db_pass' => '',
];
