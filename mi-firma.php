<?php
session_start();
require_once 'includes/Class-usuario.php';
require_once 'includes/Class-firmas.php';

$Usuario_class = new Usuario();

if (!$Usuario_class->usuarioLogueado()) {
    header("Location: login.php");
    exit;
}

$usuario = $Usuario_class->obtenerUsuarioPorId($_SESSION['user_id']);

if (!$usuario) {
    $_SESSION['error'] = 'No se pudo cargar la información del usuario';
    header("Location: index.php");
    exit;
}

$Firma_class = new FirmaCorreo();
$firma_defecto = $Firma_class->datosPorDefecto($usuario);
$firma = $Firma_class->obtenerPorUsuario($usuario['id']) ?? $firma_defecto;

// Public base URL used to turn uploaded image paths into absolute URLs that Gmail can load.
// APP_URL (env or .env) wins; otherwise it is derived from the current request.
$app_url = get_env('APP_URL', $env['APP_URL'] ?? '');
if ($app_url === '') {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $directorio = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    $app_url = ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $directorio;
}
$app_url = rtrim($app_url, '/') . '/';
$host_app = parse_url($app_url, PHP_URL_HOST) ?? '';
$es_local = in_array($host_app, ['localhost', '127.0.0.1', '::1'], true)
    || preg_match('/^(10|192\.168|172\.(1[6-9]|2[0-9]|3[01]))\./', $host_app);

$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="utf-8" />
    <title>Mi Firma de Correo | Time Production</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <link rel="shortcut icon" href="assets/images/favicon.ico" />
    <script src="assets/js/hyper-config.js"></script>
    <link href="assets/css/app-saas.min.css" rel="stylesheet" type="text/css" id="app-style" />
    <link href="assets/css/icons.min.css" rel="stylesheet" type="text/css" />

    <style>
        .card {
            box-shadow: 0 0 35px 0 rgba(154,161,171,.15);
        }

        /* Gmail renders signatures on white, so the preview always uses a white canvas */
        .firma-canvas {
            background: #ffffff;
            color: #000000;
            border: 1px dashed var(--ct-border-color);
            border-radius: 6px;
            padding: 24px;
            overflow-x: auto;
        }

        .firma-sticky {
            position: sticky;
            top: 90px;
        }

        .lista-item {
            border: 1px solid var(--ct-border-color);
            border-radius: 6px;
            padding: 10px;
            margin-bottom: 10px;
        }

        .lista-item .btn-group .btn {
            padding: 2px 8px;
        }

        .miniatura {
            width: 64px;
            height: 64px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid var(--ct-border-color);
            background: #fff;
        }

        .icono-red {
            width: 22px;
            height: 22px;
        }
    </style>
</head>

<body>
    <div class="wrapper">
        <?php include("includes/header.php"); ?>
        <?php include("includes/sidebar.php"); ?>

        <div class="content-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Mensajes -->
                    <?php if (isset($_SESSION['exito'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($_SESSION['exito']); unset($_SESSION['exito']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Page Title -->
                    <div class="row">
                        <div class="col-12">
                            <div class="page-title-box">
                                <h4 class="page-title">Mi Firma de Correo</h4>
                            </div>
                        </div>
                    </div>

                    <?php if ($es_local): ?>
                        <div class="alert alert-warning" role="alert">
                            <i class="ri-error-warning-line me-1"></i>
                            Las imágenes de la firma se cargan desde <strong><?php echo htmlspecialchars($app_url); ?></strong>,
                            que es una dirección local. Quienes reciban tus correos no podrán verlas. Publica el sistema
                            en un dominio accesible (y define <code>APP_URL</code> en el <code>.env</code>) o usa
                            enlaces de imágenes alojadas en internet.
                        </div>
                    <?php endif; ?>

                    <div class="row">
                        <!-- Editor -->
                        <div class="col-xl-6">

                            <!-- Foto -->
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="header-title mb-3">
                                        <i class="ri-image-line text-primary me-2"></i> Foto
                                    </h4>
                                    <div class="d-flex align-items-start gap-3">
                                        <img id="foto-miniatura" class="miniatura" alt="Foto de la firma">
                                        <div class="flex-grow-1">
                                            <div class="mb-2">
                                                <input type="file" class="form-control" accept="image/png,image/jpeg,image/gif"
                                                       data-subir="foto.url">
                                                <small class="text-muted">JPG, PNG o GIF, máximo 2MB.</small>
                                            </div>
                                            <input type="url" class="form-control" placeholder="o pega el enlace de una imagen (https://...)"
                                                   data-campo="foto.url">
                                        </div>
                                    </div>
                                    <div class="row mt-3">
                                        <div class="col-md-6 mb-2">
                                            <label class="form-label">Ancho (<span id="foto-ancho-valor"></span> px)</label>
                                            <input type="range" class="form-range" min="40" max="200" data-campo="foto.ancho" data-numero>
                                        </div>
                                        <div class="col-md-4 mb-2">
                                            <label class="form-label">Forma</label>
                                            <select class="form-select" data-campo="foto.forma">
                                                <option value="cuadrada">Cuadrada</option>
                                                <option value="redondeada">Redondeada</option>
                                                <option value="circular">Circular</option>
                                            </select>
                                        </div>
                                        <div class="col-md-2 mb-2 d-flex align-items-end">
                                            <button type="button" class="btn btn-outline-danger w-100" data-limpiar="foto.url" title="Quitar foto">
                                                <i class="ri-delete-bin-line"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Datos -->
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="header-title mb-3">
                                        <i class="ri-user-line text-primary me-2"></i> Nombre y datos
                                    </h4>
                                    <div class="mb-3">
                                        <label class="form-label">Nombre</label>
                                        <input type="text" class="form-control" maxlength="100" data-campo="nombre">
                                    </div>

                                    <label class="form-label">Líneas</label>
                                    <p class="text-muted small mb-2">
                                        La etiqueta es opcional y se muestra con su propio color (por ejemplo, <em>WhatsApp:</em>).
                                        Si agregas un enlace, el texto se vuelve clicable.
                                    </p>
                                    <div id="lista-lineas"></div>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="agregar-linea">
                                        <i class="ri-add-line me-1"></i> Agregar línea
                                    </button>
                                </div>
                            </div>

                            <!-- Redes -->
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="header-title mb-3">
                                        <i class="ri-share-line text-primary me-2"></i> Redes y enlaces con ícono
                                    </h4>
                                    <p class="text-muted small mb-2">
                                        Ejemplos: <code>https://www.linkedin.com/in/usuario</code>,
                                        <code>https://wa.me/573001234567</code>, <code>mailto:correo@empresa.com</code>,
                                        <code>tel:+573001234567</code>.
                                    </p>
                                    <div id="lista-redes"></div>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="agregar-red">
                                        <i class="ri-add-line me-1"></i> Agregar red
                                    </button>
                                </div>
                            </div>

                            <!-- Banner -->
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="header-title mb-3">
                                        <i class="ri-image-2-line text-primary me-2"></i> Imagen adicional (banner o logo)
                                    </h4>
                                    <div class="d-flex align-items-start gap-3">
                                        <img id="banner-miniatura" class="miniatura" alt="Imagen adicional">
                                        <div class="flex-grow-1">
                                            <div class="mb-2">
                                                <input type="file" class="form-control" accept="image/png,image/jpeg,image/gif"
                                                       data-subir="banner.url">
                                            </div>
                                            <input type="url" class="form-control mb-2" placeholder="o pega el enlace de una imagen (https://...)"
                                                   data-campo="banner.url">
                                            <input type="url" class="form-control" placeholder="Enlace al hacer clic (opcional)"
                                                   data-campo="banner.enlace">
                                        </div>
                                    </div>
                                    <div class="row mt-3">
                                        <div class="col-md-10 mb-2">
                                            <label class="form-label">Ancho (<span id="banner-ancho-valor"></span> px)</label>
                                            <input type="range" class="form-range" min="100" max="600" data-campo="banner.ancho" data-numero>
                                        </div>
                                        <div class="col-md-2 mb-2 d-flex align-items-end">
                                            <button type="button" class="btn btn-outline-danger w-100" data-limpiar="banner.url" title="Quitar imagen">
                                                <i class="ri-delete-bin-line"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Aviso -->
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="header-title mb-3">
                                        <i class="ri-file-text-line text-primary me-2"></i> Aviso legal (opcional)
                                    </h4>
                                    <textarea class="form-control" rows="3" maxlength="1000" data-campo="aviso"
                                              placeholder="Este mensaje es confidencial..."></textarea>
                                </div>
                            </div>

                            <!-- Estilo -->
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="header-title mb-3">
                                        <i class="ri-palette-line text-primary me-2"></i> Estilo
                                    </h4>
                                    <div class="mb-3">
                                        <label class="form-label">Fuente</label>
                                        <select class="form-select" data-campo="estilo.fuente" id="select-fuente"></select>
                                        <small class="text-muted">Solo fuentes que Gmail muestra en cualquier dispositivo.</small>
                                    </div>
                                    <div class="row">
                                        <div class="col-6 col-md-3 mb-3">
                                            <label class="form-label">Nombre</label>
                                            <input type="color" class="form-control form-control-color w-100" data-campo="estilo.color_nombre">
                                        </div>
                                        <div class="col-6 col-md-3 mb-3">
                                            <label class="form-label">Texto</label>
                                            <input type="color" class="form-control form-control-color w-100" data-campo="estilo.color_texto">
                                        </div>
                                        <div class="col-6 col-md-3 mb-3">
                                            <label class="form-label">Etiquetas</label>
                                            <input type="color" class="form-control form-control-color w-100" data-campo="estilo.color_etiqueta">
                                        </div>
                                        <div class="col-6 col-md-3 mb-3">
                                            <label class="form-label">Enlaces</label>
                                            <input type="color" class="form-control form-control-color w-100" data-campo="estilo.color_enlace">
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-4 mb-2">
                                            <label class="form-label">Tamaño nombre (px)</label>
                                            <input type="number" class="form-control" min="12" max="32" data-campo="estilo.tamano_nombre" data-numero>
                                        </div>
                                        <div class="col-md-4 mb-2">
                                            <label class="form-label">Tamaño texto (px)</label>
                                            <input type="number" class="form-control" min="10" max="20" data-campo="estilo.tamano_texto" data-numero>
                                        </div>
                                        <div class="col-md-4 mb-2">
                                            <label class="form-label">Tamaño íconos (px)</label>
                                            <input type="number" class="form-control" min="16" max="48" data-campo="estilo.tamano_icono" data-numero>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Vista previa -->
                        <div class="col-xl-6">
                            <div class="firma-sticky">
                                <div class="card">
                                    <div class="card-body">
                                        <h4 class="header-title mb-3">
                                            <i class="ri-eye-line text-primary me-2"></i> Vista previa
                                        </h4>
                                        <div class="firma-canvas" id="firma-preview"></div>

                                        <div class="d-flex flex-wrap gap-2 mt-3">
                                            <button type="button" class="btn btn-primary" id="copiar-firma">
                                                <i class="ri-file-copy-line me-1"></i> Copiar firma
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary" id="copiar-html">
                                                <i class="ri-code-line me-1"></i> Copiar HTML
                                            </button>
                                            <form method="POST" action="action/guardar-firma.php" id="form-firma" class="ms-auto d-flex gap-2">
                                                <input type="hidden" name="datos" id="input-datos">
                                                <button type="submit" class="btn btn-outline-danger" name="restablecer" value="1" id="btn-restablecer">
                                                    <i class="ri-refresh-line me-1"></i> Restablecer
                                                </button>
                                                <button type="submit" class="btn btn-success" id="btn-guardar">
                                                    <i class="ri-save-line me-1"></i> Guardar
                                                </button>
                                            </form>
                                        </div>
                                        <div id="mensaje-copia" class="small mt-2"></div>
                                    </div>
                                </div>

                                <div class="card">
                                    <div class="card-body">
                                        <h4 class="header-title mb-2">
                                            <i class="ri-mail-settings-line text-primary me-2"></i> Cómo usarla en Gmail
                                        </h4>
                                        <ol class="mb-0 ps-3">
                                            <li>Pulsa <strong>Copiar firma</strong>.</li>
                                            <li>En Gmail abre <strong>Configuración</strong> (engranaje) &rarr; <strong>Ver todos los ajustes</strong>.</li>
                                            <li>En la pestaña <strong>General</strong>, busca <strong>Firma</strong> y pulsa <strong>Crear</strong>.</li>
                                            <li>Pega con <kbd>Ctrl</kbd>+<kbd>V</kbd> (<kbd>⌘</kbd>+<kbd>V</kbd> en Mac) y pulsa <strong>Guardar cambios</strong> al final de la página.</li>
                                        </ol>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <?php include("includes/footer.php"); ?>
        </div>
    </div>

    <?php include("includes/js.php"); ?>

    <script>
    (function () {
        const BASE_URL = <?php echo json_encode($app_url, $json_flags); ?>;
        const REDES = <?php echo json_encode(FirmaCorreo::REDES, $json_flags); ?>;
        const FUENTES = <?php echo json_encode(FirmaCorreo::FUENTES, $json_flags); ?>;
        const MAX_LINEAS = <?php echo FirmaCorreo::MAX_LINEAS; ?>;
        const MAX_REDES = <?php echo FirmaCorreo::MAX_REDES; ?>;
        const estado = <?php echo json_encode($firma, $json_flags); ?>;

        const preview = document.getElementById('firma-preview');
        const listaLineas = document.getElementById('lista-lineas');
        const listaRedes = document.getElementById('lista-redes');
        const mensajeCopia = document.getElementById('mensaje-copia');

        // ---------- Helpers ----------
        function esc(valor) {
            return String(valor ?? '').replace(/[&<>"']/g, c => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[c]));
        }

        // Same rules as FirmaCorreo::esUrlHttp() / enlace(), so the preview matches what gets saved
        const URL_HTTP = /^https?:\/\/[^\s<>"'`\/?#]+[^\s<>"'`]*$/i;
        const URL_MAILTO = /^mailto:[^\s<>"]+@[^\s<>"]+$/i;
        const URL_TEL = /^tel:\+?[0-9 ()-]{3,30}$/i;

        function enlaceSeguro(url) {
            url = String(url ?? '').trim();
            return (URL_HTTP.test(url) || URL_MAILTO.test(url) || URL_TEL.test(url)) ? url : '';
        }

        // Same rules as FirmaCorreo::esImagenValida(), resolved to an absolute URL
        function imagenAbsoluta(url) {
            url = String(url ?? '').trim();
            if (URL_HTTP.test(url)) return url;
            if (/^imagen-firma\.php\?k=[0-9a-f]{32}(&v=[0-9a-f]{1,16})?$/.test(url)) return BASE_URL + url;
            if (/^assets\/images\/[A-Za-z0-9_.\/-]+\.(png|jpe?g|gif)$/i.test(url) && !url.includes('..')) {
                return BASE_URL + url;
            }
            return '';
        }

        function leer(ruta) {
            return ruta.split('.').reduce((obj, clave) => obj?.[clave], estado);
        }

        function escribir(ruta, valor) {
            const claves = ruta.split('.');
            const ultima = claves.pop();
            claves.reduce((obj, clave) => obj[clave], estado)[ultima] = valor;
        }

        // ---------- Signature renderer (Gmail-safe: tables + inline styles) ----------
        function renderFirma(d) {
            const s = d.estilo;
            const fuente = `font-family:${esc(s.fuente)};`;
            const radio = { cuadrada: '0', redondeada: '8px', circular: '50%' }[d.foto.forma] || '0';
            const foto = imagenAbsoluta(d.foto.url);
            const banner = imagenAbsoluta(d.banner.url);

            let lineas = '';
            d.lineas.forEach(l => {
                const etiqueta = l.etiqueta
                    ? `<span style="color:${s.color_etiqueta};">${esc(l.etiqueta)}</span>: `
                    : '';
                const enlace = enlaceSeguro(l.enlace);
                const texto = enlace
                    ? `<a href="${esc(enlace)}" target="_blank" style="color:${s.color_enlace};text-decoration:underline;">${esc(l.texto)}</a>`
                    : esc(l.texto);
                lineas += `<div style="${fuente}font-size:${s.tamano_texto}px;line-height:1.5;color:${s.color_texto};">${etiqueta}${texto}</div>`;
            });

            let redes = '';
            d.redes.forEach(r => {
                const url = enlaceSeguro(r.url);
                if (!url || !REDES[r.red]) return;
                const icono = BASE_URL + 'assets/images/firmas/iconos/' + r.red + '.png';
                redes += `<a href="${esc(url)}" target="_blank" style="text-decoration:none;display:inline-block;margin-right:6px;">`
                    + `<img src="${esc(icono)}" width="${s.tamano_icono}" height="${s.tamano_icono}" alt="${esc(REDES[r.red])}" `
                    + `style="display:block;border:0;width:${s.tamano_icono}px;height:${s.tamano_icono}px;"></a>`;
            });

            let html = `<table cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;${fuente}"><tr>`;
            if (foto) {
                html += `<td valign="top" style="padding:0 14px 0 0;">`
                    + `<img src="${esc(foto)}" width="${d.foto.ancho}" alt="${esc(d.nombre)}" `
                    + `style="display:block;border:0;width:${d.foto.ancho}px;max-width:${d.foto.ancho}px;height:auto;border-radius:${radio};"></td>`;
            }
            html += `<td valign="top" style="padding:0;">`;
            if (d.nombre) {
                html += `<div style="${fuente}font-size:${s.tamano_nombre}px;line-height:1.3;font-weight:bold;color:${s.color_nombre};">${esc(d.nombre)}</div>`;
            }
            html += lineas;
            if (redes) {
                html += `<div style="padding-top:8px;">${redes}</div>`;
            }
            html += `</td></tr>`;

            const columnas = foto ? 2 : 1;
            if (banner) {
                let img = `<img src="${esc(banner)}" width="${d.banner.ancho}" alt="" `
                    + `style="display:block;border:0;width:${d.banner.ancho}px;max-width:100%;height:auto;">`;
                const enlace = enlaceSeguro(d.banner.enlace);
                if (enlace) img = `<a href="${esc(enlace)}" target="_blank">${img}</a>`;
                html += `<tr><td colspan="${columnas}" style="padding:12px 0 0 0;">${img}</td></tr>`;
            }
            if (d.aviso) {
                html += `<tr><td colspan="${columnas}" style="padding:12px 0 0 0;${fuente}font-size:11px;line-height:1.4;color:#888888;">`
                    + esc(d.aviso).replace(/\n/g, '<br>') + `</td></tr>`;
            }
            html += `</table>`;
            return html;
        }

        function actualizarVista() {
            preview.innerHTML = renderFirma(estado);
            document.getElementById('foto-ancho-valor').textContent = estado.foto.ancho;
            document.getElementById('banner-ancho-valor').textContent = estado.banner.ancho;
            document.getElementById('foto-miniatura').src = imagenAbsoluta(estado.foto.url) || 'assets/images/uploads/users/user-default.png';
            document.getElementById('banner-miniatura').src = imagenAbsoluta(estado.banner.url) || 'assets/images/uploads/users/user-default.png';
        }

        // ---------- Simple fields ----------
        function cargarCampos() {
            document.querySelectorAll('[data-campo]').forEach(el => {
                el.value = leer(el.dataset.campo) ?? '';
            });
        }

        document.querySelectorAll('[data-campo]').forEach(el => {
            el.addEventListener('input', () => {
                escribir(el.dataset.campo, 'numero' in el.dataset ? Number(el.value) : el.value);
                actualizarVista();
            });
        });

        document.querySelectorAll('[data-limpiar]').forEach(btn => {
            btn.addEventListener('click', () => {
                escribir(btn.dataset.limpiar, '');
                cargarCampos();
                actualizarVista();
            });
        });

        document.getElementById('select-fuente').innerHTML = FUENTES
            .map(f => `<option value="${esc(f)}">${esc(f.split(',')[0].replace(/'/g, ''))}</option>`)
            .join('');

        // ---------- Image upload ----------
        document.querySelectorAll('[data-subir]').forEach(input => {
            input.addEventListener('change', async () => {
                if (!input.files.length) return;
                const datos = new FormData();
                datos.append('imagen', input.files[0]);
                datos.append('tipo', input.dataset.subir.split('.')[0]);
                input.disabled = true;
                try {
                    const respuesta = await fetch('action/subir-imagen-firma.php', { method: 'POST', body: datos });
                    const cuerpo = await respuesta.text();
                    let resultado;
                    try {
                        resultado = JSON.parse(cuerpo);
                    } catch (e) {
                        throw new Error(`El servidor respondió con un error (HTTP ${respuesta.status}). Revisa el log de PHP del servidor.`);
                    }
                    if (!resultado.success) throw new Error(resultado.message);
                    escribir(input.dataset.subir, resultado.ruta);
                    cargarCampos();
                    actualizarVista();
                } catch (error) {
                    alert(error.message || 'No se pudo subir la imagen.');
                } finally {
                    input.disabled = false;
                    input.value = '';
                }
            });
        });

        // ---------- Dynamic lists (lines and social links) ----------
        function botonesOrden(indice, total) {
            return `<div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-light" data-accion="subir" data-indice="${indice}" ${indice === 0 ? 'disabled' : ''} title="Subir"><i class="ri-arrow-up-line"></i></button>
                <button type="button" class="btn btn-light" data-accion="bajar" data-indice="${indice}" ${indice === total - 1 ? 'disabled' : ''} title="Bajar"><i class="ri-arrow-down-line"></i></button>
                <button type="button" class="btn btn-light text-danger" data-accion="quitar" data-indice="${indice}" title="Quitar"><i class="ri-close-line"></i></button>
            </div>`;
        }

        function pintarLineas() {
            listaLineas.innerHTML = estado.lineas.map((l, i) => `
                <div class="lista-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-3"><input type="text" class="form-control form-control-sm" placeholder="Etiqueta" maxlength="50" data-prop="etiqueta" data-indice="${i}" value="${esc(l.etiqueta)}"></div>
                        <div class="col-md-4"><input type="text" class="form-control form-control-sm" placeholder="Texto" maxlength="200" data-prop="texto" data-indice="${i}" value="${esc(l.texto)}"></div>
                        <div class="col-md-3"><input type="text" class="form-control form-control-sm" placeholder="Enlace (opcional)" maxlength="500" data-prop="enlace" data-indice="${i}" value="${esc(l.enlace)}"></div>
                        <div class="col-md-2 text-end">${botonesOrden(i, estado.lineas.length)}</div>
                    </div>
                </div>`).join('');
            document.getElementById('agregar-linea').disabled = estado.lineas.length >= MAX_LINEAS;
        }

        function pintarRedes() {
            const opciones = Object.entries(REDES);
            listaRedes.innerHTML = estado.redes.map((r, i) => `
                <div class="lista-item">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-4 d-flex align-items-center gap-2">
                            <img class="icono-red" src="assets/images/firmas/iconos/${esc(r.red)}.png" alt="">
                            <select class="form-select form-select-sm" data-prop="red" data-indice="${i}">
                                ${opciones.map(([clave, nombre]) => `<option value="${clave}" ${clave === r.red ? 'selected' : ''}>${esc(nombre)}</option>`).join('')}
                            </select>
                        </div>
                        <div class="col-md-6"><input type="text" class="form-control form-control-sm" placeholder="https://..." maxlength="500" data-prop="url" data-indice="${i}" value="${esc(r.url)}"></div>
                        <div class="col-md-2 text-end">${botonesOrden(i, estado.redes.length)}</div>
                    </div>
                </div>`).join('');
            document.getElementById('agregar-red').disabled = estado.redes.length >= MAX_REDES;
        }

        function enlazarLista(contenedor, clave, pintar) {
            contenedor.addEventListener('input', e => {
                const el = e.target;
                if (!el.dataset.prop) return;
                estado[clave][Number(el.dataset.indice)][el.dataset.prop] = el.value;
                if (el.tagName === 'SELECT') pintar();
                actualizarVista();
            });
            contenedor.addEventListener('click', e => {
                const btn = e.target.closest('[data-accion]');
                if (!btn) return;
                const lista = estado[clave];
                const i = Number(btn.dataset.indice);
                if (btn.dataset.accion === 'quitar') lista.splice(i, 1);
                if (btn.dataset.accion === 'subir' && i > 0) [lista[i - 1], lista[i]] = [lista[i], lista[i - 1]];
                if (btn.dataset.accion === 'bajar' && i < lista.length - 1) [lista[i + 1], lista[i]] = [lista[i], lista[i + 1]];
                pintar();
                actualizarVista();
            });
        }

        enlazarLista(listaLineas, 'lineas', pintarLineas);
        enlazarLista(listaRedes, 'redes', pintarRedes);

        document.getElementById('agregar-linea').addEventListener('click', () => {
            estado.lineas.push({ etiqueta: '', texto: '', enlace: '' });
            pintarLineas();
            listaLineas.querySelector('.lista-item:last-child input[data-prop="texto"]').focus();
        });

        document.getElementById('agregar-red').addEventListener('click', () => {
            estado.redes.push({ red: 'linkedin', url: '' });
            pintarRedes();
            listaRedes.querySelector('.lista-item:last-child input[data-prop="url"]').focus();
        });

        // ---------- Copy to clipboard ----------
        function avisar(texto, ok) {
            mensajeCopia.className = 'small mt-2 ' + (ok ? 'text-success' : 'text-danger');
            mensajeCopia.textContent = texto;
        }

        // Fallback: copy the rendered DOM selection, which keeps formatting when pasted into Gmail
        function copiarSeleccion(nodo) {
            const rango = document.createRange();
            rango.selectNodeContents(nodo);
            const seleccion = window.getSelection();
            seleccion.removeAllRanges();
            seleccion.addRange(rango);
            const ok = document.execCommand('copy');
            seleccion.removeAllRanges();
            return ok;
        }

        document.getElementById('copiar-firma').addEventListener('click', async () => {
            const html = renderFirma(estado);
            try {
                if (!window.ClipboardItem || !navigator.clipboard?.write) throw new Error('sin ClipboardItem');
                await navigator.clipboard.write([new ClipboardItem({
                    'text/html': new Blob([html], { type: 'text/html' }),
                    'text/plain': new Blob([preview.innerText], { type: 'text/plain' })
                })]);
                avisar('Firma copiada. Ahora pégala en la configuración de Gmail.', true);
            } catch (e) {
                const ok = copiarSeleccion(preview);
                avisar(ok ? 'Firma copiada. Ahora pégala en la configuración de Gmail.'
                          : 'No se pudo copiar. Selecciona la vista previa y cópiala manualmente.', ok);
            }
        });

        document.getElementById('copiar-html').addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(renderFirma(estado));
                avisar('Código HTML copiado.', true);
            } catch (e) {
                avisar('No se pudo copiar el HTML.', false);
            }
        });

        // ---------- Save / reset ----------
        document.getElementById('form-firma').addEventListener('submit', e => {
            if (e.submitter && e.submitter.id === 'btn-restablecer') {
                if (!confirm('¿Restablecer la firma con los datos de tu perfil? Se perderán los cambios guardados.')) {
                    e.preventDefault();
                }
                return;
            }
            document.getElementById('input-datos').value = JSON.stringify(estado);
        });

        // ---------- Init ----------
        cargarCampos();
        pintarLineas();
        pintarRedes();
        actualizarVista();
    })();
    </script>

</body>
</html>
