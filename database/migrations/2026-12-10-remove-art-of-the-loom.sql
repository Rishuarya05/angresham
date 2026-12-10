-- AngResham — "The Art of the Loom" homepage section was replaced by "Shop the video"
-- (Admin → Homepage sections → Shop the video, setting `home_videos`).
-- Removes the old section's saved cards. Safe to run more than once.
-- After running it, the folder assets/uploads/loom/ (old card photos) can be deleted from the server.
DELETE FROM settings WHERE setting_key = 'home_loom';
