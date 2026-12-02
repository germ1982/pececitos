# El Rincón de los Tesoros

Una web para que chicos y chicas fotografíen sus dibujos y colecciones (peces, autos, insectos, lo que sea),
les pongan nombre, jueguen con ellos y escriban sus propios cuentos. Está pensada con calma y previsibilidad:
sin tiempos, sin puntajes y sin sonidos de error.

## Qué tiene

- **Página pública** con una tarjeta por chico (avatar y apodo). Cada uno tiene su espacio con sus colecciones.
- **Usuarios**: administrador (usuario y contraseña) y chicos (avatar + PIN). Cada chico edita solo lo suyo;
  el administrador edita todo. Sesiones de un año, límite de intentos de PIN y papelera.
- **App instalable (PWA)** para sacar fotos desde el celular, con cola sin conexión y dictado por voz.
- **Voz**: al tocar una foto, el celular dice su nombre en voz alta (voz del propio dispositivo, sin servicios externos).
- **Juegos** con las fotos: escuchá y buscá, ¿cuál es ese…? (silueta, pedacito o pixelado), armá la palabra,
  clasificar, ¿cuál es distinto?, memoria, y versiones tranquilas de combiná-3, bloques y víbora.
- **Presentación** opcional de cada chico (solo se muestra lo que completó).
- **Cuentos**: el chico elige la plantilla, escribe las viñetas con sus fotos y el libro se arma solo
  (tapa, dedicatoria, índice, créditos, contratapa). Se guarda como **PDF listo para imprenta**
  (A5/A4, sangrado de 3 mm, páginas en múltiplo de 4) imprimiendo desde el navegador.

## Requisitos

- PHP 8.1 o más nuevo, con la extensión `gd`.
- SQLite (por defecto, para probar) o MySQL/MariaDB (para un hosting).
- No usa Composer ni librerías externas.

## Probarlo en tu computadora (XAMPP)

1. Copiá la carpeta a `htdocs`.
2. Copiá `config.example.php` como `config.php` y cambiá la clave y el texto secreto.
3. Abrí `http://localhost/<carpeta>/` (verás la página pública vacía) y luego `instalar.php` para crear al administrador.
4. Desde el panel, creá a los chicos.

## Publicarlo

La carpeta `deploy/` tiene un script que sube por FTP solo lo que cambió y arma la configuración del sitio.
Las instrucciones paso a paso (pensadas para InfinityFree, pero sirven con cualquier hosting con PHP, MySQL y FTP)
están en [`deploy/LEEME.txt`](deploy/LEEME.txt).

## Privacidad

Es una app para menores. Por defecto: se muestran apodos y avatares (nunca nombres reales), las páginas llevan
`noindex`, un chico puede ocultarse del público, el administrador puede cerrar todo el sitio, y las fotos solo se
sirven a quien tiene permiso de verlas. Antes de usarla en una escuela, conviene contar con la autorización de las
familias y un hosting confiable. La base de datos, las fotos y `config.php` **nunca** se suben a este repositorio.

## Créditos

© [G.E.R.M. Servicios En Informática](https://germ1982.github.io/germweb/)
