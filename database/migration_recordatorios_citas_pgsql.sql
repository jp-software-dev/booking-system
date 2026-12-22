-- Recordatorios de citas (PostgreSQL). En Supabase: SET search_path TO mediagenda;
CREATE TABLE recordatorios_citas (
    id_cita     INTEGER NOT NULL REFERENCES citas (id_cita) ON DELETE CASCADE,
    fecha_cita  DATE NOT NULL,
    hora_inicio TIME NOT NULL,
    enviado_en  TIMESTAMP NOT NULL,
    PRIMARY KEY (id_cita, fecha_cita, hora_inicio)
);
