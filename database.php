<?php
// /includes/database.php
class Database {
    private $host = 'localhost';
    private $db   = 'u9_derm';
    private $user = 'u9_derma';
    private $pass = 'ВашПароль'; // Замените на реальный!
    private $charset = 'utf8mb4';
    private $pdo;
    private $error;

    public function __construct() {
        $dsn = "mysql:host=$this->host;dbname=$this->db;charset=$this->charset";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $this->pdo = new PDO($dsn, $this->user, $this->pass, $options);
        } catch (\PDOException $e) {
            $this->error = $e->getMessage();
            die("Помилка підключення до БД: " . $this->error);
        }
    }

    // Безопасный запрос с подготовкой
    public function query($sql, $params = []) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    // Получить одну запись
    public function getRow($sql, $params = []) {
        return $this->query($sql, $params)->fetch();
    }

    // Получить все записи
    public function getRows($sql, $params = []) {
        return $this->query($sql, $params)->fetchAll();
    }

    // Вставить запись и вернуть ID
    public function insert($sql, $params = []) {
        $this->query($sql, $params);
        return $this->pdo->lastInsertId();
    }

    public function getPdo() {
        return $this->pdo;
    }
}

$db = new Database();
?>