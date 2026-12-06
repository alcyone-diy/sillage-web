-- Unify all boat owners and co-owners into boat_coowners as equal members
INSERT OR IGNORE INTO boat_coowners (boat_id, user_id)
SELECT id, user_id FROM boats WHERE user_id IS NOT NULL;
