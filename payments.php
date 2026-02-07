<?php
// /admin/payments.php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/admin-functions.php';
requireAdmin();

$pageTitle = "Платежі та фінанси";

// Фільтри
$statusFilter = $_GET['status'] ?? '';
$methodFilter = $_GET['method'] ?? '';
$search = $_GET['search'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$where = ["1=1"];
$params = [];

if (in_array($statusFilter, ['pending', 'completed', 'failed', 'cancelled'])) {
    $where[] = "p.status = ?";
    $params[] = $statusFilter;
}

if (in_array($methodFilter, ['bank', 'crypto', 'card'])) {
    $where[] = "p.method = ?";
    $params[] = $methodFilter;
}

if ($search) {
    $where[] = "(p.transaction_id LIKE ? OR u.email LIKE ? OR u.full_name LIKE ? OR u.studio_name LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

if ($dateFrom) {
    $where[] = "DATE(p.created_at) >= ?";
    $params[] = $dateFrom;
}

if ($dateTo) {
    $where[] = "DATE(p.created_at) <= ?";
    $params[] = $dateTo;
}

$whereSQL = implode(" AND ", $where);

// Пагінація
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$total = $db->getRow("
    SELECT COUNT(*) as count 
    FROM payments p
    LEFT JOIN users u ON p.user_id = u.id
    WHERE $whereSQL
", $params)['count'];
$totalPages = ceil($total / $perPage);

$paramsPaginated = array_merge($params, [$perPage, $offset]);
$payments = $db->getRows("
    SELECT p.*, 
           u.email, 
           u.full_name, 
           u.studio_name,
           u.role,
           c.certificate_number,
           c.status as cert_status
    FROM payments p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN certificates c ON p.user_id = c.user_id AND c.status = 'valid'
    WHERE $whereSQL
    ORDER BY p.created_at DESC
    LIMIT ? OFFSET ?
", $paramsPaginated);

// Статистика
$stats = $db->getRows("
    SELECT 
        p.status,
        p.method,
        COUNT(*) as count,
        SUM(p.amount) as total_amount
    FROM payments p
    WHERE p.status = 'completed'
    GROUP BY p.status, p.method
");

$totalRevenue = $db->getRow("SELECT SUM(amount) as total FROM payments WHERE status = 'completed'")['total'] ?? 0;
$todayRevenue = $db->getRow("SELECT SUM(amount) as total FROM payments WHERE status = 'completed' AND DATE(created_at) = CURDATE()")['total'] ?? 0;
$monthRevenue = $db->getRow("SELECT SUM(amount) as total FROM payments WHERE status = 'completed' AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())")['total'] ?? 0;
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
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin: 30px 0; }
        .stat-card { background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .stat-value { font-size: 2.5em; font-weight: bold; color: #42947b; margin: 10px 0; }
        .stat-label { color: #7f8c8d; font-size: 0.9em; }
        .stat-trend { font-size: 0.9em; margin-top: 5px; }
        .trend-up { color: #28a745; }
        .trend-down { color: #dc3545; }
        
        .filters { background: white; padding: 20px; border-radius: 10px; margin: 20px 0; }
        .filter-row { display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 15px; align-items: flex-end; }
        .filter-group { flex: 1; min-width: 200px; }
        .filter-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #333; }
        .filter-control { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box; }
        
        .payments-table { width: 100%; background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin: 20px 0; }
        .payments-table th, .payments-table td { padding: 15px; border-bottom: 1px solid #eee; text-align: left; }
        .payments-table th { background: #f8f9fa; font-weight: 600; position: sticky; top: 0; }
        .payments-table tr:hover { background: #f9f9f9; }
        
        .badge { display: inline-block; padding: 5px 12px; border-radius: 20px; font-size: 0.85em; font-weight: 500; }
        .badge-completed { background: #d4edda; color: #155724; }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-failed { background: #f8d7da; color: #721c24; }
        .badge-cancelled { background: #e2e3e5; color: #383d41; }
        .badge-bank { background: #cce5ff; color: #004085; }
        .badge-crypto { background: #d1ecf1; color: #0c5460; }
        .badge-card { background: #d4edda; color: #155724; }
        
        .amount { font-weight: bold; }
        .amount-completed { color: #28a745; }
        .amount-pending { color: #ffc107; }
        .amount-failed { color: #dc3545; }
        
        .action-buttons { display: flex; gap: 8px; }
        .btn { padding: 6px 12px; border-radius: 4px; border: none; cursor: pointer; font-weight: 500; font-size: 0.85em; }
        .btn-view { background: #17a2b8; color: white; }
        .btn-confirm { background: #28a745; color: white; }
        .btn-cancel { background: #dc3545; color: white; }
        
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; }
        .modal-content { background: white; width: 90%; max-width: 500px; margin: 100px auto; padding: 30px; border-radius: 10px; }
        .modal h3 { margin-top: 0; color: #2c3e50; }
        .modal textarea { width: 100%; min-height: 100px; padding: 10px; border: 1px solid #ddd; border-radius: 5px; margin: 15px 0; }
        .modal-actions { display: flex; gap: 15px; justify-content: flex-end; margin-top: 20px; }
        
        .pagination { display: flex; gap: 8px; justify-content: center; margin-top: 30px; }
        .pagination a { padding: 8px 15px; background: white; border-radius: 5px; text-decoration: none; color: #42947b; border: 1px solid #ddd; }
        .pagination a.active { background: #42947b; color: white; border-color: #42947b; }
        
        .export-buttons { display: flex; gap: 10px; margin-bottom: 20px; }
        .btn-export { background: #6c757d; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        .btn-export:hover { background: #5a6268; }
        
        @media (max-width: 768px) {
            .admin-container { flex-direction: column; }
            .admin-sidebar { width: 100%; }
            .payments-table { font-size: 0.9em; }
            .payments-table th, .payments-table td { padding: 10px; }
            .action-buttons { flex-direction: column; }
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
                'payments' => ['url' => 'payments.php', 'icon' => '💰', 'title' => 'Платежі', 'active' => true],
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
            <p>Управління фінансовими операціями системи сертифікації.</p>
            
            <!-- Статистика -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Загальний дохід</div>
                    <div class="stat-value"><?php echo number_format($totalRevenue, 0, '.', ' '); ?> грн</div>
                    <div class="stat-trend">За весь час</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-label">Дохід за місяць</div>
                    <div class="stat-value"><?php echo number_format($monthRevenue, 0, '.', ' '); ?> грн</div>
                    <div class="stat-trend trend-up">Поточний місяць</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-label">Дохід за сьогодні</div>
                    <div class="stat-value"><?php echo number_format($todayRevenue, 0, '.', ' '); ?> грн</div>
                    <div class="stat-trend"><?php echo date('d.m.Y'); ?></div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-label">Успішних платежів</div>
                    <div class="stat-value">
                        <?php 
                        $completedCount = $db->getRow("SELECT COUNT(*) as count FROM payments WHERE status = 'completed'")['count'];
                        echo $completedCount;
                        ?>
                    </div>
                    <div class="stat-trend">Оплачено</div>
                </div>
            </div>
            
            <!-- Кнопки експорту -->
            <div class="export-buttons">
                <a href="/dermasafe.com.ua/admin/export-payments.php?type=csv" class="btn-export" target="_blank">
                    📥 Експорт у CSV
                </a>
                <a href="/dermasafe.com.ua/admin/export-payments.php?type=excel" class="btn-export" target="_blank">
                    📊 Експорт у Excel
                </a>
                <a href="/dermasafe.com.ua/admin/export-payments.php?type=pdf&period=month" class="btn-export" target="_blank">
                    📄 Звіт за місяць (PDF)
                </a>
            </div>
            
            <!-- Фільтри -->
            <div class="filters">
                <form method="GET">
                    <div class="filter-row">
                        <div class="filter-group">
                            <label>Статус платежу</label>
                            <select name="status" class="filter-control">
                                <option value="">Всі статуси</option>
                                <option value="completed" <?php echo $statusFilter === 'completed' ? 'selected' : ''; ?>>✅ Оплачено</option>
                                <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>⏳ Очікує</option>
                                <option value="failed" <?php echo $statusFilter === 'failed' ? 'selected' : ''; ?>>❌ Не вдалося</option>
                                <option value="cancelled" <?php echo $statusFilter === 'cancelled' ? 'selected' : ''; ?>>🚫 Скасовано</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label>Метод оплати</label>
                            <select name="method" class="filter-control">
                                <option value="">Всі методи</option>
                                <option value="bank" <?php echo $methodFilter === 'bank' ? 'selected' : ''; ?>>🏦 Банківський переказ</option>
                                <option value="crypto" <?php echo $methodFilter === 'crypto' ? 'selected' : ''; ?>>🔗 Криптовалюта</option>
                                <option value="card" <?php echo $methodFilter === 'card' ? 'selected' : ''; ?>>💳 Карта</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label>Пошук (ID, email, транзакція)</label>
                            <input type="text" name="search" class="filter-control" value="<?php echo htmlspecialchars($search); ?>" 
                                   placeholder="ID транзакції або email...">
                        </div>
                    </div>
                    
                    <div class="filter-row">
                        <div class="filter-group">
                            <label>Від дати</label>
                            <input type="date" name="date_from" class="filter-control" value="<?php echo htmlspecialchars($dateFrom); ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label>До дати</label>
                            <input type="date" name="date_to" class="filter-control" value="<?php echo htmlspecialchars($dateTo); ?>">
                        </div>
                        
                        <div class="filter-group" style="flex: 0 0 auto;">
                            <label>&nbsp;</label>
                            <div style="display: flex; gap: 10px;">
                                <button type="submit" style="background: #42947b; color: white; border: none; padding: 10px 25px; border-radius: 5px; cursor: pointer;">
                                    Застосувати
                                </button>
                                <a href="payments.php" style="padding: 10px 25px; color: #666; text-decoration: none; border: 1px solid #ddd; border-radius: 5px;">
                                    Скинути
                                </a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Таблиця платежів -->
            <?php if (empty($payments)): ?>
                <div style="text-align: center; padding: 50px 20px; color: #666;">
                    <div style="font-size: 3em; margin-bottom: 20px; opacity: 0.5;">💰</div>
                    <h3>Платежів не знайдено</h3>
                    <p>За вашими критеріями пошуку немає платежів.</p>
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="payments-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Користувач</th>
                                <th>Сума</th>
                                <th>Метод</th>
                                <th>Статус</th>
                                <th>Дата</th>
                                <th>Транзакція</th>
                                <th>Сертифікат</th>
                                <th>Дії</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td>
                                    <strong>#<?php echo str_pad($payment['id'], 5, '0', STR_PAD_LEFT); ?></strong>
                                </td>
                                <td>
                                    <div><strong><?php echo htmlspecialchars($payment['email']); ?></strong></div>
                                    <div style="font-size: 0.9em; color: #666;">
                                        <?php 
                                        $name = $payment['full_name'] ?: $payment['studio_name'];
                                        echo $name ? htmlspecialchars($name) : '—';
                                        ?>
                                    </div>
                                    <div style="font-size: 0.8em; color: #888;">
                                        <?php 
                                        $roleLabels = [
                                            'admin' => 'Адмін',
                                            'master' => 'Майстер',
                                            'studio' => 'Студія'
                                        ];
                                        echo $roleLabels[$payment['role']] ?? $payment['role'];
                                        ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="amount amount-<?php echo $payment['status']; ?>">
                                        <?php echo number_format($payment['amount'], 0); ?> грн
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo $payment['method']; ?>">
                                        <?php 
                                        $methodLabels = [
                                            'bank' => '🏦 Банк',
                                            'crypto' => '🔗 Крипто',
                                            'card' => '💳 Карта'
                                        ];
                                        echo $methodLabels[$payment['method']] ?? $payment['method'];
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo $payment['status']; ?>">
                                        <?php 
                                        $statusLabels = [
                                            'completed' => '✅ Оплачено',
                                            'pending' => '⏳ Очікує',
                                            'failed' => '❌ Не вдалося',
                                            'cancelled' => '🚫 Скасовано'
                                        ];
                                        echo $statusLabels[$payment['status']] ?? $payment['status'];
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo date('d.m.Y H:i', strtotime($payment['created_at'])); ?><br>
                                    <small style="color: #888;">
                                        <?php 
                                        $createdDate = new DateTime($payment['created_at']);
                                        $now = new DateTime();
                                        $interval = $createdDate->diff($now);
                                        
                                        if ($interval->d > 0) {
                                            echo $interval->format('%a днів тому');
                                        } elseif ($interval->h > 0) {
                                            echo $interval->format('%h год тому');
                                        } else {
                                            echo $interval->format('%i хв тому');
                                        }
                                        ?>
                                    </small>
                                </td>
                                <td>
                                    <?php if ($payment['transaction_id']): ?>
                                        <code style="font-size: 0.85em; background: #f8f9fa; padding: 3px 6px; border-radius: 3px;">
                                            <?php echo substr($payment['transaction_id'], 0, 12) . '...'; ?>
                                        </code>
                                    <?php else: ?>
                                        <span style="color: #888;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($payment['certificate_number']): ?>
                                        <span style="color: #28a745; font-weight: 500;">✅</span>
                                        <div style="font-size: 0.85em;">
                                            <?php echo htmlspecialchars($payment['certificate_number']); ?>
                                        </div>
                                    <?php else: ?>
                                        <span style="color: #888;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-view" onclick="viewPayment(<?php echo $payment['id']; ?>)">
                                            Деталі
                                        </button>
                                        
                                        <?php if ($payment['status'] === 'pending'): ?>
                                            <button class="btn btn-confirm" onclick="confirmPayment(<?php echo $payment['id']; ?>)">
                                                Підтвердити
                                            </button>
                                            <button class="btn btn-cancel" onclick="cancelPayment(<?php echo $payment['id']; ?>)">
                                                Скасувати
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Загальна сума -->
                <div style="margin-top: 20px; padding: 15px; background: #e8f4f8; border-radius: 8px; text-align: right;">
                    <strong>Загальна сума за обраний період:</strong>
                    <span style="font-size: 1.5em; font-weight: bold; color: #42947b; margin-left: 15px;">
                        <?php 
                        $filteredTotal = $db->getRow("
                            SELECT SUM(amount) as total 
                            FROM payments p
                            LEFT JOIN users u ON p.user_id = u.id
                            WHERE $whereSQL AND p.status = 'completed'
                        ", $params)['total'] ?? 0;
                        echo number_format($filteredTotal, 0, '.', ' '); 
                        ?> грн
                    </span>
                </div>
                
                <!-- Пагінація -->
                <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php 
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    
                    if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?>&status=<?php echo $statusFilter; ?>&method=<?php echo $methodFilter; ?>&search=<?php echo urlencode($search); ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?>">‹</a>
                    <?php endif;
                    
                    for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <a href="?page=<?php echo $i; ?>&status=<?php echo $statusFilter; ?>&method=<?php echo $methodFilter; ?>&search=<?php echo urlencode($search); ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?>"
                           class="<?php echo $i == $page ? 'active' : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor;
                    
                    if ($page < $totalPages): ?>
                        <a href="?page=<?php echo $page + 1; ?>&status=<?php echo $statusFilter; ?>&method=<?php echo $methodFilter; ?>&search=<?php echo urlencode($search); ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?>">›</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Модальне вікно перегляду -->
    <div id="viewModal" class="modal">
        <div class="modal-content" style="max-width: 700px; max-height: 90vh; overflow-y: auto;">
            <h3>Детальна інформація про платіж</h3>
            <div id="viewModalContent">
                <!-- Тут буде завантажений контент -->
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeModal('viewModal')">Закрити</button>
            </div>
        </div>
    </div>
    
    <!-- Модальне вікно підтвердження -->
    <div id="confirmModal" class="modal">
        <div class="modal-content">
            <h3>Підтвердити платіж</h3>
            <p>Ви впевнені, що хочете підтвердити цей платіж?</p>
            <p>Після підтвердження користувач отримає доступ до іспиту.</p>
            <form id="confirmForm" method="POST" action="/dermasafe.com.ua/admin/ajax/update-payment.php">
                <input type="hidden" name="payment_id" id="confirmPaymentId">
                <input type="hidden" name="action" value="confirm">
                
                <label for="confirmNotes">Коментар (необов'язково):</label>
                <textarea id="confirmNotes" name="notes" placeholder="Можете залишити коментар..."></textarea>
                
                <div class="modal-actions">
                    <button type="submit" class="btn btn-confirm">Так, підтвердити</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('confirmModal')">Скасувати</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Модальне вікно скасування -->
    <div id="cancelModal" class="modal">
        <div class="modal-content">
            <h3>Скасувати платіж</h3>
            <p>Будь ласка, вкажіть причину скасування платежу:</p>
            <form id="cancelForm" method="POST" action="/dermasafe.com.ua/admin/ajax/update-payment.php">
                <input type="hidden" name="payment_id" id="cancelPaymentId">
                <input type="hidden" name="action" value="cancel">
                
                <textarea id="cancelNotes" name="notes" placeholder="Причина скасування платежу..." required></textarea>
                
                <div class="modal-actions">
                    <button type="submit" class="btn btn-cancel">Скасувати платіж</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('cancelModal')">Відмінити</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function viewPayment(paymentId) {
            fetch(`/dermasafe.com.ua/admin/ajax/get-payment.php?id=${paymentId}`)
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
        
        function confirmPayment(paymentId) {
            document.getElementById('confirmPaymentId').value = paymentId;
            document.getElementById('confirmModal').style.display = 'block';
        }
        
        function cancelPayment(paymentId) {
            document.getElementById('cancelPaymentId').value = paymentId;
            document.getElementById('cancelModal').style.display = 'block';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Обробка форм підтвердження та скасування
        document.getElementById('confirmForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            
            fetch(this.action, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Платіж підтверджено!');
                    location.reload();
                } else {
                    alert('Помилка: ' + data.message);
                }
            })
            .catch(error => {
                alert('Помилка сервера');
            });
        });
        
        document.getElementById('cancelForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            
            fetch(this.action, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Платіж скасовано!');
                    location.reload();
                } else {
                    alert('Помилка: ' + data.message);
                }
            })
            .catch(error => {
                alert('Помилка сервера');
            });
        });
        
        // Закриття модальних вікон при кліку поза ними
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
    </script>
</body>
</html>