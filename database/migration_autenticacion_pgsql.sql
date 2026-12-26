-- Verificación en dos pasos y confirmación de correo (PostgreSQL). En Supabase: SET search_path TO mediagenda;
CREATE TABLE dos_pasos (
    id_usuario  INTEGER PRIMARY KEY REFERENCES usuarios (id_usuario) ON DELETE CASCADE,
    secreto     VARCHAR(64) NOT NULL,
    ultimo_paso BIGINT NOT NULL DEFAULT 0,
    codigos     TEXT NOT NULL,
    activado_en TIMESTAMP NOT NULL
);

CREATE TABLE verificaciones_correo (
    id_paciente INTEGER PRIMARY KEY REFERENCES pacientes (id_paciente) ON DELETE CASCADE,
    token_hash  CHAR(64) NOT NULL UNIQUE,
    expira_en   TIMESTAMP NOT NULL
);
