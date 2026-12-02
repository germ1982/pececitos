<?php
// Dibuja el ícono (un pescadito) en PNG. No necesita clave: es solo un dibujo.
$s = max(64, min(512, (int)($_GET['s'] ?? 192)));
$k = 4;                                   // dibuja en grande y achica, para que quede suave
$S = $s * $k;
$im = imagecreatetruecolor($S, $S);
imageantialias($im, true);
$bg   = imagecolorallocate($im, 30, 136, 199);
$wave = imagecolorallocate($im, 58, 160, 218);
$body = imagecolorallocate($im, 255, 138, 61);
$fin  = imagecolorallocate($im, 255, 176, 110);
$white = imagecolorallocate($im, 255, 255, 255);
$dark = imagecolorallocate($im, 23, 68, 90);
imagefilledrectangle($im, 0, 0, $S, $S, $bg);               // fondo completo (sirve para ícono "maskable")
imagefilledellipse($im, (int)($S * .25), (int)($S * .95), (int)($S * .9), (int)($S * .4), $wave);
imagefilledellipse($im, (int)($S * .8), (int)($S * .98), (int)($S * .8), (int)($S * .35), $wave);
$cx = (int)($S * .46); $cy = (int)($S * .5);
imagefilledpolygon($im, [(int)($S * .66), $cy, (int)($S * .84), (int)($S * .34), (int)($S * .84), (int)($S * .66)], 3, $fin); // cola
imagefilledpolygon($im, [(int)($S * .38), (int)($S * .36), (int)($S * .52), (int)($S * .24), (int)($S * .56), (int)($S * .40)], 3, $fin); // aleta
imagefilledellipse($im, $cx, $cy, (int)($S * .5), (int)($S * .34), $body);
imagefilledellipse($im, (int)($S * .34), (int)($S * .46), (int)($S * .1), (int)($S * .1), $white);
imagefilledellipse($im, (int)($S * .33), (int)($S * .46), (int)($S * .05), (int)($S * .05), $dark);
$out = imagecreatetruecolor($s, $s);
imagecopyresampled($out, $im, 0, 0, 0, 0, $s, $s, $S, $S);
header('Content-Type: image/png');
header('Cache-Control: public, max-age=86400');
imagepng($out);
