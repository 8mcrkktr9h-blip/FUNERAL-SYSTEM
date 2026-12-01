<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

class DataStore {
    private static $instance = null;
    private $dataPath;
    private $pdo;
    private $useDb;

    private function __construct() {
        $this->dataPath = DATA_PATH;
        $this->useDb = true;
        $this->pdo = Database::getInstance()->getConnection();
        // JSON data path kept for export only (DB -> JSON sync for legacy pages)
        $this->dataPath = DATA_PATH;

    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new DataStore();
        }
        return self::$instance;
    }

    private function tableName($file) {
        return preg_replace('/[^a-z0-9_]/i', '', $file);
    }

    public function read($file) {
        if ($this->useDb) {
            try {
                $table = $this->tableName($file);
                $stmt = $this->pdo->prepare("SELECT * FROM `{$table}`");
                $stmt->execute();
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                error_log("DB read failed for {$file}: " . $e->getMessage());
                throw $e; // Pure DB mode - no fallback
            }

        }

        $filePath = $this->dataPath . $file . '.json';
        if (!file_exists($filePath)) {
            return [];
        }
        $content = file_get_contents($filePath);
        return json_decode($content, true) ?? [];
    }

    public function find($file, $conditions) {
        if ($this->useDb) {
            try {
                $table = $this->tableName($file);
                $where = [];
                $params = [];
                foreach ($conditions as $k => $v) {
                    $where[] = "`$k` = :$k";
                    $params[":$k"] = $v;
                }
                $whereSql = empty($where) ? '1' : implode(' AND ', $where);
                $stmt = $this->pdo->prepare("SELECT * FROM `{$table}` WHERE $whereSql");
                $stmt->execute($params);
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                error_log("DB find failed for {$file}: " . $e->getMessage());
                throw $e; // Pure DB mode - no fallback
            }

        }

        $data = $this->read($file);
        return array_filter($data, function($item) use ($conditions) {
            foreach ($conditions as $key => $value) {
                if (!isset($item[$key]) || $item[$key] != $value) {
                    return false;
                }
            }
            return true;
        });
    }

    public function findOne($file, $conditions) {
        $results = $this->find($file, $conditions);
        return !empty($results) ? reset($results) : null;
    }

    public function insert($file, $data) {
        if ($this->useDb) {
            try {
                $table = $this->tableName($file);
                $cols = array_keys($data);
                $placeholders = array_map(function($c){ return ':' . $c; }, $cols);
                $sql = "INSERT INTO `{$table}` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', $placeholders) . ")";
                $stmt = $this->pdo->prepare($sql);
                foreach ($data as $k => $v) {
                    $stmt->bindValue(':' . $k, $v);
                }
                $res = $stmt->execute();
                if ($res) {
                    $id = (int)$this->pdo->lastInsertId();
                    // Optional export to JSON for legacy sync
                    try {
                        $this->exportTableToJson($file);
                    } catch (Exception $e) {
                        error_log("Failed to export {$file} to JSON after insert: " . $e->getMessage());
                    }
                    return $id;
                }
                return false;
            } catch (Exception $e) {
                error_log("DB insert failed for {$file}: " . $e->getMessage());
                throw $e; // Pure DB mode - no fallback
            }

        }

        $all = $this->read($file);
        $maxId = 0;
        foreach ($all as $item) {
            if (isset($item['id']) && $item['id'] > $maxId) {
                $maxId = $item['id'];
            }
        }
        $data['id'] = $maxId + 1;
        $data['created_at'] = date(DATETIME_FORMAT);
        $data['updated_at'] = date(DATETIME_FORMAT);
        $all[] = $data;
        $this->write($file, $all);
        return $data['id'];
    }

    public function update($file, $id, $data) {
        if ($this->useDb) {
            try {
                $table = $this->tableName($file);
                $sets = [];
                $params = [':id' => $id];
                foreach ($data as $k => $v) {
                    $sets[] = "`$k` = :$k";
                    $params[":$k"] = $v;
                }
                $sets[] = "`updated_at` = :__updated_at";
                $params[':__updated_at'] = date(DATETIME_FORMAT);
                $sql = "UPDATE `{$table}` SET " . implode(', ', $sets) . " WHERE `id` = :id";
                $stmt = $this->pdo->prepare($sql);
                $res = $stmt->execute($params);
                if ($res) {
                    // Optional export to JSON for legacy sync
                    try {
                        $this->exportTableToJson($file);
                    } catch (Exception $e) {
                        error_log("Failed to export {$file} to JSON after update: " . $e->getMessage());
                    }
                }
                return $res;
            } catch (Exception $e) {
                error_log("DB update failed for {$file}: " . $e->getMessage());
                throw $e; // Pure DB mode - no fallback
            }

        }

        $all = $this->read($file);
        $updated = false;
        foreach ($all as $key => $item) {
            if (isset($item['id']) && $item['id'] == $id) {
                $all[$key] = array_merge($item, $data);
                $all[$key]['updated_at'] = date(DATETIME_FORMAT);
                $updated = true;
                break;
            }
        }
        if ($updated) {
            $this->write($file, $all);
        }
        return $updated;
    }

    public function delete($file, $id) {
        if ($this->useDb) {
            try {
                $table = $this->tableName($file);
                $stmt = $this->pdo->prepare("DELETE FROM `{$table}` WHERE `id` = :id");
                $res = $stmt->execute([':id' => $id]);
                if ($res) {
                    // Optional export to JSON for legacy sync
                    try {
                        $this->exportTableToJson($file);
                    } catch (Exception $e) {
                        error_log("Failed to export {$file} to JSON after delete: " . $e->getMessage());
                    }
                }
                return $res;
            } catch (Exception $e) {
                error_log("DB delete failed for {$file}: " . $e->getMessage());
                throw $e; // Pure DB mode - no fallback
            }

        }

        $all = $this->read($file);
        $deleted = false;
        foreach ($all as $key => $item) {
            if (isset($item['id']) && $item['id'] == $id) {
                unset($all[$key]);
                $deleted = true;
                break;
            }
        }
        if ($deleted) {
            $this->write($file, array_values($all));
        }
        return $deleted;
    }

    public function write($file, $data) {
        $filePath = $this->dataPath . $file . '.json';
        $content = json_encode($data, JSON_PRETTY_PRINT);
        return file_put_contents($filePath, $content) !== false;
    }

    private function exportTableToJson($file) {
        if (!$this->useDb || !$this->pdo) {
            throw new Exception('DB not available for export');
        }

        $table = $this->tableName($file);
        $stmt = $this->pdo->prepare("SELECT * FROM `{$table}`");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Ensure data directory exists
        if (!is_dir($this->dataPath)) {
            mkdir($this->dataPath, 0755, true);
        }

        $filePath = $this->dataPath . $file . '.json';
        $content = json_encode($rows, JSON_PRETTY_PRINT);
        if (file_put_contents($filePath, $content) === false) {
            throw new Exception('Failed to write JSON file: ' . $filePath);
        }
        return true;
    }

    // Prevent cloning
    private function __clone() {}

    // Prevent unserialize
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
}
