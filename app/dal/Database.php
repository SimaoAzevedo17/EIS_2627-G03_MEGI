<?php
/**
 * DAL - Single PDO connection shared by every DAO (Singleton pattern).
 * Every query in the project uses prepared statements, which prevents SQL injection.
 */
class Database
{
    private static ?PDO $connection = null;

    public static function getConnection(): PDO
    {
        if (self::$connection === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            self::$connection = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // errors become exceptions
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows as ['column' => value]
                PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements
            ]);
            // Use the same clock in PHP and MySQL.
            self::$connection->exec("SET time_zone = '" . date('P') . "'");
        }
        return self::$connection;
    }

    /**
     * Runs $work inside a transaction: commit if everything works,
     * rollback if any exception is thrown (nothing is half-saved).
     */
    public static function transaction(callable $work): mixed
    {
        $db = self::getConnection();
        $db->beginTransaction();
        try {
            $result = $work();
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
