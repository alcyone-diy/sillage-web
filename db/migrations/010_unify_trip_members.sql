-- Unify all trip creators and crew members into trip_crew as equal participants
INSERT INTO trip_crew (trip_id, user_id, name, role)
SELECT
    t.id,
    t.user_id,
    u.username,
    CASE WHEN t.is_skipper = 1 THEN 'skipper' ELSE 'crew' END
FROM trips t
JOIN users u ON u.id = t.user_id
WHERE NOT EXISTS (
    SELECT 1 FROM trip_crew tc
    WHERE tc.trip_id = t.id AND tc.user_id = t.user_id
);
