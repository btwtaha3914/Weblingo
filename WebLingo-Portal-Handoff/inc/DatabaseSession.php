<?php

/**
 * Keeps sign-ins in the database. Used on Vercel, where requests may run on different
 * machines and session files are not shared between them.
 */
class DatabaseSession implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public static function register()
    {
        try {
            if (Database::isPostgres()) {
                Installer::ensure();
            } else {
                Database::pdo()->exec('CREATE TABLE IF NOT EXISTS `tool_sessions` (
                    `id` CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY,
                    `data` MEDIUMTEXT NOT NULL,
                    `updated_at` INT UNSIGNED NOT NULL,
                    KEY `updated_at` (`updated_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            }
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
        $data = Database::scalar('SELECT data FROM tool_sessions WHERE id = ? AND updated_at > ?', array(self::key($id), time() - 86400));
        return $data === null ? '' : (string) base64_decode($data);
    }

    #[\ReturnTypeWillChange]
    public function write($id, $data)
    {
        if ($data === '') {
            return $this->destroy($id); // visitors of the public pages need no row
        }
        Database::execute(
            'INSERT INTO tool_sessions (id, data, updated_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = VALUES(updated_at)',
            array(self::key($id), base64_encode($data), time())
        );
        return true;
    }

    #[\ReturnTypeWillChange]
    public function destroy($id)
    {
        Database::execute('DELETE FROM tool_sessions WHERE id = ?', array(self::key($id)));
        return true;
    }

    #[\ReturnTypeWillChange]
    public function gc($max)
    {
        return Database::execute('DELETE FROM tool_sessions WHERE updated_at < ?', array(time() - 86400));
    }

    #[\ReturnTypeWillChange]
    public function validateId($id)
    {
        return $this->read($id) !== '';
    }

    #[\ReturnTypeWillChange]
    public function updateTimestamp($id, $data)
    {
        Database::execute('UPDATE tool_sessions SET updated_at = ? WHERE id = ?', array(time(), self::key($id)));
        return true;
    }
}
