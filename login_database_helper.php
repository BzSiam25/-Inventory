<?php

function login_database_read(PDO &$pdo, string $sql, array $parameters, callable $reconnect)
{
    try {
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
    } catch (PDOException $error) {
        $driverCode = (int) ($error->errorInfo[1] ?? $error->getCode());
        if (!in_array($driverCode, [2006, 2013], true)) {
            throw $error;
        }

        // Retry only the authentication read, before any session or audit write.
        $pdo = $reconnect();
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
    }

    return $statement->fetch(PDO::FETCH_ASSOC);
}
