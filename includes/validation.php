<?php
declare(strict_types=1);

function is_valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function is_valid_password(string $password): bool
{
    return strlen($password) >= 8;
}

function clean_text(?string $value): string
{
    return trim((string)$value);
}

function post_string(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key])
        ? trim($_POST[$key])
        : '';
}
