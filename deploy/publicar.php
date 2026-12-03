<?php

/**
 * Publica "El Rincón de los Tesoros" (colecciones de los chicos) en el hosting por FTP.
 *
 *   php deploy/publicar.php                 todos los sitios de deploy/sitios.ini
 *   php deploy/publicar.php tesoros          solo ese (se pueden poner varios)
 *   php deploy/publicar.php --simular       muestra qué subiría, sin subir nada
 *   php deploy/publicar.php --todo          vuelve a subir todos los archivos
 *
 * - Sube solo lo que cambió desde la última vez (deploy/estado/<sitio>.json).
 * - Nunca toca config.php del sitio, las fotos ni la base (data/).
 * - La primera vez arma el config.php del sitio (clave de instalación, clave secreta al azar
 *   y los datos de MySQL si están en sitios.ini).
 *
 * Para probar sin FTP: ftp_host = "local:C:/carpeta/destino" copia los archivos ahí.
 */

if (PHP_SAPI !== 'cli') {
    exit("Esto se corre desde la consola.\n");
}

const RAIZ = __DIR__ . '/..';
const ESTADO = __DIR__ . '/estado';

// Lo que NO va a los sitios
const EXCLUIR = [
    '#^deploy/#', '#^android/#','#^\.git#', '#(^|/)\.gitignore$#', '#^README\.md$#',
    '#^config(\.example)?\.php$#',     // cada sitio tiene el suyo (se arma solo la primera vez)
    '#^data/(?!\.htaccess$)#',         // base de datos y fotos viven en el servidor
];

$args = array_slice($argv, 1);
$simular = in_array('--simular', $args, true);
$todo = in_array('--todo', $args, true);
$elegidos = array_values(array_filter($args, fn($a) => !str_starts_with($a, '--')));

$ini = getenv('SITIOS_INI') ?: __DIR__ . '/sitios.ini';   // SITIOS_INI: otro archivo (para pruebas)
if (!is_file($ini)) {
    salir("No existe deploy/sitios.ini. Copiá deploy/sitios.example.ini como sitios.ini y completalo.");
}
$sitios = parse_ini_file($ini, true, INI_SCANNER_RAW);
if ($elegidos) {
    foreach ($elegidos as $nombre) {
        isset($sitios[$nombre]) || salir("No está el sitio «{$nombre}» en sitios.ini.");
    }
    $sitios = array_intersect_key($sitios, array_flip($elegidos));
}
if (!$sitios) {
    salir('No hay sitios en sitios.ini.');
}

$archivos = listarArchivos();
echo count($archivos) . " archivos en el proyecto.\n";

foreach ($sitios as $nombre => $s) {
    echo "\n=== {$nombre} ===\n";
    try {
        publicar($nombre, $s, $archivos, $simular, $todo);
    } catch (Throwable $e) {
        aviso("Error en {$nombre}: " . $e->getMessage());
    }
}

// ---------------------------------------------------------------------------

function publicar(string $nombre, array $s, array $archivos, bool $simular, bool $todo): void
{
    foreach (['url', 'ftp_host', 'ftp_carpeta'] as $campo) {
        empty($s[$campo]) && throw new RuntimeException("falta «{$campo}» en sitios.ini");
    }
    $estadoArchivo = ESTADO . "/{$nombre}.json";
    $estado = is_file($estadoArchivo) ? json_decode(file_get_contents($estadoArchivo), true) : [];
    $subidos = $todo ? [] : ($estado['archivos'] ?? []);

    $cambiados = [];
    foreach ($archivos as $ruta => $hash) {
        if (($subidos[$ruta] ?? null) !== $hash) {
            $cambiados[$ruta] = $hash;
        }
    }
    echo count($cambiados) . " archivos para subir.\n";
    if ($simular) {
        foreach (array_slice(array_keys($cambiados), 0, 60) as $r) {
            echo "  $r\n";
        }
        count($cambiados) > 60 && print('  … y ' . (count($cambiados) - 60) . " más\n");

        return;
    }

    $destino = Destino::abrir($s);
    $n = 0;
    foreach ($cambiados as $ruta => $hash) {
        $destino->subir(RAIZ . '/' . $ruta, $ruta);
        $subidos[$ruta] = $hash;
        if (++$n % 25 === 0) {   // se guarda de a poco: si se corta, la próxima sigue desde acá
            guardarEstado($estadoArchivo, $subidos, $estado);
            echo "  {$n}/" . count($cambiados) . "\n";
        }
    }
    guardarEstado($estadoArchivo, $subidos, $estado);
    echo "Archivos al día.\n";

    prepararConfig($destino, $s);
    $destino->cerrar();

    $url = rtrim($s['url'], '/');
    echo "\nListo. Abrí en el navegador:\n";
    echo "  Primera vez:  {$url}/instalar.php   (crea al administrador; pide la clave de instalación)\n";
    echo "  Después:      {$url}/index.php      (la página con las tarjetas de los chicos)\n";
    echo "  App del chico: {$url}/app.php       (esta es la que se instala en el celular)\n";
}

/** Arma config.php del sitio la primera vez. Si ya existe, no lo toca. */
function prepararConfig(Destino $destino, array $s): void
{
    if ($destino->leer('config.php') !== null) {
        echo "config.php del sitio ya existe: no se toca.\n";

        return;
    }
    $clave = trim((string)($s['clave_sitio'] ?? ''));
    $generada = false;
    if ($clave === '') {
        $clave = bin2hex(random_bytes(4));
        $generada = true;
    }
    $conf = [
        'title'    => $s['titulo'] ?? 'El Rincón de los Tesoros',
        'password' => $clave,
        'secret'   => bin2hex(random_bytes(24)),
    ];
    if (!empty($s['db_host'])) {
        $conf += [
            'db_host' => $s['db_host'],
            'db_name' => $s['db_nombre'] ?? '',
            'db_user' => $s['db_usuario'] ?? '',
            'db_pass' => $s['db_clave'] ?? '',
        ];
        empty($s['db_nombre']) && aviso('Falta db_nombre en sitios.ini: el sitio no va a poder conectarse a la base.');
        empty($s['db_clave']) && aviso('db_clave está vacía en sitios.ini: el sitio no va a poder conectarse a la base.');
    } else {
        echo "Sin datos de MySQL en sitios.ini: el sitio va a usar SQLite (el hosting tiene que permitirlo).\n";
    }
    $php = "<?php\n// Generado por deploy/publicar.php. No se sube al repositorio.\nreturn " . var_export($conf, true) . ";\n";
    $destino->escribir('config.php', $php);
    echo "Se creó config.php del sitio.\n";
    echo $generada
        ? "La clave de instalación que se eligió al azar es: {$clave}   (anotala: la pide instalar.php; también está en config.php del hosting)\n"
        : "La clave de instalación es la de «clave_sitio» de sitios.ini.\n";
}

/** [ruta relativa => md5] de lo que va a los sitios */
function listarArchivos(): array
{
    $lista = [];
    $base = strlen(realpath(RAIZ)) + 1;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RAIZ, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) {
            continue;
        }
        $r = str_replace('\\', '/', substr($f->getRealPath(), $base));
        if (!coincide($r, EXCLUIR)) {
            $lista[$r] = md5_file($f->getRealPath());
        }
    }
    ksort($lista);

    return $lista;
}

function coincide(string $ruta, array $patrones): bool
{
    foreach ($patrones as $p) {
        if (preg_match($p, $ruta)) {
            return true;
        }
    }

    return false;
}

function guardarEstado(string $archivo, array $subidos, array $estado): void
{
    is_dir(ESTADO) || mkdir(ESTADO, 0755, true);
    $estado['archivos'] = $subidos;
    $estado['ultima'] = date('Y-m-d H:i:s');
    file_put_contents($archivo, json_encode($estado, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function aviso(string $texto): void
{
    fwrite(STDERR, "  ! {$texto}\n");
}

function salir(string $texto): never
{
    fwrite(STDERR, $texto . "\n");
    exit(1);
}

/** Destino de los archivos: un servidor FTP o (para probar) una carpeta local */
abstract class Destino
{
    public static function abrir(array $s): self
    {
        return str_starts_with($s['ftp_host'], 'local:') ? new DestinoLocal($s) : new DestinoFtp($s);
    }

    abstract public function subir(string $local, string $remoto): void;
    abstract public function leer(string $remoto): ?string;
    abstract public function escribir(string $remoto, string $contenido): void;
    public function cerrar(): void {}
}

class DestinoLocal extends Destino
{
    private string $base;

    public function __construct(array $s)
    {
        $this->base = rtrim(substr($s['ftp_host'], 6), '/\\') . '/' . trim($s['ftp_carpeta'], '/\\');
    }

    public function subir(string $local, string $remoto): void
    {
        $this->escribir($remoto, file_get_contents($local));
    }

    public function leer(string $remoto): ?string
    {
        return is_file("{$this->base}/{$remoto}") ? file_get_contents("{$this->base}/{$remoto}") : null;
    }

    public function escribir(string $remoto, string $contenido): void
    {
        $destino = "{$this->base}/{$remoto}";
        is_dir(dirname($destino)) || mkdir(dirname($destino), 0755, true);
        file_put_contents($destino, $contenido);
    }
}

class DestinoFtp extends Destino
{
    private ?\FTP\Connection $ftp = null;
    private array $carpetas = [];

    public function __construct(private array $s)
    {
        $this->conectar();
    }

    private function conectar(): void
    {
        $tls = !empty($this->s['ftp_tls']) && function_exists('ftp_ssl_connect');
        $conexion = $tls ? @ftp_ssl_connect($this->s['ftp_host'], 21, 30) : @ftp_connect($this->s['ftp_host'], 21, 30);
        $conexion || throw new RuntimeException("no se pudo conectar a {$this->s['ftp_host']}");
        $this->ftp = $conexion;
        @ftp_login($this->ftp, $this->s['ftp_usuario'] ?? '', $this->s['ftp_clave'] ?? '')
            || throw new RuntimeException('usuario o contraseña de FTP incorrectos');
        ftp_pasv($this->ftp, true);
        $this->carpetas = [];
    }

    private function ruta(string $remoto): string
    {
        return '/' . trim($this->s['ftp_carpeta'], '/') . '/' . $remoto;
    }

    private function crearCarpetas(string $carpeta): void
    {
        $actual = '';
        foreach (explode('/', trim($carpeta, '/')) as $parte) {
            $actual .= '/' . $parte;
            if (!isset($this->carpetas[$actual])) {
                @ftp_mkdir($this->ftp, $actual);   // si ya existe, falla sin problema
                $this->carpetas[$actual] = true;
            }
        }
    }

    public function subir(string $local, string $remoto): void
    {
        $ruta = $this->ruta($remoto);
        for ($intento = 1; $intento <= 3; $intento++) {
            $this->crearCarpetas(dirname($ruta));
            if (@ftp_put($this->ftp, $ruta, $local, FTP_BINARY)) {
                return;
            }
            sleep($intento);   // InfinityFree a veces corta: se reconecta y reintenta
            @ftp_close($this->ftp);
            $this->conectar();
        }
        throw new RuntimeException("no se pudo subir {$remoto}");
    }

    public function leer(string $remoto): ?string
    {
        if (@ftp_size($this->ftp, $this->ruta($remoto)) < 0) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'cfg');
        $ok = @ftp_get($this->ftp, $tmp, $this->ruta($remoto), FTP_BINARY);
        $contenido = $ok ? file_get_contents($tmp) : null;
        @unlink($tmp);

        return $contenido;
    }

    public function escribir(string $remoto, string $contenido): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'sub');
        file_put_contents($tmp, $contenido);
        try {
            $this->subir($tmp, $remoto);
        } finally {
            @unlink($tmp);
        }
    }

    public function cerrar(): void
    {
        @ftp_close($this->ftp);
    }
}
