-- Existing video_lms databases: widen direct media URLs for S3 signed links.
ALTER TABLE lessons
  MODIFY video_url VARCHAR(4096) NOT NULL;

-- Broaden the initial demo-only setting without overriding custom provider choices.
UPDATE admin_settings
SET setting_value = 'youtube,vimeo,mp4'
WHERE setting_key = 'allowed_video_providers'
  AND setting_value = 'mp4';
