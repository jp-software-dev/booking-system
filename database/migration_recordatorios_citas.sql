-- Recordatorios de citas (MySQL / MariaDB).
CREATE TABLE recordatorios_citas (
    id_cita     INT(11) NOT NULL,
    fecha_cita  DATE NOT NULL,
    hora_inicio TIME NOT NULL,
    enviado_en  DATETIME NOT NULL,
    PRIMARY KEY (id_cita, fecha_cita, hora_inicio),
    CONSTRAINT fk_recordatorio_cita FOREIGN KEY (id_cita) REFERENCES citas (id_cita) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
