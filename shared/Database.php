<?php

class Database {
    private static ?PDO $instance = null;

    public static function connect(): PDO {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $host = getenv('DB_HOST') ?: 'postgres-db';
        $port = getenv('DB_PORT') ?: '5432';
        $db   = getenv('DB_NAME') ?: 'smart_assets';
        $user = getenv('DB_USER') ?: 'admin';
        $pass = getenv('DB_PASS') ?: 'localpassword';

        // Cloud Run mounts Cloud SQL Unix sockets at /cloudsql/<INSTANCE_CONNECTION_NAME>
        if (str_starts_with($host, '/')) {
            $dsn = "pgsql:host={$host};dbname={$db}";
        } else {
            $dsn = "pgsql:host={$host};port={$port};dbname={$db}";
        }

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            self::$instance = new PDO($dsn, $user, $pass, $options);
            return self::$instance;
        } catch (PDOException $e) {
            error_log("Database Connection Failed: " . $e->getMessage());
            throw new RuntimeException("Could not connect to the database.");
        }
    }
}