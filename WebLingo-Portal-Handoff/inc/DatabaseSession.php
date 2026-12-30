<?php

/**
 * Keeps sign-ins in MySQL. Used on Vercel, where requests may run on different
 * machines and session files are not shared between them.
 */
class DatabaseSession implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public static function register()
    {
        try {
            Database::pdo()->exec('CREATE TABLE IF NOT EXISTS `tool_sessions` (
                `id` CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY,
                `data` MEDIUMTEXT NOT NULL,
                `updated_at` INT UNSIGNED NOT NULL,
                KEY `updated_at` (`updated_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        } catch (Exception $e) {
            error_log('[weblingo] sessions are not shared: ' . $e->getMessage());
            return;
        }
        session_set_save_handler(new self(), true);
    }

    // The table holds a hash, so reading it does not give anyone a usable cookie.
    private static function key($id)
    {
        return hash('sha256', $id);
    }

    #[\ReturnTypeWillChange]
    public function open($path, $name) { return true; }

    #[\ReturnTypeWillChange]
    public function close() { return true; }

    #[\ReturnTypeWillChange]
    public function read($id)
    {
        $q = Database::pdo()->prepare('SELECT `data` FROM `tool_sessions` WHERE `id` = ? AND `updated_at` > ?');
        $q->execute(array(self::key($id), time() - 86400));
        $data = $q->fetchColumn();
        return $data === false ? '' : (string) base64_decode($data);
    }

    #[\ReturnTypeWillChange]
    public function write($id, $data)
    {
        if ($data === '') {
            return $this->destroy($id); // visitors of the public pages need no row
        }
        $q = Database::pdo()->prepare('REPLACE INTO `tool_sessions` (`id`, `data`, `updated_at`) VALUES (?, ?, ?)');
        return $q->execute(array(self::key($id), base64_encode($data), time()));
    }

    #[\ReturnTypeWillChange]
    public function destroy($id)
    {
        return Database::pdo()->prepare('DELETE FROM `tool_sessions` WHERE `id` = ?')->execute(array(self::key($id)));
    }

    #[\ReturnTypeWillChange]
    public function gc($max)
    {
        $q = Database::pdo()->prepare('DELETE FROM `tool_sessions` WHERE `updated_at` < ?');
        $q->execute(array(time() - 86400));
        return $q->rowCount();
    }

    #[\ReturnTypeWillChange]
    public function validateId($id)
    {
        return $this->read($id) !== '';
    }

    #[\ReturnTypeWillChange]
    public function updateTimestamp($id, $data)
    {
        return Database::pdo()->prepare('UPDATE `tool_sessions` SET `updated_at` = ? WHERE `id` = ?')->execute(array(time(), self::key($id)));
    }
}
