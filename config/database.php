<?php

class Database
{
    private ?PDO $conn = null;

    public function getConnection(): PDO
    {
        if ($this->conn instanceof PDO) {
            return $this->conn;
        }

        $host = env_required('DB_HOST');
        $port = env_required('DB_PORT');
        $database = env_required('DB_DATABASE');
        $username = env_required('DB_USERNAME');
        $password = env_required('DB_PASSWORD');

        try {
            $this->conn = new PDO(
                "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );

            $offset = (new DateTime('now', new DateTimeZone(env_required('APP_TIMEZONE'))))->format('P');
            $this->conn->exec('SET time_zone = ' . $this->conn->quote($offset));
        } catch (PDOException $exception) {
            error_log('Database connection failed: ' . $exception->getMessage());

            http_response_code(500);
            exit('Koneksi database Concert Buddy gagal. Periksa service MySQL dan konfigurasi .env.');
        }

        return $this->conn;
    }
}

function db(): PDO
{
    static $pdo = null;

    if (!$pdo instanceof PDO) {
        $pdo = (new Database())->getConnection();
    }

    return $pdo;
}
