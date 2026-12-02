-- Email signature images stored in the database (no filesystem write permissions needed).
-- One row per user and slot: uploading a new image replaces the previous one.
-- The token is generated once per slot and keeps the public URL stable, so signatures
-- already pasted in Gmail show the new image instead of a broken one.

CREATE TABLE IF NOT EXISTS `firmas_imagenes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `tipo` enum('foto','banner') NOT NULL,
  `token` char(32) NOT NULL,
  `mime` varchar(20) NOT NULL,
  `contenido` mediumblob NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_firmas_imagenes_usuario_tipo` (`usuario_id`, `tipo`),
  UNIQUE KEY `uk_firmas_imagenes_token` (`token`),
  CONSTRAINT `firmas_imagenes_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
