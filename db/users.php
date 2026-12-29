<?php
declare(strict_types=1);

require_once __DIR__ . '/tables.php';

/**
 * Finds a single user row in all_users by case-insensitive username.
 * Used in: api/auth.php (login, forgot_password)
 */
function users_find_by_username(string $userName): ?array
{
    return query_one(
        'SELECT * FROM ' . TBL_USERS . ' WHERE LOWER(user_name) = LOWER(?) LIMIT 1',
        [$userName]
    );
}
