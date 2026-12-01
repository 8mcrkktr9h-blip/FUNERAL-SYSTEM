-- The single "Notifications" permission was split into "User notifications" and
-- "System notifications". Remove any rows saved for the old one (they are no longer used).
DELETE FROM user_permissions WHERE permission = 'notifications';
