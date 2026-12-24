-- Espacio para textos cifrados (PostgreSQL). En Supabase: SET search_path TO mediagenda;
ALTER TABLE recetas ALTER COLUMN diagnostico TYPE TEXT;
ALTER TABLE tratamientos ALTER COLUMN notas TYPE TEXT;
