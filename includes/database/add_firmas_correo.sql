-- Email signature module: one editable signature per user.
-- The generator form data (name, contact data, social links, image folder) is stored as JSON
-- and rendered to Gmail-compatible HTML in the browser (mi-firma.php).

CREATE TABLE IF NOT EXISTS `firmas_correo` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `datos` longtext NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_firmas_correo_usuario` (`usuario_id`),
  CONSTRAINT `firmas_correo_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
