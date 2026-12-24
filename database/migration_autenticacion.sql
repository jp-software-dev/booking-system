-- Verificación en dos pasos y confirmación de correo (MySQL / MariaDB).
-- Solo se usan con TWO_FACTOR=true o EMAIL_VERIFICATION=true.
CREATE TABLE dos_pasos (
    id_usuario  INT(11) NOT NULL,
    secreto     VARCHAR(64) NOT NULL,
    ultimo_paso BIGINT NOT NULL DEFAULT 0,
    codigos     TEXT NOT NULL,
    activado_en DATETIME NOT NULL,
    PRIMARY KEY (id_usuario),
    CONSTRAINT fk_dos_pasos_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE verificaciones_correo (
    id_paciente INT(11) NOT NULL,
    token_hash  CHAR(64) NOT NULL,
    expira_en   DATETIME NOT NULL,
    PRIMARY KEY (id_paciente),
    UNIQUE KEY uq_verificacion_token (token_hash),
    CONSTRAINT fk_verificacion_paciente FOREIGN KEY (id_paciente) REFERENCES pacientes (id_paciente) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
