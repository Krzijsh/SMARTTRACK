-- Add database-backed profile-picture storage to an existing SmartTrack database.
-- Select the correct database in phpMyAdmin before importing this migration.
SET @profile_picture_data_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='users'
      AND COLUMN_NAME='profile_picture_data'
);
SET @add_profile_picture_data = IF(@profile_picture_data_exists=0,
    'ALTER TABLE users ADD COLUMN profile_picture_data MEDIUMBLOB NULL',
    'SELECT 1');
PREPARE add_profile_picture_data_stmt FROM @add_profile_picture_data;
EXECUTE add_profile_picture_data_stmt;
DEALLOCATE PREPARE add_profile_picture_data_stmt;

SET @profile_picture_mime_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='users'
      AND COLUMN_NAME='profile_picture_mime'
);
SET @add_profile_picture_mime = IF(@profile_picture_mime_exists=0,
    'ALTER TABLE users ADD COLUMN profile_picture_mime VARCHAR(32) NULL',
    'SELECT 1');
PREPARE add_profile_picture_mime_stmt FROM @add_profile_picture_mime;
EXECUTE add_profile_picture_mime_stmt;
DEALLOCATE PREPARE add_profile_picture_mime_stmt;
