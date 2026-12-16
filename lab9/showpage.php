<?php

/**
 * Fetches one published page by its unique alias.
 *
 * @param PDO    $pdo   Database connection with read access to page_list.
 * @param string $alias Page alias to look up.
 * @return array|null Published page fields, or null when no page matches.
 */
function PokazPodstrone(PDO $pdo, string $alias): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, page_title, page_content
         FROM page_list
         WHERE alias = :alias AND status = 1
         LIMIT 1'
    );

    $stmt->execute([':alias' => $alias]);
    $row = $stmt->fetch();

    return $row ?: null;
}