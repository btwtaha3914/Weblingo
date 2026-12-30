<?php

class Database
{
    private static $instance = null;
    private $pdo;

    public static function isPostgres()
    {
        return DATABASE_URL !== '';
    }

    private static function connectPostgres()
    {
        $u = parse_url(DATABASE_URL);
        if (!$u || empty($u['host']) || !isset($u['user'], $u['pass'])) {
            throw new RuntimeException('DATABASE_URL is not a complete postgresql:// address.');
        }
        $local = in_array($u['host'], array('127.0.0.1', 'localhost'), true);
        return new PDO(
            'pgsql:host=' . $u['host'] . ';port=' . ($u['port'] ?? 5432) . ';dbname=' . rawurldecode(ltrim($u['path'] ?? '/postgres', '/'))
                . ';sslmode=' . ($local ? 'prefer' : 'require') . ';connect_timeout=10',
            rawurldecode($u['user']),
            rawurldecode($u['pass']),
            array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                // Supabase's transaction pooler does not keep prepared statements.
                PDO::PGSQL_ATTR_DISABLE_PREPARES => true,
            )
        );
    }

    private function __construct()
    {
        if (self::isPostgres()) {
            $this->pdo = self::connectPostgres();
            return;
        }
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            // UTC everywhere: PHP writes UTC timestamps, so NOW() must match.
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET . ", time_zone = '+00:00'",
        );

        // Passwords to try: DB_PASS, then DB_PASS_FALLBACK if config.local.php sets
        // one (e.g. XAMPP's empty root password).
        $passwords = array(DB_PASS);
        $fallback = cfg('DB_PASS_FALLBACK', null);
        if ($fallback !== null && (string) $fallback !== DB_PASS) {
            $passwords[] = (string) $fallback;
        }
        foreach ($passwords as $i => $password) {
            try {
                $this->pdo = self::connect($dsn, $password, $options);
                return;
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== 1045 || $i === count($passwords) - 1) {
                    throw $e;
                }
            }
        }
    }

    private static function connect($dsn, $password, $options)
    {
        try {
            return new PDO($dsn, DB_USER, $password, $options);
        } catch (PDOException $e) {
            // Unknown database (e.g. a fresh XAMPP): create it once, then connect.
            if ((int) ($e->errorInfo[1] ?? 0) !== 1049 || !preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) {
                throw $e;
            }
            $server = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=' . DB_CHARSET, DB_USER, $password, $options);
            $server->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $server = null;
            return new PDO($dsn, DB_USER, $password, $options);
        }
    }

    public static function instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function pdo()
    {
        return self::instance()->pdo;
    }

    public static function unavailableMessage($error)
    {
        if (self::isPostgres()) {
            return 'Could not use the Supabase database. Check DATABASE_URL, and that the Supabase project is not paused.';
        }
        if ($error instanceof PDOException) {
            $code = (int) ($error->errorInfo[1] ?? 0);
            if ($code === 1049) {
                return 'The configured MySQL database does not exist. Create it or select an existing database in config.local.php.';
            }
            if ($code === 1044 || $code === 1045) {
                return 'MySQL denied access. Check the database username, password, and permissions.';
            }
            if (in_array($code, array(2002, 2003, 2006, 2013), true)) {
                return 'Could not reach MySQL. Check that it is running and verify the configured host and port.';
            }
        }
        return 'Could not use the MySQL database. Check the server log for details.';
    }

    public static function query($sql, $params = array())
    {
        $params = array_values($params);
        if (self::isPostgres()) {
            $sql = PostgresSql::translate($sql);
            foreach ($params as $i => $value) {
                if (is_string($value)) $params[$i] = str_replace("\0", '', $value); // not allowed in PostgreSQL text
            }
        }
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function all($sql, $params = array())
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function one($sql, $params = array())
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function scalar($sql, $params = array())
    {
        $value = self::query($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    public static function insert($sql, $params = array())
    {
        if (self::isPostgres()) {
            return self::query($sql . ' RETURNING id', $params)->fetchColumn();
        }
        self::query($sql, $params);
        return self::pdo()->lastInsertId();
    }

    public static function execute($sql, $params = array())
    {
        return self::query($sql, $params)->rowCount();
    }

    public static function transaction($callback)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
