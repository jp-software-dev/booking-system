-- Espacio para textos cifrados (MySQL / MariaDB). Solo necesario con DATA_ENCRYPTION_KEY.
ALTER TABLE recetas MODIFY diagnostico TEXT NOT NULL;
ALTER TABLE tratamientos MODIFY notas TEXT DEFAULT NULL;
