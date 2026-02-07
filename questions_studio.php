<?php
// /admin/questions_studio.php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/admin-functions.php';
requireAdmin();

$pageTitle = "Питання для тату-студій";

// Обробка дій
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken($csrfToken)) {
        die('Невалідний CSRF токен');
    }
    
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_question') {
        $data = [
            'question_id' => trim($_POST['question_id']),
            'module' => intval($_POST['module']),
            'question_text' => trim($_POST['question_text']),
            'option_a' => trim($_POST['option_a']),
            'option_b' => trim($_POST['option_b']),
            'option_c' => trim($_POST['option_c']),
            'option_d' => trim($_POST['option_d']),
            'correct_option' => strtoupper(trim($_POST['correct_option'])),
            'difficulty' => strtoupper(trim($_POST['difficulty'])),
            'is_active' => isset($_POST['is_active']) ? 1 : 0
        ];
        
        // Валідація
        if (!in_array($data['correct_option'], ['A', 'B', 'C', 'D'])) {
            $message = '<div class="alert error">Правильна відповідь має бути A, B, C або D</div>';
        } elseif (!in_array($data['difficulty'], ['A', 'B', 'C'])) {
            $message = '<div class="alert error">Рівень складності має бути A, B або C</div>';
        } elseif (!preg_match('/^DS-TS-\d{3}$/', $data['question_id'])) {
            $message = '<div class="alert error">ID питання має формат DS-TS-XXX</div>';
        } else {
            // Перевірка на унікальність ID
            $exists = $db->getRow("SELECT id FROM exam_questions WHERE question_id = ? AND exam_type = 'studio'", [$data['question_id']]);
            if ($exists) {
                $message = '<div class="alert error">Питання з таким ID вже існує</div>';
            } else {
                $sql = "INSERT INTO exam_questions (exam_type, question_id, module, question_text, option_a, option_b, option_c, option_d, correct_option, difficulty, is_active) 
                        VALUES ('studio', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $db->query($sql, [
                    $data['question_id'], $data['module'], $data['question_text'],
                    $data['option_a'], $data['option_b'], $data['option_c'], $data['option_d'],
                    $data['correct_option'], $data['difficulty'], $data['is_active']
                ]);
                $message = '<div class="alert success">Питання додано успішно!</div>';
            }
        }
    } elseif ($action === 'update_question') {
        $questionId = intval($_POST['id']);
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        
        $db->query("UPDATE exam_questions SET is_active = ? WHERE id = ? AND exam_type = 'studio'", [$isActive, $questionId]);
        $message = '<div class="alert success">Статус питання оновлено!</div>';
    } elseif ($action === 'delete_question') {
        $questionId = intval($_POST['id']);
        $db->query("DELETE FROM exam_questions WHERE id = ? AND exam_type = 'studio'", [$questionId]);
        $message = '<div class="alert success">Питання видалено!</div>';
    }
}

// Фільтри
$moduleFilter = isset($_GET['module']) ? intval($_GET['module']) : 0;
$difficultyFilter = $_GET['difficulty'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$where = ["exam_type = 'studio'"];
$params = [];

if ($moduleFilter > 0) {
    $where[] = "module = ?";
    $params[] = $moduleFilter;
}

if (in_array($difficultyFilter, ['A', 'B', 'C'])) {
    $where[] = "difficulty = ?";
    $params[] = $difficultyFilter;
}

if ($statusFilter === 'active') {
    $where[] = "is_active = 1";
} elseif ($statusFilter === 'inactive') {
    $where[] = "is_active = 0";
}

$whereSQL = $where ? "WHERE " . implode(" AND ", $where) : "";

// Пагінація
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$total = $db->getRow("SELECT COUNT(*) as count FROM exam_questions $whereSQL", $params)['count'];
$totalPages = ceil($total / $perPage);

$paramsPaginated = array_merge($params, [$perPage, $offset]);
$questions = $db->getRows("SELECT * FROM exam_questions $whereSQL ORDER BY module, question_id LIMIT ? OFFSET ?", $paramsPaginated);

// Статистика
$stats = $db->getRows("
    SELECT 
        module,
        COUNT(*) as total,
        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN difficulty = 'A' THEN 1 ELSE 0 END) as level_a,
        SUM(CASE WHEN difficulty = 'B' THEN 1 ELSE 0 END) as level_b,
        SUM(CASE WHEN difficulty = 'C' THEN 1 ELSE 0 END) as level_c
    FROM exam_questions 
    WHERE exam_type = 'studio'
    GROUP BY module
    ORDER BY module
");

$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | DERMASAFE Admin</title>
    <link rel="stylesheet" href="/dermasafe.com.ua/assets/css/style.css">
    <style>
        .admin-container { display: flex; min-height: 100vh; }
        .admin-sidebar { width: 250px; background: #2c3e50; color: white; padding: 20px; }
        .admin-content { flex: 1; padding: 30px; background: #f5f6fa; }
        .admin-nav { display: flex; flex-direction: column; gap: 10px; }
        .admin-nav a { color: #ecf0f1; text-decoration: none; padding: 12px 15px; border-radius: 5px; transition: 0.3s; }
        .admin-nav a:hover, .admin-nav a.active { background: #34495e; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin: 20px 0; }
        .stat-card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .module-title { color: #42947b; font-weight: bold; margin-bottom: 5px; }
        
        .filters { background: white; padding: 20px; border-radius: 10px; margin: 20px 0; display: flex; gap: 15px; flex-wrap: wrap; align-items: center; }
        .filters select, .filters input { padding: 8px 12px; border: 1px solid #ddd; border-radius: 5px; }
        .filters button { background: #42947b; color: white; border: none; padding: 8px 20px; border-radius: 5px; cursor: pointer; }
        
        .questions-table { width: 100%; background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin: 20px 0; }
        .questions-table th, .questions-table td { padding: 12px 15px; border-bottom: 1px solid #eee; text-align: left; }
        .questions-table th { background: #f8f9fa; font-weight: 600; }
        .questions-table tr:hover { background: #f9f9f9; }
        
        .badge { display: inline-block; padding: 3px 8px; border-radius: 12px; font-size: 0.8em; font-weight: 500; }
        .badge-active { background: #d4edda; color: #155724; }
        .badge-inactive { background: #f8d7da; color: #721c24; }
        .badge-module { background: #cce5ff; color: #004085; }
        .badge-a { background: #d1ecf1; color: #0c5460; }
        .badge-b { background: #fff3cd; color: #856404; }
        .badge-c { background: #f8d7da; color: #721c24; }
        
        .form-modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; }
        .modal-content { background: white; width: 90%; max-width: 700px; margin: 50px auto; padding: 30px; border-radius: 10px; max-height: 90vh; overflow-y: auto; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 500; color: #333; }
        .form-control { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box; }
        textarea.form-control { min-height: 100px; resize: vertical; }
        .btn { padding: 10px 20px; border-radius: 5px; border: none; cursor: pointer; font-weight: 500; }
        .btn-primary { background: #42947b; color: white; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-sm { padding: 5px 10px; font-size: 0.9em; }
        
        .pagination { display: flex; gap: 8px; justify-content: center; margin-top: 30px; }
        .pagination a { padding: 8px 15px; background: white; border-radius: 5px; text-decoration: none; color: #42947b; border: 1px solid #ddd; }
        .pagination a.active { background: #42947b; color: white; border-color: #42947b; }
        
        @media (max-width: 768px) {
            .admin-container { flex-direction: column; }
            .admin-sidebar { width: 100%; }
            .questions-table { font-size: 0.9em; }
            .questions-table th, .questions-table td { padding: 8px 10px; }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-sidebar">
            <h2 style="margin-bottom: 30px;">DERMASAFE Admin</h2>
            <?php 
            $navItems = [
                'dashboard' => ['url' => 'index.php', 'icon' => '📊', 'title' => 'Дашборд'],
                'users' => ['url' => 'users.php', 'icon' => '👥', 'title' => 'Користувачі'],
                'questions_master' => ['url' => 'questions_master.php', 'icon' => '❓', 'title' => 'Питання (майстри)'],
                'questions_studio' => ['url' => 'questions_studio.php', 'icon' => '🏢', 'title' => 'Питання (студії)', 'active' => true],
                'applications' => ['url' => 'applications.php', 'icon' => '📋', 'title' => 'Заявки'],
                'certificates' => ['url' => 'certificates.php', 'icon' => '📜', 'title' => 'Сертифікати'],
                'payments' => ['url' => 'payments.php', 'icon' => '💰', 'title' => 'Платежі'],
                'settings' => ['url' => 'settings.php', 'icon' => '⚙️', 'title' => 'Налаштування'],
            ];
            
            echo '<nav class="admin-nav">';
            foreach ($navItems as $key => $item) {
                $activeClass = isset($item['active']) ? 'active' : '';
                echo sprintf(
                    '<a href="%s" class="%s">%s %s</a>',
                    $item['url'],
                    $activeClass,
                    $item['icon'],
                    $item['title']
                );
            }
            echo '</nav>';
            ?>
            <div style="margin-top: auto; padding-top: 30px; font-size: 0.9em; color: #95a5a6;">
                <p>Адмін: <?php echo htmlspecialchars($_SESSION['user_email']); ?></p>
                <a href="/dermasafe.com.ua/includes/logout.php" style="color: #e74c3c;">Вийти</a>
            </div>
        </div>
        
        <div class="admin-content">
            <h1><?php echo $pageTitle; ?></h1>
            
            <?php echo $message; ?>
            
            <!-- Статистика модулів -->
            <div class="stats-grid">
                <?php foreach ($stats as $stat): ?>
                <div class="stat-card">
                    <div class="module-title">Модуль <?php echo $stat['module']; ?></div>
                    <div>Всього: <?php echo $stat['total']; ?></div>
                    <div>Активних: <?php echo $stat['active']; ?></div>
                    <div style="font-size: 0.9em; color: #666; margin-top: 8px;">
                        A: <?php echo $stat['level_a']; ?> | 
                        B: <?php echo $stat['level_b']; ?> | 
                        C: <?php echo $stat['level_c']; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Фільтри -->
            <div class="filters">
                <form method="GET">
                    <select name="module">
                        <option value="">Всі модулі</option>
                        <option value="1" <?php echo $moduleFilter == 1 ? 'selected' : ''; ?>>1 - Організація та управління</option>
                        <option value="2" <?php echo $moduleFilter == 2 ? 'selected' : ''; ?>>2 - Санітарні умови та контроль</option>
                        <option value="3" <?php echo $moduleFilter == 3 ? 'selected' : ''; ?>>3 - Персонал та документообіг</option>
                        <option value="4" <?php echo $moduleFilter == 4 ? 'selected' : ''; ?>>4 - Ризики та етика</option>
                    </select>
                    
                    <select name="difficulty">
                        <option value="">Всі рівні</option>
                        <option value="A" <?php echo $difficultyFilter === 'A' ? 'selected' : ''; ?>>Рівень A</option>
                        <option value="B" <?php echo $difficultyFilter === 'B' ? 'selected' : ''; ?>>Рівень B</option>
                        <option value="C" <?php echo $difficultyFilter === 'C' ? 'selected' : ''; ?>>Рівень C</option>
                    </select>
                    
                    <select name="status">
                        <option value="">Всі статуси</option>
                        <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Активні</option>
                        <option value="inactive" <?php echo $statusFilter === 'inactive' ? 'selected' : ''; ?>>Неактивні</option>
                    </select>
                    
                    <button type="submit">Фільтрувати</button>
                    <a href="questions_studio.php" style="color: #666; margin-left: 10px;">Скинути</a>
                </form>
                
                <button onclick="openModal()" style="margin-left: auto; background: #42947b; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer;">
                    ➕ Додати питання
                </button>
            </div>
            
            <!-- Таблиця питань -->
            <div style="overflow-x: auto;">
                <table class="questions-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Модуль</th>
                            <th>Питання</th>
                            <th>Варіанти</th>
                            <th>Правильна</th>
                            <th>Рівень</th>
                            <th>Статус</th>
                            <th>Дії</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($questions as $q): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($q['question_id']); ?></strong></td>
                            <td><span class="badge badge-module">Модуль <?php echo $q['module']; ?></span></td>
                            <td style="max-width: 300px;"><?php echo htmlspecialchars(substr($q['question_text'], 0, 100)) . (strlen($q['question_text']) > 100 ? '...' : ''); ?></td>
                            <td style="font-size: 0.9em; max-width: 250px;">
                                A: <?php echo htmlspecialchars(substr($q['option_a'], 0, 30)); ?><br>
                                B: <?php echo htmlspecialchars(substr($q['option_b'], 0, 30)); ?>
                            </td>
                            <td><strong style="color: #27ae60;"><?php echo $q['correct_option']; ?></strong></td>
                            <td>
                                <span class="badge badge-<?php echo strtolower($q['difficulty']); ?>">
                                    Рівень <?php echo $q['difficulty']; ?>
                                </span>
                            </td>
                            <td>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="update_question">
                                    <input type="hidden" name="id" value="<?php echo $q['id']; ?>">
                                    <label style="cursor: pointer;">
                                        <input type="checkbox" name="is_active" value="1" 
                                            <?php echo $q['is_active'] ? 'checked' : ''; ?> 
                                            onchange="this.form.submit()">
                                        <span class="badge <?php echo $q['is_active'] ? 'badge-active' : 'badge-inactive'; ?>">
                                            <?php echo $q['is_active'] ? 'Активне' : 'Неактивне'; ?>
                                        </span>
                                    </label>
                                </form>
                            </td>
                            <td>
                                <button onclick="editQuestion(<?php echo htmlspecialchars(json_encode($q)); ?>)" 
                                        class="btn btn-primary btn-sm">Редагувати</button>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Видалити це питання?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="action" value="delete_question">
                                    <input type="hidden" name="id" value="<?php echo $q['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Видалити</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Пагінація -->
            <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php 
                $startPage = max(1, $page - 2);
                $endPage = min($totalPages, $page + 2);
                
                if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?><?php echo $moduleFilter ? '&module=' . $moduleFilter : ''; ?><?php echo $difficultyFilter ? '&difficulty=' . $difficultyFilter : ''; ?><?php echo $statusFilter ? '&status=' . $statusFilter : ''; ?>">‹</a>
                <?php endif;
                
                for ($i = $startPage; $i <= $endPage; $i++): ?>
                    <a href="?page=<?php echo $i; ?><?php echo $moduleFilter ? '&module=' . $moduleFilter : ''; ?><?php echo $difficultyFilter ? '&difficulty=' . $difficultyFilter : ''; ?><?php echo $statusFilter ? '&status=' . $statusFilter : ''; ?>"
                       class="<?php echo $i == $page ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor;
                
                if ($page < $totalPages): ?>
                    <a href="?page=<?php echo $page + 1; ?><?php echo $moduleFilter ? '&module=' . $moduleFilter : ''; ?><?php echo $difficultyFilter ? '&difficulty=' . $difficultyFilter : ''; ?><?php echo $statusFilter ? '&status=' . $statusFilter : ''; ?>">›</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Модальне вікно додавання/редагування -->
    <div id="questionModal" class="form-modal">
        <div class="modal-content">
            <h2 id="modalTitle">Додати нове питання</h2>
            <form id="questionForm" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" id="formAction" value="add_question">
                <input type="hidden" name="id" id="questionId" value="">
                
                <div class="form-group">
                    <label for="question_id">ID питання *</label>
                    <input type="text" id="question_id" name="question_id" class="form-control" required 
                           pattern="DS-TS-\d{3}" placeholder="DS-TS-001">
                    <small>Формат: DS-TS-XXX</small>
                </div>
                
                <div class="form-group">
                    <label for="module">Модуль *</label>
                    <select id="module" name="module" class="form-control" required>
                        <option value="">Виберіть модуль</option>
                        <option value="1">1 - Організація та управління студією</option>
                        <option value="2">2 - Санітарні умови та контроль безпеки</option>
                        <option value="3">3 - Персонал, відповідальність та документообіг</option>
                        <option value="4">4 - Ризики, етика та взаємодія з клієнтами</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="question_text">Текст питання *</label>
                    <textarea id="question_text" name="question_text" class="form-control" required rows="3"></textarea>
                </div>
                
                <div class="form-group">
                    <label for="option_a">Варіант A *</label>
                    <input type="text" id="option_a" name="option_a" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="option_b">Варіант B *</label>
                    <input type="text" id="option_b" name="option_b" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="option_c">Варіант C *</label>
                    <input type="text" id="option_c" name="option_c" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="option_d">Варіант D *</label>
                    <input type="text" id="option_d" name="option_d" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="correct_option">Правильна відповідь *</label>
                    <select id="correct_option" name="correct_option" class="form-control" required>
                        <option value="">Виберіть правильну відповідь</option>
                        <option value="A">A</option>
                        <option value="B">B</option>
                        <option value="C">C</option>
                        <option value="D">D</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="difficulty">Рівень складності *</label>
                    <select id="difficulty" name="difficulty" class="form-control" required>
                        <option value="">Виберіть рівень</option>
                        <option value="A">A - Базовий</option>
                        <option value="B">B - Професійний</option>
                        <option value="C">C - Підвищений</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 10px;">
                        <input type="checkbox" id="is_active" name="is_active" value="1" checked>
                        <span>Активне питання</span>
                    </label>
                </div>
                
                <div style="display: flex; gap: 15px; margin-top: 30px;">
                    <button type="submit" class="btn btn-primary">Зберегти</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Скасувати</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function openModal() {
            document.getElementById('questionModal').style.display = 'block';
            document.getElementById('modalTitle').textContent = 'Додати нове питання';
            document.getElementById('formAction').value = 'add_question';
            document.getElementById('questionForm').reset();
            document.getElementById('questionId').value = '';
        }
        
        function closeModal() {
            document.getElementById('questionModal').style.display = 'none';
        }
        
        function editQuestion(question) {
            document.getElementById('questionModal').style.display = 'block';
            document.getElementById('modalTitle').textContent = 'Редагувати питання';
            document.getElementById('formAction').value = 'update_question';
            document.getElementById('questionId').value = question.id;
            
            // Заповнюємо форму даними
            document.getElementById('question_id').value = question.question_id;
            document.getElementById('module').value = question.module;
            document.getElementById('question_text').value = question.question_text;
            document.getElementById('option_a').value = question.option_a;
            document.getElementById('option_b').value = question.option_b;
            document.getElementById('option_c').value = question.option_c;
            document.getElementById('option_d').value = question.option_d;
            document.getElementById('correct_option').value = question.correct_option;
            document.getElementById('difficulty').value = question.difficulty;
            document.getElementById('is_active').checked = question.is_active == 1;
        }
        
        // Закриття модального вікна при кліку поза ним
        window.onclick = function(event) {
            const modal = document.getElementById('questionModal');
            if (event.target === modal) {
                closeModal();
            }
        }
    </script>
</body>
</html>