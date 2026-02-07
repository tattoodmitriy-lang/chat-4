<?php
// /admin/settings.php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/admin-functions.php';
requireAdmin();

$pageTitle = "Налаштування системи";

$message = '';
$messageType = '';

// Обробка збереження налаштувань
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken($csrfToken)) {
        die('Невалідний CSRF токен');
    }
    
    $action = $_POST['action'] ?? '';
    
    if ($action === 'save_general') {
        // Загальні налаштування
        $settings = [
            'site_name' => trim($_POST['site_name']),
            'site_email' => trim($_POST['site_email']),
            'support_email' => trim($_POST['support_email']),
            'site_phone' => trim($_POST['site_phone']),
            'site_address' => trim($_POST['site_address']),
            'maintenance_mode' => isset($_POST['maintenance_mode']) ? 1 : 0,
            'registration_enabled' => isset($_POST['registration_enabled']) ? 1 : 0,
            'exam_enabled' => isset($_POST['exam_enabled']) ? 1 : 0
        ];
        
        foreach ($settings as $key => $value) {
            $db->query("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) 
                       ON DUPLICATE KEY UPDATE setting_value = ?", 
                      [$key, $value, $value]);
        }
        
        $message = 'Загальні налаштування збережено успішно!';
        $messageType = 'success';
        
    } elseif ($action === 'save_prices') {
        // Ціни та терміни
        $prices = [
            'master_price' => floatval($_POST['master_price']),
            'studio_price' => floatval($_POST['studio_price']),
            'master_renewal_price' => floatval($_POST['master_renewal_price']),
            'studio_renewal_price' => floatval($_POST['studio_renewal_price']),
            'master_validity_months' => intval($_POST['master_validity_months']),
            'studio_validity_months' => intval($_POST['studio_validity_months']),
            'renewal_grace_period' => intval($_POST['renewal_grace_period']),
            'exam_pass_score_master' => intval($_POST['exam_pass_score_master']),
            'exam_pass_score_studio' => intval($_POST['exam_pass_score_studio']),
            'exam_time_limit' => intval($_POST['exam_time_limit']),
            'exam_questions_count' => intval($_POST['exam_questions_count'])
        ];
        
        foreach ($prices as $key => $value) {
            $db->query("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) 
                       ON DUPLICATE KEY UPDATE setting_value = ?", 
                      [$key, $value, $value]);
        }
        
        $message = 'Ціни та терміни збережено успішно!';
        $messageType = 'success';
        
    } elseif ($action === 'save_payment') {
        // Платіжні налаштування
        $payment = [
            'bank_name' => trim($_POST['bank_name']),
            'bank_account' => trim($_POST['bank_account']),
            'bank_recipient' => trim($_POST['bank_recipient']),
            'bank_edrpou' => trim($_POST['bank_edrpou']),
            'bank_mfo' => trim($_POST['bank_mfo']),
            'crypto_usdt' => trim($_POST['crypto_usdt']),
            'crypto_btc' => trim($_POST['crypto_btc']),
            'crypto_eth' => trim($_POST['crypto_eth']),
            'payment_instructions' => trim($_POST['payment_instructions'])
        ];
        
        foreach ($payment as $key => $value) {
            $db->query("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) 
                       ON DUPLICATE KEY UPDATE setting_value = ?", 
                      [$key, $value, $value]);
        }
        
        $message = 'Платіжні налаштування збережено успішно!';
        $messageType = 'success';
        
    } elseif ($action === 'save_seo') {
        // SEO налаштування
        $seo = [
            'meta_title' => trim($_POST['meta_title']),
            'meta_description' => trim($_POST['meta_description']),
            'meta_keywords' => trim($_POST['meta_keywords']),
            'google_analytics' => trim($_POST['google_analytics']),
            'google_tag_manager' => trim($_POST['google_tag_manager']),
            'facebook_pixel' => trim($_POST['facebook_pixel']),
            'robots_txt' => trim($_POST['robots_txt'])
        ];
        
        foreach ($seo as $key => $value) {
            $db->query("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) 
                       ON DUPLICATE KEY UPDATE setting_value = ?", 
                      [$key, $value, $value]);
        }
        
        $message = 'SEO налаштування збережено успішно!';
        $messageType = 'success';
        
    } elseif ($action === 'clear_cache') {
        // Очищення кешу
        $cacheDir = __DIR__ . '/../../cache/';
        if (is_dir($cacheDir)) {
            $files = glob($cacheDir . '*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
        
        $message = 'Кеш системи очищено!';
        $messageType = 'success';
        
    } elseif ($action === 'backup_database') {
        // Резервне копіювання БД
        $backupFile = __DIR__ . '/../../backups/db_backup_' . date('Y-m-d_H-i-s') . '.sql';
        $backupDir = dirname($backupFile);
        
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        
        // Експорт БД (спрощений варіант)
        $tables = $db->getRows("SHOW TABLES");
        $backupContent = "";
        
        foreach ($tables as $table) {
            $tableName = reset($table);
            $backupContent .= "-- Table: $tableName\n";
            
            // Структура таблиці
            $createTable = $db->getRow("SHOW CREATE TABLE `$tableName`");
            $backupContent .= $createTable['Create Table'] . ";\n\n";
            
            // Дані таблиці
            $rows = $db->getRows("SELECT * FROM `$tableName`");
            if (!empty($rows)) {
                foreach ($rows as $row) {
                    $columns = implode("`, `", array_keys($row));
                    $values = implode("', '", array_map(function($value) use ($db) {
                        return $db->getPdo()->quote($value);
                    }, array_values($row)));
                    $backupContent .= "INSERT INTO `$tableName` (`$columns`) VALUES ($values);\n";
                }
                $backupContent .= "\n";
            }
        }
        
        file_put_contents($backupFile, $backupContent);
        
        $message = 'Резервну копію бази даних створено: ' . basename($backupFile);
        $messageType = 'success';
    }
}

// Отримання поточних налаштувань
$settings = $db->getRows("SELECT setting_key, setting_value FROM settings");
$config = [];
foreach ($settings as $setting) {
    $config[$setting['setting_key']] = $setting['setting_value'];
}

// Значення за замовчуванням
$defaults = [
    'site_name' => 'DERMASAFE',
    'site_email' => 'info@dermasafe.com.ua',
    'support_email' => 'support@dermasafe.com.ua',
    'site_phone' => '+380 (XX) XXX-XX-XX',
    'site_address' => 'Україна',
    
    'master_price' => 3500,
    'studio_price' => 4500,
    'master_renewal_price' => 3000,
    'studio_renewal_price' => 4000,
    'master_validity_months' => 12,
    'studio_validity_months' => 24,
    'renewal_grace_period' => 30,
    'exam_pass_score_master' => 32,
    'exam_pass_score_studio' => 30,
    'exam_time_limit' => 60,
    'exam_questions_count' => 40,
    
    'bank_name' => 'АТ "УКРСИББАНК"',
    'bank_account' => 'UA123456789012345678901234567',
    'bank_recipient' => 'ТОВ "DERMASAFE CERTIFICATION"',
    'bank_edrpou' => '12345678',
    'bank_mfo' => '351005',
    'crypto_usdt' => 'TYtq4vGqQ2v8N5v7N8v9N0v1N2v3N4v5N6',
    'crypto_btc' => '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
    'crypto_eth' => '0x742d35Cc6634C0532925a3b844Bc9eE0a43C3d7b',
    
    'meta_title' => 'DERMASAFE - Професійна сертифікація тату-майстрів України',
    'meta_description' => 'Система сертифікації тату-майстрів та тату-студій. Безпека, гігієна, професійні стандарти.',
    'meta_keywords' => 'тату, сертифікація, безпека, гігієна, тату-майстер, Україна',
    
    'maintenance_mode' => 0,
    'registration_enabled' => 1,
    'exam_enabled' => 1
];

// Об'єднуємо налаштування з значеннями за замовчуванням
foreach ($defaults as $key => $defaultValue) {
    if (!isset($config[$key])) {
        $config[$key] = $defaultValue;
    }
}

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
        
        .settings-tabs { display: flex; gap: 5px; margin-bottom: 30px; border-bottom: 2px solid #dee2e6; flex-wrap: wrap; }
        .settings-tab { padding: 15px 25px; background: #f8f9fa; border: none; border-bottom: 3px solid transparent; cursor: pointer; font-weight: 500; color: #495057; transition: 0.3s; }
        .settings-tab:hover { background: #e9ecef; }
        .settings-tab.active { background: white; border-bottom-color: #42947b; color: #42947b; }
        
        .settings-section { display: none; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin-bottom: 30px; }
        .settings-section.active { display: block; }
        .settings-section h3 { margin-top: 0; color: #2c3e50; padding-bottom: 15px; border-bottom: 2px solid #42947b; margin-bottom: 25px; }
        
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 500; color: #333; }
        .form-control { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box; font-size: 1em; }
        .form-control:focus { border-color: #42947b; outline: none; box-shadow: 0 0 0 3px rgba(66, 148, 123, 0.1); }
        textarea.form-control { min-height: 120px; resize: vertical; }
        .checkbox-group { display: flex; align-items: center; gap: 10px; }
        .checkbox-group input[type="checkbox"] { width: 18px; height: 18px; }
        
        .btn { padding: 12px 25px; border-radius: 5px; border: none; cursor: pointer; font-weight: 500; font-size: 1em; }
        .btn-primary { background: #42947b; color: white; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-danger { background: #dc3545; color: white; }
        
        .message { padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .message-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .message-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        .info-box { background: #e8f4f8; padding: 15px; border-radius: 8px; margin: 15px 0; border-left: 4px solid #42947b; }
        .info-box h4 { margin-top: 0; color: #2c3e50; }
        
        .system-info { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-top: 30px; }
        .system-info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px; margin-top: 15px; }
        .system-info-item { padding: 10px; background: white; border-radius: 5px; }
        .system-info-label { font-weight: 500; color: #666; font-size: 0.9em; }
        .system-info-value { font-weight: bold; color: #333; margin-top: 5px; }
        
        .danger-zone { background: #f8d7da; padding: 25px; border-radius: 10px; border: 2px solid #f5c6cb; margin-top: 40px; }
        .danger-zone h4 { color: #721c24; margin-top: 0; }
        
        @media (max-width: 768px) {
            .admin-container { flex-direction: column; }
            .admin-sidebar { width: 100%; }
            .settings-tabs { flex-direction: column; }
            .settings-tab { text-align: left; }
            .form-grid { grid-template-columns: 1fr; }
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
                'applications' => ['url' => 'applications.php', 'icon' => '📋', 'title' => 'Заявки'],
                'certificates' => ['url' => 'certificates.php', 'icon' => '📜', 'title' => 'Сертифікати'],
                'payments' => ['url' => 'payments.php', 'icon' => '💰', 'title' => 'Платежі'],
                'settings' => ['url' => 'settings.php', 'icon' => '⚙️', 'title' => 'Налаштування', 'active' => true],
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
            
            <?php if ($message): ?>
                <div class="message message-<?php echo $messageType; ?>">
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>
            
            <!-- Вкладки налаштувань -->
            <div class="settings-tabs">
                <button class="settings-tab active" onclick="showSection('general')">⚙️ Загальні</button>
                <button class="settings-tab" onclick="showSection('prices')">💰 Ціни та терміни</button>
                <button class="settings-tab" onclick="showSection('payment')">💳 Платіжні реквізити</button>
                <button class="settings-tab" onclick="showSection('seo')">🔍 SEO та аналітика</button>
                <button class="settings-tab" onclick="showSection('system')">🖥️ Система</button>
            </div>
            
            <!-- Загальні налаштування -->
            <div id="generalSection" class="settings-section active">
                <h3>Загальні налаштування системи</h3>
                
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="action" value="save_general">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="site_name">Назва сайту *</label>
                            <input type="text" id="site_name" name="site_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['site_name']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="site_email">Електронна пошта сайту *</label>
                            <input type="email" id="site_email" name="site_email" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['site_email']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="support_email">Електронна пошта підтримки *</label>
                            <input type="email" id="support_email" name="support_email" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['support_email']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="site_phone">Телефон сайту</label>
                            <input type="text" id="site_phone" name="site_phone" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['site_phone']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="site_address">Адреса</label>
                            <input type="text" id="site_address" name="site_address" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['site_address']); ?>">
                        </div>
                    </div>
                    
                    <div class="form-grid" style="margin-top: 30px;">
                        <div class="form-group">
                            <div class="checkbox-group">
                                <input type="checkbox" id="maintenance_mode" name="maintenance_mode" value="1" 
                                       <?php echo $config['maintenance_mode'] ? 'checked' : ''; ?>>
                                <label for="maintenance_mode">Режим технічного обслуговування</label>
                            </div>
                            <small style="color: #666; display: block; margin-top: 5px;">
                                Увімкнувши цей режим, доступ до сайту буде обмежено лише для адміністраторів
                            </small>
                        </div>
                        
                        <div class="form-group">
                            <div class="checkbox-group">
                                <input type="checkbox" id="registration_enabled" name="registration_enabled" value="1" 
                                       <?php echo $config['registration_enabled'] ? 'checked' : ''; ?>>
                                <label for="registration_enabled">Дозволити реєстрацію нових користувачів</label>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <div class="checkbox-group">
                                <input type="checkbox" id="exam_enabled" name="exam_enabled" value="1" 
                                       <?php echo $config['exam_enabled'] ? 'checked' : ''; ?>>
                                <label for="exam_enabled">Дозволити проходження іспитів</label>
                            </div>
                        </div>
                    </div>
                    
                    <div style="margin-top: 40px;">
                        <button type="submit" class="btn btn-primary">💾 Зберегти загальні налаштування</button>
                    </div>
                </form>
            </div>
            
            <!-- Ціни та терміни -->
            <div id="pricesSection" class="settings-section">
                <h3>Ціни та терміни дії сертифікатів</h3>
                
                <div class="info-box">
                    <h4>💡 Пояснення</h4>
                    <p>Тут ви можете налаштувати ціни на сертифікацію та тривалість дії сертифікатів. 
                    Ці налаштування впливають на автоматичні розрахунки в системі.</p>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="action" value="save_prices">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="master_price">Ціна сертифікації майстра (грн) *</label>
                            <input type="number" id="master_price" name="master_price" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['master_price']); ?>" min="0" step="100" required>
                            <small style="color: #666;">Поточна ціна: 3500 грн</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="studio_price">Ціна сертифікації студії (грн) *</label>
                            <input type="number" id="studio_price" name="studio_price" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['studio_price']); ?>" min="0" step="100" required>
                            <small style="color: #666;">Поточна ціна: 4500 грн</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="master_renewal_price">Ціна продовження майстра (грн) *</label>
                            <input type="number" id="master_renewal_price" name="master_renewal_price" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['master_renewal_price']); ?>" min="0" step="100" required>
                            <small style="color: #666;">Ціна продовження через 12 місяців: 3000 грн</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="studio_renewal_price">Ціна продовження студії (грн) *</label>
                            <input type="number" id="studio_renewal_price" name="studio_renewal_price" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['studio_renewal_price']); ?>" min="0" step="100" required>
                            <small style="color: #666;">Ціна продовження через 24 місяці: 4000 грн</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="master_validity_months">Термін дії сертифіката майстра (місяці) *</label>
                            <input type="number" id="master_validity_months" name="master_validity_months" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['master_validity_months']); ?>" min="1" max="60" required>
                            <small style="color: #666;">Стандартно: 12 місяців</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="studio_validity_months">Термін дії сертифіката студії (місяці) *</label>
                            <input type="number" id="studio_validity_months" name="studio_validity_months" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['studio_validity_months']); ?>" min="1" max="60" required>
                            <small style="color: #666;">Стандартно: 24 місяці</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="renewal_grace_period">Граційний період продовження (дні) *</label>
                            <input type="number" id="renewal_grace_period" name="renewal_grace_period" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['renewal_grace_period']); ?>" min="0" max="90" required>
                            <small style="color: #666;">Скільки днів після закінчення терміну можна продовжити за зниженою ціною</small>
                        </div>
                    </div>
                    
                    <h4 style="margin-top: 40px; color: #2c3e50;">Налаштування іспитів</h4>
                    
                    <div class="form-grid" style="margin-top: 20px;">
                        <div class="form-group">
                            <label for="exam_pass_score_master">Прохідний бал для майстра (з 40) *</label>
                            <input type="number" id="exam_pass_score_master" name="exam_pass_score_master" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['exam_pass_score_master']); ?>" min="1" max="40" required>
                            <small style="color: #666;">Стандартно: 32 бали (80%)</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="exam_pass_score_studio">Прохідний бал для студії (з 40) *</label>
                            <input type="number" id="exam_pass_score_studio" name="exam_pass_score_studio" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['exam_pass_score_studio']); ?>" min="1" max="40" required>
                            <small style="color: #666;">Стандартно: 30 балів (75%)</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="exam_time_limit">Час на іспит (хвилини) *</label>
                            <input type="number" id="exam_time_limit" name="exam_time_limit" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['exam_time_limit']); ?>" min="10" max="180" required>
                            <small style="color: #666;">Стандартно: 60 хвилин</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="exam_questions_count">Кількість питань на іспиті *</label>
                            <input type="number" id="exam_questions_count" name="exam_questions_count" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['exam_questions_count']); ?>" min="10" max="100" required>
                            <small style="color: #666;">Стандартно: 40 питань (10 з кожного модуля)</small>
                        </div>
                    </div>
                    
                    <div style="margin-top: 40px;">
                        <button type="submit" class="btn btn-primary">💰 Зберегти ціни та терміни</button>
                    </div>
                </form>
            </div>
            
            <!-- Платіжні реквізити -->
            <div id="paymentSection" class="settings-section">
                <h3>Платіжні реквізити</h3>
                
                <div class="info-box">
                    <h4>💡 Важливо</h4>
                    <p>Ці реквізити відображатимуться користувачам при оплаті. Переконайтеся, що всі дані введені правильно.</p>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="action" value="save_payment">
                    
                    <h4 style="margin-bottom: 20px; color: #2c3e50;">🏦 Банківські реквізити</h4>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="bank_name">Назва банку *</label>
                            <input type="text" id="bank_name" name="bank_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['bank_name']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="bank_account">Рахунок отримувача *</label>
                            <input type="text" id="bank_account" name="bank_account" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['bank_account']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="bank_recipient">Отримувач платежу *</label>
                            <input type="text" id="bank_recipient" name="bank_recipient" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['bank_recipient']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="bank_edrpou">ЄДРПОУ *</label>
                            <input type="text" id="bank_edrpou" name="bank_edrpou" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['bank_edrpou']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="bank_mfo">МФО банку *</label>
                            <input type="text" id="bank_mfo" name="bank_mfo" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['bank_mfo']); ?>" required>
                        </div>
                    </div>
                    
                    <h4 style="margin: 40px 0 20px 0; color: #2c3e50;">🔗 Криптовалютні гаманці</h4>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="crypto_usdt">USDT (TRC20) адреса</label>
                            <input type="text" id="crypto_usdt" name="crypto_usdt" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['crypto_usdt']); ?>">
                            <small style="color: #666;">Адреса для отримання USDT</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="crypto_btc">Bitcoin (BTC) адреса</label>
                            <input type="text" id="crypto_btc" name="crypto_btc" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['crypto_btc']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="crypto_eth">Ethereum (ETH) адреса</label>
                            <input type="text" id="crypto_eth" name="crypto_eth" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['crypto_eth']); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-top: 30px;">
                        <label for="payment_instructions">Інструкції для оплати</label>
                        <textarea id="payment_instructions" name="payment_instructions" class="form-control" rows="6"><?php echo htmlspecialchars($config['payment_instructions'] ?? 'Після оплати надішліть квитанцію на payments@dermasafe.com.ua з вказанням вашого email та номера заявки.'); ?></textarea>
                        <small style="color: #666;">Цей текст буде відображатися користувачам на сторінці оплати</small>
                    </div>
                    
                    <div style="margin-top: 40px;">
                        <button type="submit" class="btn btn-primary">💳 Зберегти платіжні реквізити</button>
                    </div>
                </form>
            </div>
            
            <!-- SEO та аналітика -->
            <div id="seoSection" class="settings-section">
                <h3>SEO налаштування та аналітика</h3>
                
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="action" value="save_seo">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="meta_title">Мета-заголовок (Title)</label>
                            <input type="text" id="meta_title" name="meta_title" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['meta_title']); ?>">
                            <small style="color: #666;">Рекомендовано: 50-60 символів</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="meta_description">Мета-опис (Description)</label>
                            <textarea id="meta_description" name="meta_description" class="form-control" rows="3"><?php echo htmlspecialchars($config['meta_description']); ?></textarea>
                            <small style="color: #666;">Рекомендовано: 150-160 символів</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="meta_keywords">Ключові слова</label>
                            <input type="text" id="meta_keywords" name="meta_keywords" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['meta_keywords']); ?>">
                            <small style="color: #666;">Через кому: тату, сертифікація, безпека...</small>
                        </div>
                    </div>
                    
                    <h4 style="margin: 40px 0 20px 0; color: #2c3e50;">📊 Коди аналітики</h4>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="google_analytics">Google Analytics (ID)</label>
                            <input type="text" id="google_analytics" name="google_analytics" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['google_analytics']); ?>" 
                                   placeholder="UA-XXXXXXXXX-X або G-XXXXXXXXXX">
                        </div>
                        
                        <div class="form-group">
                            <label for="google_tag_manager">Google Tag Manager (ID)</label>
                            <input type="text" id="google_tag_manager" name="google_tag_manager" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['google_tag_manager']); ?>" 
                                   placeholder="GTM-XXXXXX">
                        </div>
                        
                        <div class="form-group">
                            <label for="facebook_pixel">Facebook Pixel (ID)</label>
                            <input type="text" id="facebook_pixel" name="facebook_pixel" class="form-control" 
                                   value="<?php echo htmlspecialchars($config['facebook_pixel']); ?>" 
                                   placeholder="XXXXXXXXXXXXXXX">
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-top: 30px;">
                        <label for="robots_txt">Вміст robots.txt</label>
                        <textarea id="robots_txt" name="robots_txt" class="form-control" rows="6" style="font-family: monospace;"><?php echo htmlspecialchars($config['robots_txt'] ?? "User-agent: *\nDisallow: /admin/\nDisallow: /includes/\nDisallow: /cabinet/\nAllow: /\n\nSitemap: https://dermasafe.com.ua/sitemap.xml"); ?></textarea>
                        <small style="color: #666;">Файл robots.txt для пошукових систем</small>
                    </div>
                    
                    <div style="margin-top: 40px;">
                        <button type="submit" class="btn btn-primary">🔍 Зберегти SEO налаштування</button>
                    </div>
                </form>
            </div>
            
            <!-- Система та обслуговування -->
            <div id="systemSection" class="settings-section">
                <h3>Системна інформація та обслуговування</h3>
                
                <!-- Інформація про систему -->
                <div class="system-info">
                    <h4>🖥️ Інформація про систему</h4>
                    <div class="system-info-grid">
                        <div class="system-info-item">
                            <div class="system-info-label">Версія PHP</div>
                            <div class="system-info-value"><?php echo phpversion(); ?></div>
                        </div>
                        
                        <div class="system-info-item">
                            <div class="system-info-label">Версія MySQL</div>
                            <div class="system-info-value">
                                <?php 
                                $mysqlVersion = $db->getRow("SELECT VERSION() as version");
                                echo $mysqlVersion['version'] ?? 'Невідомо';
                                ?>
                            </div>
                        </div>
                        
                        <div class="system-info-item">
                            <div class="system-info-label">Обмеження пам'яті</div>
                            <div class="system-info-value"><?php echo ini_get('memory_limit'); ?></div>
                        </div>
                        
                        <div class="system-info-item">
                            <div class="system-info-label">Максимальний розмір файлу</div>
                            <div class="system-info-value"><?php echo ini_get('upload_max_filesize'); ?></div>
                        </div>
                        
                        <?php
                        // Статистика системи
                        $usersCount = $db->getRow("SELECT COUNT(*) as count FROM users")['count'];
                        $certificatesCount = $db->getRow("SELECT COUNT(*) as count FROM certificates")['count'];
                        $paymentsCount = $db->getRow("SELECT COUNT(*) as count FROM payments WHERE status = 'completed'")['count'];
                        $questionsCount = $db->getRow("SELECT COUNT(*) as count FROM exam_questions")['count'];
                        ?>
                        
                        <div class="system-info-item">
                            <div class="system-info-label">Користувачів</div>
                            <div class="system-info-value"><?php echo $usersCount; ?></div>
                        </div>
                        
                        <div class="system-info-item">
                            <div class="system-info-label">Сертифікатів</div>
                            <div class="system-info-value"><?php echo $certificatesCount; ?></div>
                        </div>
                        
                        <div class="system-info-item">
                            <div class="system-info-label">Успішних платежів</div>
                            <div class="system-info-value"><?php echo $paymentsCount; ?></div>
                        </div>
                        
                        <div class="system-info-item">
                            <div class="system-info-label">Питань у базі</div>
                            <div class="system-info-value"><?php echo $questionsCount; ?></div>
                        </div>
                    </div>
                </div>
                
                <!-- Операції з системою -->
                <div style="margin-top: 40px;">
                    <h4>🛠️ Операції з системою</h4>
                    
                    <div class="form-grid" style="margin-top: 20px;">
                        <form method="POST" style="grid-column: span 2;">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                            <input type="hidden" name="action" value="clear_cache">
                            
                            <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
                                <h5 style="margin-top: 0;">🧹 Очищення кешу</h5>
                                <p style="margin-bottom: 15px;">Очистити тимчасові файли та кеш системи. Це може покращити продуктивність.</p>
                                <button type="submit" class="btn btn-secondary">Очистити кеш</button>
                            </div>
                        </form>
                        
                        <form method="POST" style="grid-column: span 2;">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                            <input type="hidden" name="action" value="backup_database">
                            
                            <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
                                <h5 style="margin-top: 0;">💾 Резервне копіювання БД</h5>
                                <p style="margin-bottom: 15px;">Створити резервну копію всієї бази даних. Файл збережеться у папці /backups/</p>
                                <button type="submit" class="btn btn-primary">Створити бекап</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Небезпечна зона -->
                <div class="danger-zone">
                    <h4>⚠️ Небезпечна зона</h4>
                    <p>Ці операції можуть призвести до втрати даних. Виконуйте їх лише за необхідності.</p>
                    
                    <div style="display: flex; gap: 15px; margin-top: 20px; flex-wrap: wrap;">
                        <button type="button" class="btn btn-danger" onclick="if(confirm('Ця операція видалить ВСІ тестові дані (крім адміністраторів). Продовжити?')) location.href='/dermasafe.com.ua/admin/ajax/clean-test-data.php'">
                            🧪 Очистити тестові дані
                        </button>
                        
                        <button type="button" class="btn btn-danger" onclick="if(confirm('Ця операція перевстановить системні таблиці. ВСІ ДАНІ будуть видалені! Продовжити?')) location.href='/dermasafe.com.ua/setup.php?reset=1'">
                            🔄 Перевстановити систему
                        </button>
                        
                        <button type="button" class="btn btn-danger" onclick="if(confirm('Видалити всі неактивні користувачів та старі логі? Продовжити?')) location.href='/dermasafe.com.ua/admin/ajax/cleanup-system.php'">
                            🗑️ Очистити систему
                        </button>
                    </div>
                    
                    <div style="margin-top: 20px; padding: 15px; background: rgba(220, 53, 69, 0.1); border-radius: 5px;">
                        <strong>Рекомендація:</strong> Перед виконанням небезпечних операцій обов'язково створіть резервну копію бази даних.
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Показ розділів налаштувань
        function showSection(sectionId) {
            // Приховуємо всі розділи
            document.querySelectorAll('.settings-section').forEach(section => {
                section.classList.remove('active');
            });
            
            // Прибираємо активний клас з усіх вкладок
            document.querySelectorAll('.settings-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Показуємо потрібний розділ
            document.getElementById(sectionId + 'Section').classList.add('active');
            
            // Активуємо потрібну вкладку
            event.target.classList.add('active');
        }
        
        // Автоматичне закриття повідомлень
        setTimeout(() => {
            const message = document.querySelector('.message');
            if (message) {
                message.style.display = 'none';
            }
        }, 5000);
        
        // Підтвердження небезпечних операцій
        document.addEventListener('submit', function(e) {
            if (e.target.querySelector('input[name="action"]')) {
                const action = e.target.querySelector('input[name="action"]').value;
                
                if (action === 'clear_cache') {
                    if (!confirm('Очистити кеш системи?')) {
                        e.preventDefault();
                    }
                } else if (action === 'backup_database') {
                    if (!confirm('Створити резервну копію бази даних?')) {
                        e.preventDefault();
                    }
                }
            }
        });
        
        // Динамічне оновлення підказок
        document.addEventListener('input', function(e) {
            if (e.target.id === 'meta_title') {
                const length = e.target.value.length;
                const hint = document.getElementById('titleLengthHint') || 
                           (function() {
                               const hint = document.createElement('small');
                               hint.id = 'titleLengthHint';
                               hint.style.color = length > 60 ? '#dc3545' : '#666';
                               hint.style.display = 'block';
                               hint.style.marginTop = '5px';
                               e.target.parentNode.appendChild(hint);
                               return hint;
                           })();
                
                hint.textContent = `${length} символів ${length > 60 ? '(багато!)' : length < 50 ? '(мало!)' : '(норма)'}`;
                hint.style.color = length > 60 ? '#dc3545' : length < 50 ? '#ffc107' : '#28a745';
            }
            
            if (e.target.id === 'meta_description') {
                const length = e.target.value.length;
                const hint = document.getElementById('descLengthHint') || 
                           (function() {
                               const hint = document.createElement('small');
                               hint.id = 'descLengthHint';
                               hint.style.color = length > 160 ? '#dc3545' : '#666';
                               hint.style.display = 'block';
                               hint.style.marginTop = '5px';
                               e.target.parentNode.appendChild(hint);
                               return hint;
                           })();
                
                hint.textContent = `${length} символів ${length > 160 ? '(багато!)' : length < 150 ? '(мало!)' : '(норма)'}`;
                hint.style.color = length > 160 ? '#dc3545' : length < 150 ? '#ffc107' : '#28a745';
            }
        });
    </script>
</body>
</html>