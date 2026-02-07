<?php
// /admin/applications.php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/admin-functions.php';
requireAdmin();

$pageTitle = "Заявки на сертифікацію";

// Обробка дій
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken($csrfToken)) {
        die('Невалідний CSRF токен');
    }
    
    $action = $_POST['action'] ?? '';
    $applicationId = intval($_POST['application_id'] ?? 0);
    
    if ($applicationId && in_array($action, ['approve', 'reject', 'pending'])) {
        $newStatus = str_replace(['approve', 'reject', 'pending'], ['approved', 'rejected', 'pending'], $action);
        $notes = trim($_POST['notes'] ?? '');
        
        // Оновлюємо статус заявки
        $db->query("UPDATE applications SET status = ?, notes = ?, reviewed_at = NOW(), reviewed_by = ? WHERE id = ?", 
                  [$newStatus, $notes, $_SESSION['user_id'], $applicationId]);
        
        // Якщо заявку схвалено - відкриваємо доступ до іспиту
        if ($action === 'approve') {
            $app = $db->getRow("SELECT user_id, type FROM applications WHERE id = ?", [$applicationId]);
            if ($app) {
                $db->query("UPDATE users SET exam_access = 1 WHERE id = ?", [$app['user_id']]);
                
                // Відправляємо email користувачу
                $user = $db->getRow("SELECT email, full_name FROM users WHERE id = ?", [$app['user_id']]);
                if ($user) {
                    $to = $user['email'];
                    $subject = "Вашу заявку на сертифікацію DERMASAFE схвалено";
                    $message = "Шановний(а) " . ($user['full_name'] ?: 'користувач') . ",\n\n";
                    $message .= "Вашу заявку на сертифікацію схвалено. Тепер ви маєте доступ до онлайн-іспиту.\n";
                    $message .= "Увійдіть у свій кабінет для проходження іспиту.\n\n";
                    $message .= "З повагою,\nКоманда DERMASAFE";
                    $headers = "From: no-reply@dermasafe.com.ua\r\n";
                    @mail($to, $subject, $message, $headers);
                }
            }
        }
        
        $_SESSION['admin_message'] = ['type' => 'success', 'text' => 'Статус заявки оновлено!'];
        header("Location: applications.php");
        exit();
    }
}

// Фільтри
$statusFilter = $_GET['status'] ?? 'pending';
$typeFilter = $_GET['type'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$where = ["1=1"];
$params = [];

if (in_array($statusFilter, ['pending', 'approved', 'rejected'])) {
    $where[] = "a.status = ?";
    $params[] = $statusFilter;
}

if (in_array($typeFilter, ['master', 'studio'])) {
    $where[] = "a.type = ?";
    $params[] = $typeFilter;
}

if ($dateFrom) {
    $where[] = "DATE(a.submitted_at) >= ?";
    $params[] = $dateFrom;
}

if ($dateTo) {
    $where[] = "DATE(a.submitted_at) <= ?";
    $params[] = $dateTo;
}

$whereSQL = implode(" AND ", $where);

// Пагінація
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

$total = $db->getRow("SELECT COUNT(*) as count FROM applications a WHERE $whereSQL", $params)['count'];
$totalPages = ceil($total / $perPage);

$paramsPaginated = array_merge($params, [$perPage, $offset]);
$applications = $db->getRows("
    SELECT a.*, 
           u.email, 
           u.full_name, 
           u.studio_name,
           u.city,
           u.country,
           p.amount as payment_amount,
           p.status as payment_status
    FROM applications a
    LEFT JOIN users u ON a.user_id = u.id
    LEFT JOIN payments p ON a.user_id = p.user_id AND p.status = 'completed'
    WHERE $whereSQL
    ORDER BY a.submitted_at DESC
    LIMIT ? OFFSET ?
", $paramsPaginated);

// Статистика
$stats = $db->getRows("
    SELECT 
        status,
        COUNT(*) as count,
        type
    FROM applications
    GROUP BY status, type
    ORDER BY status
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
        
        .stats-tabs { display: flex; gap: 10px; margin: 20px 0; flex-wrap: wrap; }
        .stat-tab { flex: 1; min-width: 150px; background: white; padding: 15px; border-radius: 8px; text-align: center; cursor: pointer; transition: 0.3s; border: 2px solid transparent; }
        .stat-tab:hover { transform: translateY(-3px); box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        .stat-tab.active { border-color: #42947b; }
        .stat-number { font-size: 2em; font-weight: bold; color: #42947b; margin: 5px 0; }
        .stat-label { font-size: 0.9em; color: #666; }
        
        .filters { background: white; padding: 20px; border-radius: 10px; margin: 20px 0; }
        .filter-row { display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 15px; align-items: flex-end; }
        .filter-group { flex: 1; min-width: 200px; }
        .filter-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #333; }
        .filter-control { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box; }
        
        .applications-table { width: 100%; background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin: 20px 0; }
        .applications-table th, .applications-table td { padding: 15px; border-bottom: 1px solid #eee; text-align: left; }
        .applications-table th { background: #f8f9fa; font-weight: 600; position: sticky; top: 0; }
        .applications-table tr:hover { background: #f9f9f9; }
        
        .badge { display: inline-block; padding: 5px 10px; border-radius: 20px; font-size: 0.8em; font-weight: 500; }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-approved { background: #d4edda; color: #155724; }
        .badge-rejected { background: #f8d7da; color: #721c24; }
        .badge-master { background: #cce5ff; color: #004085; }
        .badge-studio { background: #d1ecf1; color: #0c5460; }
        
        .action-buttons { display: flex; gap: 10px; }
        .btn { padding: 8px 16px; border-radius: 5px; border: none; cursor: pointer; font-weight: 500; font-size: 0.9em; }
        .btn-approve { background: #28a745; color: white; }
        .btn-reject { background: #dc3545; color: white; }
        .btn-view { background: #17a2b8; color: white; }
        
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; }
        .modal-content { background: white; width: 90%; max-width: 500px; margin: 100px auto; padding: 30px; border-radius: 10px; }
        .modal h3 { margin-top: 0; color: #2c3e50; }
        .modal textarea { width: 100%; min-height: 100px; padding: 10px; border: 1px solid #ddd; border-radius: 5px; margin: 15px 0; }
        .modal-actions { display: flex; gap: 15px; justify-content: flex-end; margin-top: 20px; }
        
        .pagination { display: flex; gap: 8px; justify-content: center; margin-top: 30px; }
        .pagination a { padding: 8px 15px; background: white; border-radius: 5px; text-decoration: none; color: #42947b; border: 1px solid #ddd; }
        .pagination a.active { background: #42947b; color: white; border-color: #42947b; }
        
        .empty-state { text-align: center; padding: 50px 20px; color: #666; }
        .empty-state i { font-size: 3em; margin-bottom: 20px; opacity: 0.5; }
        
        @media (max-width: 768px) {
            .admin-container { flex-direction: column; }
            .admin-sidebar { width: 100%; }
            .applications-table { font-size: 0.9em; }
            .applications-table th, .applications-table td { padding: 10px; }
            .action-buttons { flex-direction: column; }
            .stat-tab { min-width: 120px; }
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
                'applications' => ['url' => 'applications.php', 'icon' => '📋', 'title' => 'Заявки', 'active' => true],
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
            
            <?php if (isset($_SESSION['admin_message'])): ?>
                <div style="padding: 15px; background: #d4edda; color: #155724; border-radius: 5px; margin: 20px 0;">
                    <?php echo $_SESSION['admin_message']['text']; ?>
                </div>
                <?php unset($_SESSION['admin_message']); ?>
            <?php endif; ?>
            
            <!-- Статистика -->
            <div class="stats-tabs">
                <?php 
                $statusCounts = [
                    'pending' => 0,
                    'approved' => 0,
                    'rejected' => 0
                ];
                
                foreach ($stats as $stat) {
                    if (isset($statusCounts[$stat['status']])) {
                        $statusCounts[$stat['status']] += $stat['count'];
                    }
                }
                ?>
                
                <div class="stat-tab <?php echo $statusFilter === 'pending' ? 'active' : ''; ?>" 
                     onclick="window.location.href='?status=pending'">
                    <div class="stat-number"><?php echo $statusCounts['pending']; ?></div>
                    <div class="stat-label">На розгляді</div>
                </div>
                
                <div class="stat-tab <?php echo $statusFilter === 'approved' ? 'active' : ''; ?>" 
                     onclick="window.location.href='?status=approved'">
                    <div class="stat-number"><?php echo $statusCounts['approved']; ?></div>
                    <div class="stat-label">Схвалено</div>
                </div>
                
                <div class="stat-tab <?php echo $statusFilter === 'rejected' ? 'active' : ''; ?>" 
                     onclick="window.location.href='?status=rejected'">
                    <div class="stat-number"><?php echo $statusCounts['rejected']; ?></div>
                    <div class="stat-label">Відхилено</div>
                </div>
                
                <div class="stat-tab" onclick="window.location.href='applications.php'">
                    <div class="stat-number"><?php echo array_sum($statusCounts); ?></div>
                    <div class="stat-label">Всього</div>
                </div>
            </div>
            
            <!-- Фільтри -->
            <div class="filters">
                <form method="GET">
                    <div class="filter-row">
                        <div class="filter-group">
                            <label>Статус заявки</label>
                            <select name="status" class="filter-control" onchange="this.form.submit()">
                                <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>На розгляді</option>
                                <option value="approved" <?php echo $statusFilter === 'approved' ? 'selected' : ''; ?>>Схвалено</option>
                                <option value="rejected" <?php echo $statusFilter === 'rejected' ? 'selected' : ''; ?>>Відхилено</option>
                                <option value="">Всі статуси</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label>Тип сертифікації</label>
                            <select name="type" class="filter-control" onchange="this.form.submit()">
                                <option value="">Всі типи</option>
                                <option value="master" <?php echo $typeFilter === 'master' ? 'selected' : ''; ?>>Тату-майстер</option>
                                <option value="studio" <?php echo $typeFilter === 'studio' ? 'selected' : ''; ?>>Тату-студія</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label>Від дати</label>
                            <input type="date" name="date_from" class="filter-control" value="<?php echo htmlspecialchars($dateFrom); ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label>До дати</label>
                            <input type="date" name="date_to" class="filter-control" value="<?php echo htmlspecialchars($dateTo); ?>">
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 15px;">
                        <button type="submit" style="background: #42947b; color: white; border: none; padding: 10px 25px; border-radius: 5px; cursor: pointer;">
                            Застосувати фільтри
                        </button>
                        <a href="applications.php" style="padding: 10px 25px; color: #666; text-decoration: none; border: 1px solid #ddd; border-radius: 5px;">
                            Скинути
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Таблиця заявок -->
            <?php if (empty($applications)): ?>
                <div class="empty-state">
                    <div style="font-size: 3em; margin-bottom: 20px; opacity: 0.5;">📭</div>
                    <h3>Заявок не знайдено</h3>
                    <p>За вашими критеріями пошуку немає заявок.</p>
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="applications-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Користувач</th>
                                <th>Тип</th>
                                <th>Дата подачі</th>
                                <th>Статус</th>
                                <th>Оплата</th>
                                <th>Дії</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $app): ?>
                            <tr>
                                <td><strong>#<?php echo str_pad($app['id'], 5, '0', STR_PAD_LEFT); ?></strong></td>
                                <td>
                                    <div><strong><?php echo htmlspecialchars($app['email']); ?></strong></div>
                                    <div style="font-size: 0.9em; color: #666;">
                                        <?php 
                                        $name = $app['full_name'] ?: $app['studio_name'];
                                        echo $name ? htmlspecialchars($name) : '—';
                                        ?>
                                    </div>
                                    <?php if ($app['city']): ?>
                                        <div style="font-size: 0.8em; color: #888;"><?php echo htmlspecialchars($app['city']); ?>, <?php echo htmlspecialchars($app['country']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo $app['type']; ?>">
                                        <?php echo $app['type'] === 'master' ? 'Майстер' : 'Студія'; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo date('d.m.Y H:i', strtotime($app['submitted_at'])); ?>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo $app['status']; ?>">
                                        <?php 
                                        $statusLabels = [
                                            'pending' => 'На розгляді',
                                            'approved' => 'Схвалено',
                                            'rejected' => 'Відхилено'
                                        ];
                                        echo $statusLabels[$app['status']] ?? $app['status'];
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($app['payment_status'] === 'completed'): ?>
                                        <span style="color: #28a745; font-weight: 500;">✅ Оплачено</span><br>
                                        <small><?php echo number_format($app['payment_amount'], 0); ?> грн</small>
                                    <?php else: ?>
                                        <span style="color: #dc3545;">❌ Не оплачено</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-view" onclick="viewApplication(<?php echo $app['id']; ?>)">
                                            Перегляд
                                        </button>
                                        
                                        <?php if ($app['status'] === 'pending'): ?>
                                            <button class="btn btn-approve" onclick="showApproveModal(<?php echo $app['id']; ?>)">
                                                Схвалити
                                            </button>
                                            <button class="btn btn-reject" onclick="showRejectModal(<?php echo $app['id']; ?>)">
                                                Відхилити
                                            </button>
                                        <?php elseif ($app['status'] === 'approved'): ?>
                                            <span style="color: #28a745; font-size: 0.9em;">✅ Доступ до іспиту відкрито</span>
                                        <?php endif; ?>
                                    </div>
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
                        <a href="?page=<?php echo $page - 1; ?>&status=<?php echo $statusFilter; ?>&type=<?php echo $typeFilter; ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?>">‹</a>
                    <?php endif;
                    
                    for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <a href="?page=<?php echo $i; ?>&status=<?php echo $statusFilter; ?>&type=<?php echo $typeFilter; ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?>"
                           class="<?php echo $i == $page ? 'active' : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor;
                    
                    if ($page < $totalPages): ?>
                        <a href="?page=<?php echo $page + 1; ?>&status=<?php echo $statusFilter; ?>&type=<?php echo $typeFilter; ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?>">›</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Модальне вікно схвалення -->
    <div id="approveModal" class="modal">
        <div class="modal-content">
            <h3>Схвалити заявку</h3>
            <p>Ви впевнені, що хочете схвалити цю заявку? Користувач отримає доступ до онлайн-іспиту.</p>
            <form id="approveForm" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="application_id" id="approveAppId">
                
                <label for="approveNotes">Коментар (необов'язково):</label>
                <textarea id="approveNotes" name="notes" placeholder="Можете залишити коментар для користувача..."></textarea>
                
                <div class="modal-actions">
                    <button type="submit" class="btn btn-approve">Так, схвалити</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('approveModal')">Скасувати</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Модальне вікно відхилення -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <h3>Відхилити заявку</h3>
            <p>Будь ласка, вкажіть причину відхилення заявки:</p>
            <form id="rejectForm" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="application_id" id="rejectAppId">
                
                <textarea id="rejectNotes" name="notes" placeholder="Причина відхилення заявки..." required></textarea>
                
                <div class="modal-actions">
                    <button type="submit" class="btn btn-reject">Відхилити</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('rejectModal')">Скасувати</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Модальне вікно перегляду -->
    <div id="viewModal" class="modal">
        <div class="modal-content" style="max-width: 700px; max-height: 80vh; overflow-y: auto;">
            <h3>Детальна інформація про заявку</h3>
            <div id="viewModalContent">
                <!-- Тут буде завантажений контент -->
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeModal('viewModal')">Закрити</button>
            </div>
        </div>
    </div>
    
    <script>
        function showApproveModal(appId) {
            document.getElementById('approveAppId').value = appId;
            document.getElementById('approveModal').style.display = 'block';
        }
        
        function showRejectModal(appId) {
            document.getElementById('rejectAppId').value = appId;
            document.getElementById('rejectModal').style.display = 'block';
        }
        
        function viewApplication(appId) {
            // Завантажуємо деталі заявки через AJAX
            fetch(`/dermasafe.com.ua/admin/ajax/get-application.php?id=${appId}`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('viewModalContent').innerHTML = html;
                    document.getElementById('viewModal').style.display = 'block';
                })
                .catch(error => {
                    document.getElementById('viewModalContent').innerHTML = '<p style="color: #dc3545;">Помилка завантаження даних</p>';
                    document.getElementById('viewModal').style.display = 'block';
                });
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Закриття модальних вікон при кліку поза ними
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
        
        // Автоматичне закриття повідомлення про успіх
        setTimeout(() => {
            const message = document.querySelector('[style*="background: #d4edda"]');
            if (message) {
                message.style.display = 'none';
            }
        }, 5000);
    </script>
</body>
</html>