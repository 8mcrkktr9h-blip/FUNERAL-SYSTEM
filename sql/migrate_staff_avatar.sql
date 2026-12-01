-- Profile picture (file name in uploads/avatars/) or initials-avatar color (#RRGGBB).
-- Run once in phpMyAdmin on the fis_main database.
ALTER TABLE staff
    ADD avatar_path VARCHAR(255) NULL AFTER email,
    ADD avatar_color CHAR(7) NULL AFTER avatar_path;
