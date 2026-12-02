<?php
// action/subir-imagen-firma.php
// Upload an image (photo or banner) for the logged-in user's email signature.
// Stored in the database, replacing the user's previous image in that slot. Responds JSON.

// Buffer everything so PHP notices/warnings can never corrupt the JSON response
ob_start();

function responder_json($codigo, $payload) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

// Turn fatal errors into a JSON response instead of an HTML error page
register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        error_log("Error fatal al subir imagen de firma: " . $error['message']);
        responder_json(500, ['success' => false, 'message' => 'Error interno del servidor al procesar la imagen.']);
    }
});

session_start();
require_once '../includes/Class-usuario.php';
require_once '../includes/Class-firmas.php';

if (!class_exists('finfo') || !function_exists('imagecreatefromstring')) {
    error_log("Firma: faltan las extensiones PHP fileinfo y/o gd");
    responder_json(500, ['success' => false, 'message' => 'El servidor no tiene habilitadas las extensiones PHP "fileinfo" y "gd", necesarias para procesar imágenes.']);
}

$Usuario_class = new Usuario();

if (!$Usuario_class->usuarioLogueado()) {
    responder_json(401, ['success' => false, 'message' => 'Tu sesión expiró. Inicia sesión de nuevo.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['imagen'])) {
    responder_json(400, ['success' => false, 'message' => 'No se recibió ninguna imagen.']);
}

$tipo = $_POST['tipo'] ?? '';
if (!in_array($tipo, FirmaCorreo::TIPOS_IMAGEN, true)) {
    responder_json(400, ['success' => false, 'message' => 'Tipo de imagen inválido.']);
}

$file = $_FILES['imagen'];
$max_size = 2 * 1024 * 1024; // 2MB
$max_lado = 600; // px; signatures never need larger images

if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
    responder_json(400, ['success' => false, 'message' => 'Error al recibir la imagen.']);
}

if ($file['size'] > $max_size) {
    responder_json(400, ['success' => false, 'message' => 'La imagen es demasiado grande. Máximo 2MB.']);
}

// Detect the real type from the file contents, never from the client-provided name or MIME
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
$tipos = ['image/jpeg', 'image/png', 'image/gif'];

$dimensiones = in_array($mime, $tipos, true) ? @getimagesize($file['tmp_name']) : false;
if ($dimensiones === false) {
    responder_json(400, ['success' => false, 'message' => 'Formato no permitido. Usa JPG, PNG o GIF (Gmail no muestra SVG ni WebP).']);
}

// Reject huge dimensions before decoding: GD allocates outside memory_limit
if ($dimensiones[0] > 5000 || $dimensiones[1] > 5000) {
    responder_json(400, ['success' => false, 'message' => 'La imagen es demasiado grande. Máximo 5000 x 5000 px.']);
}

$origen = @imagecreatefromstring(file_get_contents($file['tmp_name']));
if ($origen === false) {
    responder_json(400, ['success' => false, 'message' => 'No se pudo leer la imagen.']);
}

// Re-encode (and downscale) so the stored bytes contain only image data
$ancho = imagesx($origen);
$alto = imagesy($origen);
$escala = min(1, $max_lado / max($ancho, $alto));
$nuevo_ancho = max(1, (int) round($ancho * $escala));
$nuevo_alto = max(1, (int) round($alto * $escala));

$destino = imagecreatetruecolor($nuevo_ancho, $nuevo_alto);
if ($mime !== 'image/jpeg') {
    imagealphablending($destino, false);
    imagesavealpha($destino, true);
    imagefill($destino, 0, 0, imagecolorallocatealpha($destino, 0, 0, 0, 127));
}
imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nuevo_ancho, $nuevo_alto, $ancho, $alto);

$codificadores = [
    'image/jpeg' => function ($imagen) { return imagejpeg($imagen, null, 90); },
    'image/png'  => function ($imagen) { return imagepng($imagen, null, 9); },
    'image/gif'  => function ($imagen) { return imagegif($imagen); },
];

// Capture the re-encoded bytes in memory instead of writing to disk
ob_start();
$codificado = $codificadores[$mime]($destino);
$contenido = ob_get_clean();

if (!$codificado || $contenido === '' || $contenido === false) {
    responder_json(500, ['success' => false, 'message' => 'No se pudo procesar la imagen.']);
}

try {
    $Firma_class = new FirmaCorreo();
    $ruta = $Firma_class->guardarImagen((int) $_SESSION['user_id'], $tipo, $mime, $contenido);
} catch (Throwable $e) {
    error_log("Error al guardar imagen de firma: " . $e->getMessage());
    $ruta = false;
}

if (!$ruta) {
    responder_json(500, ['success' => false, 'message' => 'No se pudo guardar la imagen. Verifica que la tabla firmas_imagenes exista (includes/database/add_firmas_imagenes.sql).']);
}

responder_json(200, [
    'success' => true,
    'ruta' => $ruta,
]);
?>
