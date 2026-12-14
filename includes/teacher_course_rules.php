<?php

/** Règles communes de gestion des cours par l'enseignant. */

function teacher_get_owned_course(PDO $pdo, int $courseId, int $teacherId): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM courses WHERE id = ? AND teacher_id = ? LIMIT 1");
    $stmt->execute([$courseId, $teacherId]);
    $course = $stmt->fetch(PDO::FETCH_ASSOC);
    return $course ?: null;
}

function teacher_course_can_add_content(string $status): bool
{
    return in_array($status, ['draft', 'rejected', 'published', 'archived'], true);
}

function teacher_course_can_edit_course(string $status): bool
{
    return in_array($status, ['draft', 'rejected'], true);
}

function teacher_course_can_delete_course(string $status): bool
{
    return in_array($status, ['draft', 'rejected'], true);
}

function teacher_course_can_edit_section(array $course, array $section): bool
{
    if (in_array($course['status'], ['draft', 'rejected', 'published'], true)) {
        return true;
    }
    return $course['status'] === 'archived' && (int)($section['is_archive_addition'] ?? 0) === 1;
}

function teacher_course_can_delete_section(array $course, array $section): bool
{
    if (in_array($course['status'], ['draft', 'rejected'], true)) {
        return true;
    }
    return $course['status'] === 'archived' && (int)($section['is_archive_addition'] ?? 0) === 1;
}

function teacher_course_can_edit_lesson(array $course, array $lesson): bool
{
    if (in_array($course['status'], ['draft', 'rejected', 'published'], true)) {
        return true;
    }
    return $course['status'] === 'archived' && (int)($lesson['is_archive_addition'] ?? 0) === 1;
}

function teacher_course_can_delete_lesson(array $course, array $lesson): bool
{
    if (in_array($course['status'], ['draft', 'rejected'], true)) {
        return true;
    }
    return $course['status'] === 'archived' && (int)($lesson['is_archive_addition'] ?? 0) === 1;
}

