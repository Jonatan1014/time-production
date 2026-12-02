<?php
// imagen-firma.php
// Public endpoint that serves email signature images stored in firmas_imagenes.
// No session required: Gmail (and email readers) load these images anonymously.
require_once 'includes/Class-firmas.php';

$token = is_string($_GET['k'] ?? null) ? $_GET['k'] : '';

$Firma_class = new FirmaCorreo();
$imagen = $Firma_class->obtenerImagenPorToken($token);

if (!$imagen || !in_array($imagen['mime'], ['image/jpeg', 'image/png', 'image/gif'], true)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Imagen no encontrada';
    exit;
}

$etag = '"' . md5($imagen['contenido']) . '"';

header('Content-Type: ' . $imagen['mime']);
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: default-src \'none\'');
header('Cache-Control: public, max-age=86400');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', strtotime($imagen['updated_at'])) . ' GMT');

if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Length: ' . strlen($imagen['contenido']));
echo $imagen['contenido'];
exit;
