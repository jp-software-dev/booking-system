-- Cola de trabajos en segundo plano (MySQL / MariaDB). Solo se usa con MAIL_QUEUE=true.
CREATE TABLE trabajos (
    id_trabajo      INT(11) NOT NULL AUTO_INCREMENT,
    tipo            VARCHAR(40) NOT NULL,
    datos           MEDIUMTEXT NULL,
    intentos        INT(11) NOT NULL DEFAULT 0,
    disponible_en   DATETIME NOT NULL,
    reserva         CHAR(32) NULL,
    reservado_hasta DATETIME NULL,
    error           VARCHAR(255) NULL,
    fallido_en      DATETIME NULL,
    creado_en       DATETIME NOT NULL,
    PRIMARY KEY (id_trabajo),
    KEY idx_trabajos_pendientes (fallido_en, disponible_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
