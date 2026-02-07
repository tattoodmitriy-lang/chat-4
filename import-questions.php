<?php
// /admin/import-questions.php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/admin-functions.php';
requireAdmin();

$pageTitle = "Імпорт питань з TXT";

$importResult = [
    'master' => ['success' => 0, 'errors' => [], 'total' => 0],
    'studio' => ['success' => 0, 'errors' => [], 'total' => 0]
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import'])) {
    set_time_limit(300); // 5 хвилин на імпорт
    
    // Імпорт питань для майстрів
    if (isset($_POST['import_master'])) {
        $masterQuestions = parseQuestionsTXT(file_get_contents(__DIR__ . '/../../ЕКЗАМЕН МАЙСТЕР.txt'), 'master');
        $importResult['master']['total'] = count($masterQuestions);
        
        foreach ($masterQuestions as $index => $q) {
            try {
                // Перевірка на унікальність
                $exists = $db->getRow("SELECT id FROM exam_questions WHERE question_id = ? AND exam_type = 'master'", [$q['question_id']]);
                
                if (!$exists) {
                    $sql = "INSERT INTO exam_questions 
                            (exam_type, question_id, module, question_text, option_a, option_b, option_c, option_d, correct_option, difficulty, is_active) 
                            VALUES ('master', ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
                    
                    $db->query($sql, [
                        $q['question_id'],
                        $q['module'],
                        $q['question_text'],
                        $q['option_a'],
                        $q['option_b'],
                        $q['option_c'],
                        $q['option_d'],
                        $q['correct_option'],
                        $q['difficulty']
                    ]);
                    
                    $importResult['master']['success']++;
                } else {
                    $importResult['master']['errors'][] = "Питання {$q['question_id']} вже існує (пропущено)";
                }
            } catch (Exception $e) {
                $importResult['master']['errors'][] = "Помилка у питанні {$q['question_id']}: " . $e->getMessage();
            }
        }
    }
    
    // Імпорт питань для студій
    if (isset($_POST['import_studio'])) {
        $studioQuestions = parseQuestionsTXT(file_get_contents(__DIR__ . '/../../ЕКЗАМЕН СТУДІЯ.txt'), 'studio');
        $importResult['studio']['total'] = count($studioQuestions);
        
        foreach ($studioQuestions as $index => $q) {
            try {
                $exists = $db->getRow("SELECT id FROM exam_questions WHERE question_id = ? AND exam_type = 'studio'", [$q['question_id']]);
                
                if (!$exists) {
                    $sql = "INSERT INTO exam_questions 
                            (exam_type, question_id, module, question_text, option_a, option_b, option_c, option_d, correct_option, difficulty, is_active) 
                            VALUES ('studio', ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
                    
                    $db->query($sql, [
                        $q['question_id'],
                        $q['module'],
                        $q['question_text'],
                        $q['option_a'],
                        $q['option_b'],
                        $q['option_c'],
                        $q['option_d'],
                        $q['correct_option'],
                        $q['difficulty']
                    ]);
                    
                    $importResult['studio']['success']++;
                } else {
                    $importResult['studio']['errors'][] = "Питання {$q['question_id']} вже існує (пропущено)";
                }
            } catch (Exception $e) {
                $importResult['studio']['errors'][] = "Помилка у питанні {$q['question_id']}: " . $e->getMessage();
            }
        }
    }
}

// Функція парсингу TXT файлів
function parseQuestionsTXT($content, $type) {
    $questions = [];
    $lines = explode("\n", $content);
    $currentModule = 0;
    
    // Визначаємо префікс ID за типом
    $prefix = ($type === 'master') ? 'DS-TM-' : 'DS-TS-';
    
    for ($i = 0; $i < count($lines); $i++) {
        $line = trim($lines[$i]);
        
        // Визначаємо модуль
        if (strpos($line, 'МОДУЛЬ') !== false) {
            preg_match('/МОДУЛЬ (\d+)/', $line, $matches);
            if (isset($matches[1])) {
                $currentModule = intval($matches[1]);
            }
            continue;
        }
        
        // Знаходимо питання за префіксом
        if (strpos($line, $prefix) === 0) {
            $question = [
                'question_id' => '',
                'module' => $currentModule,
                'question_text' => '',
                'option_a' => '',
                'option_b' => '',
                'option_c' => '',
                'option_d' => '',
                'correct_option' => '',
                'difficulty' => 'A'
            ];
            
            // ID питання
            $question['question_id'] = substr($line, 0, strpos($line, "\n") ?: strlen($line));
            
            // Текст питання (наступний рядок)
            $i++;
            if (isset($lines[$i])) {
                $question['question_text'] = trim($lines[$i]);
            }
            
            // Варіанти відповідей (4 рядки)
            $options = [];
            for ($j = 1; $j <= 4; $j++) {
                $i++;
                if (isset($lines[$i])) {
                    $optionLine = trim($lines[$i]);
                    if (strpos($optionLine, 'A.') === 0) {
                        $question['option_a'] = substr($optionLine, 2);
                    } elseif (strpos($optionLine, 'B.') === 0) {
                        $question['option_b'] = substr($optionLine, 2);
                    } elseif (strpos($optionLine, 'C.') === 0) {
                        $question['option_c'] = substr($optionLine, 2);
                    } elseif (strpos($optionLine, 'D.') === 0) {
                        $question['option_d'] = substr($optionLine, 2);
                    }
                }
            }
            
            // Правильна відповідь
            $i++;
            if (isset($lines[$i]) && strpos($lines[$i], 'Правильна відповідь:') !== false) {
                preg_match('/Правильна відповідь:\s*([A-D])/', $lines[$i], $matches);
                if (isset($matches[1])) {
                    $question['correct_option'] = $matches[1];
                }
            }
            
            // Рівень складності
            $i++;
            if (isset($lines[$i]) && strpos($lines[$i], 'Рівень:') !== false) {
                preg_match('/Рівень:\s*([A-C])/', $lines[$i], $matches);
                if (isset($matches[1])) {
                    $question['difficulty'] = $matches[1];
                }
            }
            
            // Додаємо питання тільки якщо всі поля заповнені
            if (!empty($question['question_text']) && !empty($question['correct_option'])) {
                $questions[] = $question;
            }
        }
    }
    
    return $questions;
}

// Перевірка наявності файлів
$masterFileExists = file_exists(__DIR__ . '/../../ЕКЗАМЕН МАЙСТЕР.txt');
$studioFileExists = file_exists(__DIR__ . '/../../ЕКЗАМЕН СТУДІЯ.txt');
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
        
        .import-section { background: white; padding: 30px; border-radius: 10px; margin-bottom: 30px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .import-section h2 { margin-top: 0; color: #2c3e50; border-bottom: 2px solid #42947b; padding-bottom: 10px; }
        
        .file-status { display: flex; align-items: center; gap: 10px; padding: 15px; border-radius: 8px; margin: 15px 0; }
        .file-status-ok { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
        .file-status-error { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }
        
        .btn { padding: 12px 25px; border-radius: 5px; border: none; cursor: pointer; font-weight: 500; font-size: 1em; }
        .btn-primary { background: #42947b; color: white; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-danger { background: #dc3545; color: white; }
        
        .result-box { padding: 20px; border-radius: 8px; margin: 20px 0; }
        .result-success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
        .result-error { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; max-height: 200px; overflow-y: auto; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin: 30px 0; }
        .stat-card { background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); text-align: center; }
        .stat-value { font-size: 2.5em; font-weight: bold; color: #42947b; margin: 10px 0; }
        .stat-label { color: #7f8c8d; font-size: 0.9em; }
        
        .warning-box { background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 20px; border-radius: 8px; margin: 20px 0; }
        
        @media (max-width: 768px) {
            .admin-container { flex-direction: column; }
            .admin-sidebar { width: 100%; }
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
                'questions_studio' => ['url' => 'questions_studio.php', 'icon' => '🏢', 'title' => 'Питання (студії)'],
                'import' => ['url' => 'import-questions.php', 'icon' => '📥', 'title' => 'Імпорт питань', 'active' => true],
                'applications' => ['url' => 'applications.php', 'icon' => '📋', 'title' => 'Заявки'],
                'certificates' => ['url' => 'certificates.php', 'icon' => '📜', 'title' => 'Сертифікати'],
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
            <p>Імпортуйте 320 питань (160 для майстрів + 160 для студій) з TXT файлів ТЗ у базу даних.</p>
            
            <!-- Статистика -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Всього питань у БД (майстри)</div>
                    <?php 
                    $masterCount = $db->getRow("SELECT COUNT(*) as count FROM exam_questions WHERE exam_type = 'master'")['count'];
                    ?>
                    <div class="stat-value"><?php echo $masterCount; ?> / 160</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Всього питань у БД (студії)</div>
                    <?php 
                    $studioCount = $db->getRow("SELECT COUNT(*) as count FROM exam_questions WHERE exam_type = 'studio'")['count'];
                    ?>
                    <div class="stat-value"><?php echo $studioCount; ?> / 160</div>
                </div>
            </div>
            
            <!-- Попередження -->
            <div class="warning-box">
                <strong>⚠️ Увага!</strong>
                <p>Перед імпортом переконайтеся, що:</p>
                <ul>
                    <li>Файли з питаннями знаходяться в корені проекту</li>
                    <li>База даних має таблицю <code>exam_questions</code></li>
                    <li>Ви зробили бекап бази даних</li>
                    <li>Імпорт може зайняти кілька хвилин</li>
                </ul>
            </div>
            
            <!-- Перевірка файлів -->
            <div class="import-section">
                <h2>Перевірка наявності файлів</h2>
                
                <div class="file-status <?php echo $masterFileExists ? 'file-status-ok' : 'file-status-error'; ?>">
                    <?php if ($masterFileExists): ?>
                        <span style="font-size: 1.5em;">✅</span>
                        <div>
                            <strong>Файл знайдено:</strong> ЕКЗАМЕН МАЙСТЕР.txt<br>
                            <small><?php echo round(filesize(__DIR__ . '/../../ЕКЗАМЕН МАЙСТЕР.txt') / 1024, 2); ?> KB</small>
                        </div>
                    <?php else: ?>
                        <span style="font-size: 1.5em;">❌</span>
                        <div>
                            <strong>Файл не знайдено:</strong> ЕКЗАМЕН МАЙСТЕР.txt<br>
                            <small>Розмістіть файл у корені проекту (поряд з папкою dermasafe.com.ua)</small>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="file-status <?php echo $studioFileExists ? 'file-status-ok' : 'file-status-error'; ?>">
                    <?php if ($studioFileExists): ?>
                        <span style="font-size: 1.5em;">✅</span>
                        <div>
                            <strong>Файл знайдено:</strong> ЕКЗАМЕН СТУДІЯ.txt<br>
                            <small><?php echo round(filesize(__DIR__ . '/../../ЕКЗАМЕН СТУДІЯ.txt') / 1024, 2); ?> KB</small>
                        </div>
                    <?php else: ?>
                        <span style="font-size: 1.5em;">❌</span>
                        <div>
                            <strong>Файл не знайдено:</strong> ЕКЗАМЕН СТУДІЯ.txt<br>
                            <small>Розмістіть файл у корені проекту (поряд з папкою dermasafe.com.ua)</small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Форма імпорту -->
            <div class="import-section">
                <h2>Імпорт питань</h2>
                
                <form method="POST" onsubmit="return confirmImport()">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 30px; margin: 30px 0;">
                        <div>
                            <h3>Питання для тату-майстрів</h3>
                            <p>160 питань, 4 модулі, формат: DS-TM-XXX</p>
                            <div style="margin: 20px 0;">
                                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                    <input type="checkbox" name="import_master" value="1" <?php echo $masterFileExists ? '' : 'disabled'; ?>>
                                    <span>Імпортувати питання для майстрів</span>
                                </label>
                            </div>
                            
                            <?php if ($importResult['master']['total'] > 0): ?>
                            <div class="result-box <?php echo empty($importResult['master']['errors']) ? 'result-success' : 'result-error'; ?>">
                                <strong>Результат імпорту:</strong><br>
                                Успішно: <?php echo $importResult['master']['success']; ?> з <?php echo $importResult['master']['total']; ?><br>
                                
                                <?php if (!empty($importResult['master']['errors'])): ?>
                                <div style="margin-top: 10px;">
                                    <strong>Помилки:</strong>
                                    <ul style="margin: 5px 0; padding-left: 20px; font-size: 0.9em;">
                                        <?php foreach (array_slice($importResult['master']['errors'], 0, 5) as $error): ?>
                                            <li><?php echo htmlspecialchars($error); ?></li>
                                        <?php endforeach; ?>
                                        <?php if (count($importResult['master']['errors']) > 5): ?>
                                            <li>... ще <?php echo count($importResult['master']['errors']) - 5; ?> помилок</li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div>
                            <h3>Питання для тату-студій</h3>
                            <p>160 питань, 4 модулі, формат: DS-TS-XXX</p>
                            <div style="margin: 20px 0;">
                                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                    <input type="checkbox" name="import_studio" value="1" <?php echo $studioFileExists ? '' : 'disabled'; ?>>
                                    <span>Імпортувати питання для студій</span>
                                </label>
                            </div>
                            
                            <?php if ($importResult['studio']['total'] > 0): ?>
                            <div class="result-box <?php echo empty($importResult['studio']['errors']) ? 'result-success' : 'result-error'; ?>">
                                <strong>Результат імпорту:</strong><br>
                                Успішно: <?php echo $importResult['studio']['success']; ?> з <?php echo $importResult['studio']['total']; ?><br>
                                
                                <?php if (!empty($importResult['studio']['errors'])): ?>
                                <div style="margin-top: 10px;">
                                    <strong>Помилки:</strong>
                                    <ul style="margin: 5px 0; padding-left: 20px; font-size: 0.9em;">
                                        <?php foreach (array_slice($importResult['studio']['errors'], 0, 5) as $error): ?>
                                            <li><?php echo htmlspecialchars($error); ?></li>
                                        <?php endforeach; ?>
                                        <?php if (count($importResult['studio']['errors']) > 5): ?>
                                            <li>... ще <?php echo count($importResult['studio']['errors']) - 5; ?> помилок</li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div style="margin-top: 40px; display: flex; gap: 20px;">
                        <button type="submit" name="import" value="1" class="btn btn-primary" 
                                <?php echo (!$masterFileExists && !$studioFileExists) ? 'disabled' : ''; ?>>
                            🚀 Почати імпорт
                        </button>
                        
                        <a href="questions_master.php" class="btn btn-secondary">
                            Перейти до перегляду питань
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Інструкція -->
            <div class="import-section">
                <h2>Інструкція</h2>
                <ol>
                    <li>Переконайтеся, що обидва TXT файли знаходяться в корені проекту</li>
                    <li>Виберіть, які питання імпортувати (майстри, студії або обидва варіанти)</li>
                    <li>Натисніть "Почати імпорт" - процес може зайняти кілька хвилин</li>
                    <li>Після імпорту перевірте питання в відповідних розділах адмінки</li>
                    <li>При необхідності відредагуйте окремі питання вручну</li>
                </ol>
                
                <div style="margin-top: 20px; padding: 15px; background: #e8f4f8; border-radius: 5px;">
                    <strong>Примітка:</strong> Імпорт не видаляє існуючі питання, тільки додає нові. 
                    Якщо питання з таким ID вже існує, воно буде пропущено.
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function confirmImport() {
            const masterChecked = document.querySelector('input[name="import_master"]')?.checked;
            const studioChecked = document.querySelector('input[name="import_studio"]')?.checked;
            
            if (!masterChecked && !studioChecked) {
                alert('Будь ласка, виберіть хоча б один тип питань для імпорту');
                return false;
            }
            
            let message = 'Ви впевнені, що хочете імпортувати питання?\n\n';
            if (masterChecked) message += '• 160 питань для майстрів\n';
            if (studioChecked) message += '• 160 питань для студій\n';
            message += '\nПроцес може зайняти кілька хвилин.';
            
            return confirm(message);
        }
        
        // Автоматичне виділення чекбоксів, якщо файли знайдені
        document.addEventListener('DOMContentLoaded', function() {
            const masterFileExists = <?php echo $masterFileExists ? 'true' : 'false'; ?>;
            const studioFileExists = <?php echo $studioFileExists ? 'true' : 'false'; ?>;
            
            if (masterFileExists) {
                document.querySelector('input[name="import_master"]').checked = true;
            }
            if (studioFileExists) {
                document.querySelector('input[name="import_studio"]').checked = true;
            }
        });
    </script>
</body>
</html>